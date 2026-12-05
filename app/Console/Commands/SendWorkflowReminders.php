<?php

namespace App\Console\Commands;

use App\Mail\WorkflowDeadlineDigest;
use App\Models\CaseWorkflow;
use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\Firm;
use App\Models\Notification;
use App\Models\User;
use App\Scopes\FirmScope;
use App\Services\EmailConfigurationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends SLA alerts for workflow steps: once when a step comes within
 * --days of its due date, and once when it becomes overdue. Each alert is an
 * in-app notification for the case's assignee and creator, plus one email
 * digest per user when the firm's email settings are filled in.
 * Safe to run often: each step is only alerted once per state.
 */
class SendWorkflowReminders extends Command
{
    protected $signature = 'workflow:reminders {--days=3 : Warn this many days before the due date} {--no-email : Only create in-app notifications}';

    protected $description = 'Send due-soon and overdue alerts for case workflow steps';

    public function handle(): int
    {
        $today = today();
        $soon = $today->copy()->addDays(max(0, (int) $this->option('days')));

        $steps = CaseWorkflowStep::where('status', 'pending')
            ->whereNotNull('due_date')
            ->where(function ($q) use ($today, $soon) {
                $q->where(fn ($q) => $q->whereNull('reminded_at')->whereBetween('due_date', [$today->toDateString(), $soon->toDateString()]))
                  ->orWhere(fn ($q) => $q->whereNull('overdue_notified_at')->where('due_date', '<', $today->toDateString()));
            })
            ->orderBy('due_date')
            ->get();

        if ($steps->isEmpty()) {
            $this->info('No workflow deadlines to alert.');

            return self::SUCCESS;
        }

        $workflows = CaseWorkflow::withoutGlobalScope(FirmScope::class)
            ->whereIn('id', $steps->pluck('case_workflow_id')->unique())
            ->whereNull('completed_at')
            ->get()->keyBy('id');
        $cases = CourtCase::withoutGlobalScope(FirmScope::class)
            ->whereIn('id', $workflows->pluck('case_id'))
            ->get()->keyBy('id');

        $userIds = $cases->flatMap(fn ($c) => [$c->assigned_to, $c->created_by])
            ->merge($workflows->pluck('created_by'))
            ->filter()->unique();
        $users = User::whereIn('id', $userIds)->get()->keyBy('id');

        $digests = []; // user id => items
        $alerts = 0;

        foreach ($steps as $step) {
            $workflow = $workflows->get($step->case_workflow_id);
            $case = $workflow ? $cases->get($workflow->case_id) : null;
            $overdue = $step->due_date->lt($today);

            // Mark first, so a failure below never makes us alert twice.
            $step->forceFill($overdue ? ['overdue_notified_at' => now(), 'reminded_at' => $step->reminded_at ?? now()] : ['reminded_at' => now()])->saveQuietly();

            if (! $case) {
                continue;
            }

            $days = (int) $today->diffInDays($step->due_date, false);
            $due = $step->due_date->format('d M Y');
            $url = route('case.show', $case->id).'#workflow';
            $recipients = collect([$case->assigned_to, $case->created_by, $workflow->created_by])
                ->filter()->unique()
                ->map(fn ($id) => $users->get($id))
                ->filter(fn ($u) => $u && ($u->firm_id === null || (int) $u->firm_id === (int) $case->firm_id));

            foreach ($recipients as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'firm_id' => $case->firm_id,
                    'type' => 'workflow_deadline',
                    'title' => ($overdue ? 'Overdue: ' : ($days === 0 ? 'Due today: ' : "Due in {$days} day(s): ")).$step->title,
                    'message' => "Case {$case->case_number} - due {$due}",
                    'icon' => $overdue ? 'warning' : 'event_upcoming',
                    'url' => $url,
                    'notifiable_type' => CaseWorkflowStep::class,
                    'notifiable_id' => $step->id,
                    'scheduled_at' => now(),
                    'sent_at' => now(),
                    'data' => ['case_id' => $case->id, 'step_id' => $step->id, 'due_date' => $step->due_date->toDateString(), 'overdue' => $overdue],
                ]);
                $alerts++;

                if ($user->email) {
                    $digests[$case->firm_id][$user->id][] = [
                        'case_number' => $case->case_number,
                        'case_title' => $case->title,
                        'step' => $step->title,
                        'due' => $due,
                        'overdue' => $overdue,
                        'days' => $days,
                        'url' => $url,
                    ];
                }
            }
        }

        $emails = $this->option('no-email') ? 0 : $this->sendDigests($digests, $users);

        $this->info("Alerted {$steps->count()} step(s): {$alerts} notification(s), {$emails} email(s).");

        return self::SUCCESS;
    }

    private function sendDigests(array $digests, $users): int
    {
        $sent = 0;
        foreach ($digests as $firmId => $byUser) {
            if (! EmailConfigurationService::configureForFirm((int) $firmId)) {
                $this->warn("Firm {$firmId}: email settings incomplete, emails skipped.");
                continue;
            }
            $firmName = Firm::find($firmId)?->name;

            foreach ($byUser as $userId => $items) {
                $user = $users->get($userId);
                try {
                    Mail::to($user->email)->send(new WorkflowDeadlineDigest($user->name, $items, $firmName));
                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning('Workflow deadline email failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
                    $this->warn("Email to user {$userId} failed: {$e->getMessage()}");
                }
            }
        }

        return $sent;
    }
}
