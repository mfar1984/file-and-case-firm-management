{{-- Workflow checklist for a case. Needs $case (with workflow.steps loaded), $workflowTemplates, $sectionCode. --}}
@php
    $workflow = $case->workflow;
    $canEdit = auth()->user()->can('edit-cases');
    $fmt = fn ($d) => $d ? $d->format('d M Y') : '';

    // Shortcuts from a step to the screen where the work is done, matched on the step title
    // (firms can rename steps, so this is a best-effort match).
    $latestLetter = fn ($title) => $case->files->where('is_latest', true)->where('description', $title)->sortByDesc('created_at')->first();
    $fileViewUrl = fn ($f) => route('file-management.view', hash('sha256', $f->id . '|' . $f->file_path . '|' . config('app.key')));
    $kycClientForSteps = $kycClient ?? null;
    $stepShortcuts = function ($step) use ($latestLetter, $fileViewUrl, $kycClientForSteps, $canEdit) {
        $t = mb_strtolower($step->title);
        $out = [];
        $letter = match (true) {
            str_contains($t, 'engagement') || str_contains($t, 'warrant to act') || str_contains($t, 'surat pelantikan') => ['engagement', 'Letter of Engagement'],
            str_contains($t, 'surat tutup') || str_contains($t, 'closing letter') => ['closing', 'Closing Letter'],
            default => null,
        };
        if ($letter) {
            $file = $latestLetter($letter[1]);
            if ($file) {
                $out[] = ['label' => 'View letter (' . $file->created_at->format('d M Y') . ')', 'icon' => 'visibility', 'href' => $fileViewUrl($file), 'blank' => true];
            }
            if ($canEdit) {
                $out[] = ['label' => $file ? 'Generate new' : 'Generate letter', 'icon' => $letter[0] === 'engagement' ? 'handshake' : 'mark_email_read', 'dispatch' => $letter[0]];
            }
        }
        if (str_contains($t, 'kyc') || str_contains($t, 'cdd')) {
            $out[] = $kycClientForSteps
                ? ['label' => 'Open client KYC', 'icon' => 'verified_user', 'href' => route('client.show', $kycClientForSteps->id) . '#kyc']
                : ['label' => 'Client not linked: add IC/passport to the client party', 'icon' => 'info', 'muted' => true];
        }
        if (str_contains($t, 'dokumen asal') || str_contains($t, 'original document')) {
            $out[] = ['label' => 'Original documents', 'icon' => 'inventory_2', 'href' => '#originals'];
        }
        if (str_contains($t, 'akaun klien') || str_contains($t, 'client account')) {
            $out[] = ['label' => 'Client account', 'icon' => 'account_balance_wallet', 'href' => '#client-account'];
        }
        return $out;
    };
    if ($workflow) {
        $steps = $workflow->steps;
        $byId = $steps->keyBy('id');
        $closedCount = $steps->whereIn('status', ['done', 'skipped'])->count();
        $progress = $steps->count() ? (int) round($closedCount / $steps->count() * 100) : 0;
        $overdueCount = $steps->filter->isOverdue()->count();
        $dueSoonCount = $steps->filter(fn ($s) => $s->isOpen() && $s->due_date && ! $s->isOverdue() && $s->daysLeft() <= 7)->count();
        $nextStep = $steps->first(fn ($s) => $s->isOpen() && ! $s->is_optional) ?? $steps->first->isOpen();
    } else {
        $role = mb_strtolower((string) $case->client_role);
        $suggested = $workflowTemplates->filter(fn ($t) => $sectionCode && $t->section_code === $sectionCode)
            ->sortBy(fn ($t) => $role !== '' && str_contains(mb_strtolower((string) $t->client_role), $role) ? 0 : 1);
        $others = $workflowTemplates->diff($suggested);
    }
@endphp

<div id="workflow" class="bg-blue-50 p-4 rounded-sm mb-6 scroll-mt-4"
     x-data="{
        modal: null,
        step: {},
        open(mode, step = {}) { this.step = step; this.modal = mode; },
        close() { this.modal = null; },
     }"
     @keydown.escape.window="close()">
    <div class="p-2 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-700 text-white -mx-4 -mt-4">
        <div class="flex justify-between items-center gap-2">
            <div class="flex items-center min-w-0">
                <span class="material-icons mr-2 text-xs">checklist</span>
                <h2 class="text-sm font-semibold truncate">Workflow{{ $workflow ? ': '.$workflow->name : '' }}</h2>
            </div>
            @if($workflow && $canEdit)
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="open('add')" class="bg-white text-blue-600 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50">
                        <span class="material-icons text-xs mr-1">add</span>Add Step
                    </button>
                    <form method="POST" action="{{ route('case.workflow.destroy', $case->id) }}"
                          data-confirm="Remove this workflow? All checklist progress for this case will be deleted. This cannot be undone.">
                        @csrf @method('DELETE')
                        <button type="submit" class="bg-white/10 text-white border border-white/40 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-white/20">
                            <span class="material-icons text-xs mr-1">delete</span>Remove
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>

    <div class="p-4">
        @if(! $workflow)
            {{-- No workflow yet: pick a template --}}
            @if($workflowTemplates->isEmpty())
                <p class="text-xs text-gray-600">No workflow templates yet.
                    @can('manage-firm-settings')<a href="{{ route('settings.workflow.index') }}" class="text-blue-600 hover:underline">Create one in Settings</a>.@endcan
                </p>
            @elseif($canEdit)
                <p class="text-xs text-gray-600 mb-3">Choose the checklist that matches this case and your client's role. Steps and SLA deadlines are created automatically.</p>
                <form method="POST" action="{{ route('case.workflow.start', $case->id) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="w-full sm:w-96">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Workflow template</label>
                        <select name="workflow_template_id" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Select a workflow...</option>
                            @if($suggested->isNotEmpty())
                                <optgroup label="Suggested for this case">
                                    @foreach($suggested as $t)
                                        <option value="{{ $t->id }}">{{ $t->name }}{{ $t->client_role ? ' ('.$t->client_role.')' : '' }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            <optgroup label="{{ $suggested->isNotEmpty() ? 'Other workflows' : 'All workflows' }}">
                                @foreach($others as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }}{{ $t->client_role ? ' ('.$t->client_role.')' : '' }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                    <div class="w-44">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Start date</label>
                        <input type="date" name="started_at" value="{{ now()->toDateString() }}" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-sm text-xs font-medium flex items-center hover:bg-blue-700">
                        <span class="material-icons text-xs mr-1">play_arrow</span>Start Workflow
                    </button>
                </form>
            @else
                <p class="text-xs text-gray-600">No workflow has been started for this case.</p>
            @endif
        @else
            {{-- Summary --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                <div class="bg-white border border-gray-200 rounded-sm p-3">
                    <div class="text-[11px] text-gray-500">Progress</div>
                    <div class="text-sm font-semibold text-gray-900">{{ $closedCount }} / {{ $steps->count() }} steps</div>
                    <div class="h-1.5 bg-gray-100 rounded-sm mt-2 overflow-hidden"><div class="h-full bg-blue-600" style="width: {{ $progress }}%"></div></div>
                </div>
                <div class="bg-white border border-gray-200 rounded-sm p-3">
                    <div class="text-[11px] text-gray-500">Client's role</div>
                    <div class="text-sm font-semibold text-gray-900 truncate">{{ $workflow->client_role ?: '-' }}</div>
                    <div class="text-[11px] text-gray-500 mt-1">Started {{ $fmt($workflow->started_at) }}</div>
                </div>
                <div class="bg-white border rounded-sm p-3 {{ $overdueCount ? 'border-red-300 bg-red-50' : 'border-gray-200' }}">
                    <div class="text-[11px] text-gray-500">Overdue</div>
                    <div class="text-sm font-semibold {{ $overdueCount ? 'text-red-700' : 'text-gray-900' }}">{{ $overdueCount }}</div>
                    <div class="text-[11px] text-gray-500 mt-1">{{ $dueSoonCount }} due within 7 days</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-sm p-3">
                    <div class="text-[11px] text-gray-500">{{ $workflow->completed_at ? 'Completed' : 'Next step' }}</div>
                    <div class="text-xs font-semibold text-gray-900 line-clamp-2">
                        {{ $workflow->completed_at ? $fmt($workflow->completed_at) : ($nextStep->title ?? '-') }}
                    </div>
                </div>
            </div>

            {{-- Steps grouped by stage --}}
            <div class="bg-white border border-gray-200 rounded-sm divide-y divide-gray-100">
                @foreach($steps->groupBy(fn ($s) => $s->stage ?: 'Other') as $stage => $stageSteps)
                    @php $stageDone = $stageSteps->whereIn('status', ['done', 'skipped'])->count(); @endphp
                    <div class="px-3 py-2 bg-gray-50 flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-700">{{ $stage }}</span>
                        <span class="text-[11px] text-gray-500">{{ $stageDone }}/{{ $stageSteps->count() }}</span>
                    </div>
                    @foreach($stageSteps as $step)
                        @php
                            $overdue = $step->isOverdue();
                            $days = $step->daysLeft();
                            $base = $step->sla_base_step_id ? $byId->get($step->sla_base_step_id) : null;
                            $icon = match (true) {
                                $step->status === 'done' => ['check_circle', 'text-green-600'],
                                $step->status === 'skipped' => ['do_not_disturb_on', 'text-gray-400'],
                                $overdue => ['error', 'text-red-600'],
                                default => ['radio_button_unchecked', 'text-gray-400'],
                            };
                            $payload = [
                                'id' => $step->id,
                                'title' => $step->title,
                                'notes' => $step->notes,
                                'due_date' => $step->due_date_manual ? $step->due_date?->toDateString() : '',
                                'sla' => $step->sla_days ? $step->sla_days.($step->sla_working_days ? ' working days' : ' days').' after '.($base->title ?? 'workflow start') : null,
                                'complete_url' => route('case.workflow.steps.complete', [$case->id, $step->id]),
                                'update_url' => route('case.workflow.steps.update', [$case->id, $step->id]),
                            ];
                        @endphp
                        <div class="px-3 py-2.5 flex items-start gap-3 {{ $overdue ? 'bg-red-50/60' : '' }}">
                            <span class="material-icons {{ $icon[1] }} mt-0.5">{{ $icon[0] }}</span>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-medium {{ $step->status === 'pending' ? 'text-gray-900' : 'text-gray-500' }} {{ $step->status === 'skipped' ? 'line-through' : '' }}">{{ $step->title }}</span>
                                    @if($step->is_optional)
                                        <span class="text-[10px] px-1.5 py-0.5 rounded-sm bg-gray-100 text-gray-600">Optional</span>
                                    @endif
                                </div>
                                @if($step->description)
                                    <p class="text-[11px] text-gray-500 mt-0.5">{{ $step->description }}</p>
                                @endif
                                @if($step->notes)
                                    <p class="text-[11px] text-gray-700 mt-1"><span class="material-icons text-gray-400 mr-0.5">sticky_note_2</span>{{ $step->notes }}</p>
                                @endif
                                @php $shortcuts = $stepShortcuts($step); @endphp
                                @if($shortcuts)
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                        @foreach($shortcuts as $sc)
                                            @if(! empty($sc['muted']))
                                                <span class="inline-flex items-center text-[11px] text-gray-500"><span class="material-icons text-[13px] mr-0.5">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</span>
                                            @elseif(! empty($sc['dispatch']))
                                                <button type="button" @click="$dispatch('open-letter', '{{ $sc['dispatch'] }}')" class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium text-blue-700 bg-blue-50 border border-blue-200 hover:bg-blue-100" style="border-radius: 2px"><span class="material-icons text-[13px] mr-1">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</button>
                                            @else
                                                <a href="{{ $sc['href'] }}" @if(! empty($sc['blank'])) target="_blank" @endif class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium text-blue-700 bg-blue-50 border border-blue-200 hover:bg-blue-100" style="border-radius: 2px"><span class="material-icons text-[13px] mr-1">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                                @if($step->status !== 'pending')
                                    <p class="text-[11px] text-gray-500 mt-1">
                                        {{ $step->status === 'done' ? 'Done' : 'Skipped' }} {{ $fmt($step->completed_at) }}{{ $step->completedBy ? ' by '.$step->completedBy->name : '' }}
                                    </p>
                                @endif
                            </div>

                            <div class="w-36 shrink-0 text-right">
                                @if($step->status === 'pending')
                                    @if($step->due_date)
                                        <div class="text-xs {{ $overdue ? 'text-red-700 font-semibold' : 'text-gray-800' }}">{{ $fmt($step->due_date) }}</div>
                                        <div class="text-[11px] {{ $overdue ? 'text-red-600' : ($days <= 7 ? 'text-amber-600' : 'text-gray-500') }}">
                                            @if($overdue) Overdue {{ abs($days) }} {{ abs($days) === 1 ? 'day' : 'days' }}
                                            @elseif($days === 0) Due today
                                            @else {{ $days }} {{ $days === 1 ? 'day' : 'days' }} left
                                            @endif
                                            @if($step->due_date_manual)<span class="text-gray-400">· set manually</span>@endif
                                        </div>
                                    @elseif($step->sla_days && $base)
                                        <div class="text-[11px] text-gray-500">{{ $step->sla_days }} {{ $step->sla_working_days ? 'working days' : 'days' }} after<br><span class="text-gray-700">{{ \Illuminate\Support\Str::limit($base->title, 40) }}</span></div>
                                    @endif
                                @elseif($step->due_date)
                                    <div class="text-[11px] text-gray-400">Due {{ $fmt($step->due_date) }}</div>
                                @endif
                            </div>

                            @if($canEdit)
                                <div class="w-40 shrink-0 flex justify-end gap-1.5">
                                    @if($step->status === 'pending')
                                        <button type="button" @click='open("complete", @json($payload))' class="bg-green-600 text-white px-2 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-green-700" title="Mark as done">
                                            <span class="material-icons text-xs mr-0.5">check</span>Done
                                        </button>
                                        <button type="button" @click='open("edit", @json($payload))' class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Due date and notes">
                                            <span class="material-icons text-xs">edit_calendar</span>
                                        </button>
                                        <form method="POST" action="{{ route('case.workflow.steps.skip', [$case->id, $step->id]) }}" data-confirm="Skip &quot;{{ $step->title }}&quot;? It will not count as overdue.">
                                            @csrf
                                            <button type="submit" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Skip (not applicable)">
                                                <span class="material-icons text-xs">redo</span>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('case.workflow.steps.reopen', [$case->id, $step->id]) }}">
                                            @csrf
                                            <button type="submit" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Reopen">
                                                <span class="material-icons text-xs mr-0.5">undo</span>Reopen
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                @endforeach
            </div>
        @endif
    </div>

    @if($workflow && $canEdit)
        {{-- Mark step as done --}}
        <div class="modal-overlay" x-show="modal === 'complete'" x-cloak @click.self="close()">
            <form method="POST" :action="step.complete_url" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">task_alt</span>Mark step as done</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-800 font-medium mb-3" x-text="step.title"></p>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Date completed</label>
                    <input type="date" name="completed_at" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-[11px] text-gray-500 mt-1">Use the actual date (e.g. the date the writ was received). Deadlines that depend on this step are counted from it.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Notes (optional)</label>
                    <textarea name="notes" rows="3" :value="step.notes || ''" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Mark as done</button>
                </div>
            </form>
        </div>

        {{-- Due date and notes --}}
        <div class="modal-overlay" x-show="modal === 'edit'" x-cloak @click.self="close()">
            <form method="POST" :action="step.update_url" class="modal-panel">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">edit_calendar</span>Edit step</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-800 font-medium mb-3" x-text="step.title"></p>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Due date</label>
                    <input type="date" name="due_date" :value="step.due_date" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-[11px] text-gray-500 mt-1">
                        <span x-show="step.sla">SLA rule: <span x-text="step.sla"></span>. </span>Leave empty to use the SLA rule.
                    </p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Notes</label>
                    <textarea name="notes" rows="3" :value="step.notes || ''" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>

        {{-- Add a step to this case only --}}
        <div class="modal-overlay" x-show="modal === 'add'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('case.workflow.steps.store', $case->id) }}" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">add_task</span>Add step</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Step *</label>
                    <input type="text" name="title" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Stage</label>
                    <input type="text" name="stage" list="workflow-stages" maxlength="150" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <datalist id="workflow-stages">
                        @foreach($steps->pluck('stage')->filter()->unique() as $stage)<option value="{{ $stage }}">@endforeach
                    </datalist>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Due date</label>
                    <input type="date" name="due_date" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add step</button>
                </div>
            </form>
        </div>
    @endif
</div>
