<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CalendarEvent;
use App\Models\CourtCase;
use App\Models\CaseTimeline;
use App\Services\NotificationService;
use Carbon\Carbon;

class CalendarController extends Controller
{
    /**
     * Display the calendar page with events
     */
    public function index(Request $request)
    {
        // Get filter parameters
        $category = $request->get('category');
        $startDate = $request->get('start', now()->startOfMonth());
        $endDate = $request->get('end', now()->endOfMonth());
        $user = auth()->user();

        // Get calendar events with relationships and firm scope filtering
        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $eventsQuery = CalendarEvent::forFirm(session('current_firm_id'))
                    ->with(['case', 'timelineEvent', 'creator'])
                    ->active()
                    ->inDateRange($startDate, $endDate);
            } else {
                $eventsQuery = CalendarEvent::withoutFirmScope()
                    ->with(['case', 'timelineEvent', 'creator'])
                    ->active()
                    ->inDateRange($startDate, $endDate);
            }
        } else {
            $eventsQuery = CalendarEvent::with(['case', 'timelineEvent', 'creator'])
                ->active()
                ->inDateRange($startDate, $endDate);
        }

        if ($category) {
            $eventsQuery->byCategory($category);
        }

        $events = $eventsQuery->orderBy('start_date')->get();

        // Get statistics with firm scope
        $stats = $this->getCalendarStats($user);

        // Get upcoming events (next 7 days) with firm scope filtering
        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $upcomingEvents = CalendarEvent::forFirm(session('current_firm_id'))
                    ->with(['case', 'timelineEvent'])
                    ->active()
                    ->where('start_date', '>=', now())
                    ->where('start_date', '<=', now()->addDays(7))
                    ->orderBy('start_date')
                    ->limit(10)
                    ->get();
            } else {
                $upcomingEvents = CalendarEvent::withoutFirmScope()
                    ->with(['case', 'timelineEvent'])
                    ->active()
                    ->where('start_date', '>=', now())
                    ->where('start_date', '<=', now()->addDays(7))
                    ->orderBy('start_date')
                    ->limit(10)
                    ->get();
            }
        } else {
            $upcomingEvents = CalendarEvent::with(['case', 'timelineEvent'])
                ->active()
                ->where('start_date', '>=', now())
                ->where('start_date', '<=', now()->addDays(7))
                ->orderBy('start_date')
                ->limit(10)
                ->get();
        }

        // Check if specific event should be shown
        $showEventId = $request->get('event');

        return view('calendar', compact('events', 'stats', 'upcomingEvents', 'showEventId'));
    }

    /**
     * Get calendar events as JSON for FullCalendar
     */
    public function getEvents(Request $request)
    {
        $start = $request->get('start');
        $end = $request->get('end');
        $category = $request->get('category');
        $user = auth()->user();

        // Get events with firm scope filtering
        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $eventsQuery = CalendarEvent::forFirm(session('current_firm_id'))
                    ->with(['case', 'timelineEvent'])
                    ->active();
            } else {
                $eventsQuery = CalendarEvent::withoutFirmScope()
                    ->with(['case', 'timelineEvent'])
                    ->active();
            }
        } else {
            $eventsQuery = CalendarEvent::with(['case', 'timelineEvent'])
                ->active();
        }

        if ($start && $end) {
            $eventsQuery->inDateRange($start, $end);
        }

        if ($category && $category !== 'all') {
            $eventsQuery->byCategory($category);
        }

        $events = $eventsQuery->get();

        // Format events for FullCalendar
        $calendarEvents = $events->map(function ($event) {
            return [
                'id' => $event->id,
                'title' => $event->title,
                // Wall-clock time with no zone: FullCalendar shows it as is, and
                // the forms send the same wall-clock time back.
                'start' => $event->start_date->format('Y-m-d\TH:i:s'),
                'end' => $event->end_date->format('Y-m-d\TH:i:s'),
                'description' => $event->description,
                'location' => $event->location,
                'category' => $event->category,
                'backgroundColor' => $this->getCategoryColor($event->category),
                'borderColor' => $this->getCategoryColor($event->category),
                'textColor' => '#ffffff',
                'extendedProps' => [
                    'description' => $event->description,
                    'location' => $event->location,
                    'category' => $event->category,
                    'case_number' => $event->case->case_number ?? null,
                    'case_id' => $event->case_id,
                    'timeline_event_id' => $event->timeline_event_id,
                    'reminder_minutes' => $event->reminder_minutes,
                    'status' => $event->status,
                    'created_by' => $event->creator->name ?? 'System',
                    'created_at' => $event->created_at->format('M j, Y g:i A'),
                ]
            ];
        });

        // Pending workflow steps with a due date, as read-only all-day events
        if (! $category || $category === 'all' || $category === 'workflow_deadline') {
            $calendarEvents = $calendarEvents->concat($this->workflowDeadlines($start, $end));
        }
        if ($category === 'workflow_deadline') {
            $calendarEvents = $calendarEvents->filter(fn ($e) => $e['category'] === 'workflow_deadline');
        }

        return response()->json($calendarEvents->values());
    }

    private function workflowDeadlines($start, $end)
    {
        $user = auth()->user();
        if (! $user->can('view-cases')) {
            return collect();
        }

        $query = \App\Models\CaseWorkflowStep::where('status', 'pending')
            ->whereNotNull('due_date')
            ->whereHas('workflow', fn ($q) => $q->whereNull('completed_at'))
            ->with('workflow.case');
        if ($start && $end) {
            $query->whereBetween('due_date', [\Carbon\Carbon::parse($start)->toDateString(), \Carbon\Carbon::parse($end)->toDateString()]);
        }

        return $query->limit(500)->get()
            ->filter(fn ($step) => $step->workflow?->case)
            ->map(function ($step) {
                $case = $step->workflow->case;
                $overdue = $step->isOverdue();
                $color = $overdue ? '#b91c1c' : $this->getCategoryColor('workflow_deadline');

                return [
                    'id' => 'wf-'.$step->id,
                    'title' => ($overdue ? 'OVERDUE: ' : '').$step->title.' ('.$case->case_number.')',
                    'start' => $step->due_date->toDateString(),
                    'allDay' => true,
                    'editable' => false,
                    'category' => 'workflow_deadline',
                    'backgroundColor' => $color,
                    'borderColor' => $color,
                    'textColor' => '#ffffff',
                    'extendedProps' => [
                        'workflow' => true,
                        'category' => 'workflow_deadline',
                        'case_number' => $case->case_number,
                        'case_id' => $case->id,
                        'case_url' => route('case.show', $case->id).'#workflow',
                    ],
                ];
            })->values();
    }

    /**
     * Get calendar statistics
     */
    private function getCalendarStats()
    {
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $endOfMonth = $now->copy()->endOfMonth();

        return [
            'court_hearings' => CalendarEvent::active()
                ->whereIn('category', \App\Support\LegalConfig::courtCategories())
                ->inDateRange($startOfMonth, $endOfMonth)
                ->count(),
            'client_meetings' => CalendarEvent::active()
                ->whereIn('category', ['consultation', 'client_meeting'])
                ->inDateRange($startOfMonth, $endOfMonth)
                ->count(),
            'deadlines' => CalendarEvent::active()
                ->whereIn('category', ['document_filing', 'deadline'])
                ->inDateRange($startOfMonth, $endOfMonth)
                ->count(),
            'follow_ups' => CalendarEvent::active()
                ->whereIn('category', ['follow_up', 'other'])
                ->inDateRange($startOfMonth, $endOfMonth)
                ->count(),
        ];
    }

    /**
     * Get color for event category
     */
    private function getCategoryColor($category)
    {
        return \App\Support\LegalConfig::category($category)['color'];
    }

    /**
     * Create a new calendar event
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'location' => 'nullable|string|max:255',
            'category' => 'required|string|max:100',
            'reminder_minutes' => 'nullable|integer|min:0',
            'case_id' => 'nullable|exists:cases,id',
        ]);

        // Get current firm context
        $user = auth()->user();
        $firmId = session('current_firm_id') ?? $user->firm_id;

        $event = CalendarEvent::create([
            'title' => $request->title,
            'description' => $request->description,
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'location' => $request->location,
            'category' => $request->category,
            'reminder_minutes' => $request->reminder_minutes,
            'case_id' => $request->case_id,
            'created_by' => auth()->id(),
            'status' => 'active',
            'firm_id' => $firmId,
        ]);

        // Create reminder notification if reminder is set
        if ($request->reminder_minutes) {
            NotificationService::createCalendarReminder($event);
        }

        // Log calendar event creation
        activity()
            ->performedOn($event)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'title' => $event->title,
                'category' => $event->category,
                'start_date' => $event->start_date
            ])
            ->log("Calendar event '{$event->title}' created");

        return response()->json([
            'success' => true,
            'message' => 'Event created successfully' . ($request->reminder_minutes ? ' with reminder notification' : ''),
            'event' => $event
        ]);
    }

    /**
     * Update calendar event
     */
    public function update(Request $request, CalendarEvent $event)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'location' => 'nullable|string|max:255',
            'category' => 'required|string|max:100',
            'reminder_minutes' => 'nullable|integer|min:0',
            'case_id' => 'nullable|integer',
        ]);

        $data = $request->only([
            'title', 'description', 'start_date', 'end_date',
            'location', 'category', 'reminder_minutes'
        ]);
        // The edit form sends case_id; drag and resize do not, so leave it alone then.
        if ($request->has('case_id')) {
            $data['case_id'] = null;
            if ($request->filled('case_id')) {
                $case = \App\Models\CourtCase::find($request->integer('case_id'));
                if (! $case) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['case_id' => 'Choose a case of this firm.']);
                }
                $data['case_id'] = $case->id;
            }
        }
        $event->update($data);

        if ($event->wasChanged(['start_date', 'reminder_minutes', 'title'])) {
            NotificationService::syncCalendarReminder($event);
        }

        // Log calendar event update
        activity()
            ->performedOn($event)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'title' => $event->title,
                'category' => $event->category,
                'start_date' => $event->start_date
            ])
            ->log("Calendar event '{$event->title}' updated");

        return response()->json([
            'success' => true,
            'message' => 'Event updated successfully',
            'event' => $event
        ]);
    }

    /**
     * Delete calendar event
     */
    public function destroy(CalendarEvent $event)
    {
        // Log calendar event deletion before deleting
        activity()
            ->performedOn($event)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'title' => $event->title,
                'category' => $event->category,
                'start_date' => $event->start_date
            ])
            ->log("Calendar event '{$event->title}' deleted");

        NotificationService::deleteCalendarReminders($event);
        $event->delete();

        return response()->json([
            'success' => true,
            'message' => 'Event deleted successfully'
        ]);
    }
}
