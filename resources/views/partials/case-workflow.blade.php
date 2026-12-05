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
    // Add-on stage offered on the enforcement step (e.g. "Penguatkuasaan Penghakiman")
    $enforcementTemplate = $workflowTemplates->first(fn ($t) => ! $t->section_code && str_starts_with(mb_strtolower($t->name), 'penguatkuasaan'));
    $canOpenRelated = auth()->user()->can('create-cases');
    $stepShortcuts = function ($step) use ($latestLetter, $fileViewUrl, $kycClientForSteps, $canEdit, $enforcementTemplate, $case, $canOpenRelated) {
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
        if ((str_contains($t, 'akaun klien') || str_contains($t, 'client account')) && auth()->user()->can('view-accounting')) {
            $out[] = ['label' => 'Client account', 'icon' => 'account_balance_wallet', 'href' => '#client-account'];
        }
        if ($canEdit && $enforcementTemplate && $step->isOpen() && (str_contains($t, 'penguatkuasaan penghakiman') || str_contains($t, 'enforcement of judgment'))) {
            $out[] = ['label' => 'Add enforcement steps', 'icon' => 'playlist_add', 'append' => $enforcementTemplate->id];
        }
        // Appeals and insolvency petitions are separate proceedings with their own case number.
        $key = (string) $step->step_key;
        $relation = match (true) {
            str_starts_with($key, 'appeal') || str_contains($t, 'notis rayuan') || str_contains($t, 'notice of appeal') => 'appeal',
            str_starts_with($key, 'insolvency') || str_contains($t, 'kebankrapan') || str_contains($t, 'penggulungan') => 'bankruptcy',
            default => null,
        };
        if ($relation && $step->status !== 'skipped') {
            $existing = $case->relatedCases->first(fn ($c) => $relation === 'appeal' ? $c->relation_type === 'appeal' : in_array($c->relation_type, ['bankruptcy', 'winding_up'], true));
            if ($existing) {
                $out[] = ['label' => \App\Support\CaseRelation::short($existing->relation_type) . ' case ' . $existing->case_number, 'icon' => 'call_split', 'href' => route('case.show', $existing->id)];
            } elseif ($canOpenRelated && $step->status !== 'waiting') {
                $out[] = ['label' => $relation === 'appeal' ? 'Open appeal case' : 'Open bankruptcy / winding-up case', 'icon' => 'call_split', 'href' => route('case.create', ['related_to' => $case->id, 'relation' => $relation])];
            }
        }
        if ($step->records_judgment && $step->status === 'done') {
            $out[] = ['label' => 'Judgment record', 'icon' => 'gavel', 'href' => '#judgment'];
        }
        return $out;
    };
    $role = mb_strtolower((string) $case->client_role);
    $suggested = $workflowTemplates->filter(fn ($t) => $sectionCode && $t->section_code === $sectionCode)
        ->sortBy(fn ($t) => ($case->client_side && $t->client_side === $case->client_side ? 0 : 2) + ($role !== '' && str_contains(mb_strtolower((string) $t->client_role), $role) ? 0 : 1));
    $others = $workflowTemplates->diff($suggested);
    $templateLabel = fn ($t) => $t->name . ($t->client_role ? ' (' . $t->client_role . ')' : '');
    $canUpload = auth()->user()->can('upload-files');
    $canViewFiles = auth()->user()->can('view-files');
    if ($workflow) {
        $stepFileTypes = \App\Models\FileType::withoutGlobalScope(\App\Scopes\FirmScope::class)
            ->where('firm_id', $case->firm_id)->where('status', 'active')->orderBy('description')->pluck('description', 'code');
        $linkableFiles = $case->files->where('firm_id', $case->firm_id)->whereNull('workflow_step_id')->sortByDesc('created_at')
            ->map(fn ($f) => ['id' => $f->id, 'name' => $f->file_name . ($f->description ? ' - ' . $f->description : '') . ' (' . $f->created_at->format('d M Y') . ')'])->values();
        $steps = $workflow->steps;
        $byId = $steps->keyBy('id');
        // Waiting steps (opened only by another step's outcome) are not counted
        $counted = $steps->where('status', '!=', 'waiting');
        $closedCount = $counted->whereIn('status', ['done', 'skipped'])->count();
        $progress = $counted->count() ? (int) round($closedCount / $counted->count() * 100) : 0;
        $waitingCount = $steps->count() - $counted->count();
        $openedBy = [];
        foreach ($steps as $s) {
            foreach ($s->outcomeOptions() as $o) {
                foreach ((array) ($o['activate'] ?? []) as $k) {
                    $openedBy[$k][] = \Illuminate\Support\Str::limit($s->title, 45) . ' → ' . $o['label'];
                }
            }
        }
        $judgmentResults = \App\Support\Judgment::RESULTS;
        $courtLevels = \App\Support\Judgment::COURT_LEVELS;
        $defaultCourtLevel = $case->court_level ?: \App\Support\Judgment::levelFromJurisdiction($case->jurisdiction);
        $overdueCount = $steps->filter->isOverdue()->count();
        $dueSoonCount = $steps->filter(fn ($s) => $s->isOpen() && $s->due_date && ! $s->isOverdue() && $s->daysLeft() <= 7)->count();
        $nextStep = $steps->first(fn ($s) => $s->isOpen() && ! $s->is_optional) ?? $steps->first->isOpen();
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
                    <button type="button" @click="open('append', { template_id: '' })" class="bg-white text-blue-600 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50" title="Add the steps of another template to the end of this workflow (e.g. enforcement after judgment)">
                        <span class="material-icons text-xs mr-1">playlist_add</span>Add Stage
                    </button>
                    <button type="button" @click="open('change')" class="bg-white text-blue-600 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50" title="Load another workflow template from Settings">
                        <span class="material-icons text-xs mr-1">swap_horiz</span>Change Workflow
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
        @if($errors->has('attachments') || $errors->has('attachments.*'))
            <div class="mb-3 px-3 py-2 bg-red-50 border border-red-200 text-xs text-red-700 rounded-sm">{{ $errors->first('attachments') ?: $errors->first('attachments.*') }}</div>
        @endif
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
                    <div class="text-sm font-semibold text-gray-900">{{ $closedCount }} / {{ $counted->count() }} steps</div>
                    <div class="h-1.5 bg-gray-100 rounded-sm mt-2 overflow-hidden"><div class="h-full bg-blue-600" style="width: {{ $progress }}%"></div></div>
                    @if($waitingCount)<div class="text-[11px] text-gray-500 mt-1" title="Steps that only apply after another step's outcome">+ {{ $waitingCount }} waiting for an outcome</div>@endif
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
                    @php
                        $stageCounted = $stageSteps->where('status', '!=', 'waiting');
                        $stageDone = $stageCounted->whereIn('status', ['done', 'skipped'])->count();
                    @endphp
                    <div class="px-3 py-2 bg-gray-50 flex items-center justify-between {{ $stageCounted->isEmpty() ? 'opacity-60' : '' }}">
                        <span class="text-xs font-semibold text-gray-700">{{ $stage }}</span>
                        <span class="text-[11px] text-gray-500">{{ $stageCounted->isEmpty() ? 'Waiting' : $stageDone.'/'.$stageCounted->count() }}</span>
                    </div>
                    @foreach($stageSteps as $step)
                        @php
                            $overdue = $step->isOverdue();
                            $days = $step->daysLeft();
                            $base = $step->sla_base_step_id ? $byId->get($step->sla_base_step_id) : null;
                            $icon = match (true) {
                                $step->status === 'done' => ['check_circle', 'text-green-600'],
                                $step->status === 'skipped' => ['do_not_disturb_on', 'text-gray-400'],
                                $step->status === 'waiting' => ['hourglass_empty', 'text-gray-300'],
                                $overdue => ['error', 'text-red-600'],
                                default => ['radio_button_unchecked', 'text-gray-400'],
                            };
                            $slaLabel = collect([
                                $step->sla_months ? $step->sla_months.' '.\Illuminate\Support\Str::plural('month', $step->sla_months) : null,
                                $step->sla_days ? $step->sla_days.($step->sla_working_days ? ' working days' : ' days') : null,
                            ])->filter()->implode(' + ');
                            $payload = [
                                'id' => $step->id,
                                'title' => $step->title,
                                'notes' => $step->notes,
                                'due_date' => $step->due_date_manual ? $step->due_date?->toDateString() : '',
                                'sla' => $slaLabel !== '' ? $slaLabel.' after '.($base->title ?? ($step->sla_start_date ? 'stage start ('.$fmt($step->sla_start_date).')' : 'workflow start')) : null,
                                'complete_url' => route('case.workflow.steps.complete', [$case->id, $step->id]),
                                'attach_url' => route('case.workflow.steps.attach', [$case->id, $step->id]),
                                'requires_attachment' => $step->requires_attachment,
                                'attachment_hint' => $step->attachment_hint,
                                'attachment_file_type' => $step->attachment_file_type ?? '',
                                'has_files' => $step->attachments->isNotEmpty(),
                                'update_url' => route('case.workflow.steps.update', [$case->id, $step->id]),
                                'outcomes' => collect($step->outcomeOptions())->map(fn ($o) => ['label' => $o['label'], 'result' => $o['result'] ?? ''])->values()->all(),
                                'records_judgment' => $step->records_judgment,
                                // An existing judgment (e.g. recorded on the case card) fills the form
                                'default_date' => $step->records_judgment && $case->judgment_date ? $case->judgment_date->toDateString() : '',
                                'judgment_result' => $step->records_judgment ? (string) $case->judgment_result : '',
                                'judgment_notes' => $step->records_judgment ? (string) $case->judgment_notes : '',
                            ];
                        @endphp
                        <div class="px-3 py-2.5 flex items-start gap-3 {{ $overdue ? 'bg-red-50/60' : '' }} {{ $step->status === 'waiting' ? 'bg-gray-50/70' : '' }}">
                            <span class="material-icons {{ $icon[1] }} mt-0.5">{{ $icon[0] }}</span>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-medium {{ $step->status === 'pending' ? 'text-gray-900' : ($step->status === 'waiting' ? 'text-gray-400' : 'text-gray-500') }} {{ $step->status === 'skipped' ? 'line-through' : '' }}">{{ $step->title }}</span>
                                    @if($step->status === 'waiting')
                                        <span class="text-[10px] px-1.5 py-0.5 rounded-sm bg-gray-100 text-gray-500">Waiting for an outcome</span>
                                    @endif
                                    @if($step->outcome)
                                        <span class="inline-flex items-center text-[10px] px-1.5 py-0.5 rounded-sm bg-blue-100 text-blue-800"><span class="material-icons" style="font-size:11px">call_split</span>&nbsp;{{ $step->outcome }}</span>
                                    @elseif($step->isOpen() && $step->outcomeOptions())
                                        <span class="inline-flex items-center text-[10px] px-1.5 py-0.5 rounded-sm bg-blue-50 text-blue-700" title="Choose the outcome when marking done: {{ implode(' / ', array_column($step->outcomeOptions(), 'label')) }}"><span class="material-icons" style="font-size:11px">call_split</span>&nbsp;Choose outcome</span>
                                    @endif
                                    @if($step->is_optional)
                                        <span class="text-[10px] px-1.5 py-0.5 rounded-sm bg-gray-100 text-gray-600">Optional</span>
                                    @endif
                                    @if($step->isOpen() && $step->missingAttachment())
                                        <span class="inline-flex items-center text-[10px] px-1.5 py-0.5 rounded-sm bg-amber-100 text-amber-800" title="{{ $step->attachment_hint }}"><span class="material-icons" style="font-size:11px">attach_file</span>Attachment required</span>
                                    @endif
                                </div>
                                @if($step->description && $step->status !== 'waiting')
                                    <p class="text-[11px] text-gray-500 mt-0.5">{{ $step->description }}</p>
                                @endif
                                @if($step->status === 'waiting')
                                    <p class="text-[11px] text-gray-400 mt-0.5">Opens if: {{ implode('; ', $openedBy[$step->step_key] ?? ['chosen by hand']) }}</p>
                                @endif
                                @if($step->notes)
                                    <p class="text-[11px] text-gray-700 mt-1"><span class="material-icons text-gray-400 mr-0.5">sticky_note_2</span>{{ $step->notes }}</p>
                                @endif
                                @if($step->requires_attachment && $step->attachment_hint && $step->status === 'pending')
                                    <p class="text-[11px] text-amber-700 mt-0.5">Attach: {{ $step->attachment_hint }}</p>
                                @endif
                                @if($step->attachments->isNotEmpty())
                                    <div class="mt-1.5 space-y-1">
                                        @foreach($step->attachments as $att)
                                            <div class="flex items-center gap-1.5 text-[11px]">
                                                <span class="material-icons text-gray-400" style="font-size:13px">description</span>
                                                @if($canViewFiles)
                                                    <a href="{{ $fileViewUrl($att) }}" target="_blank" class="text-blue-700 hover:underline truncate max-w-xs" title="{{ $att->file_name }}">{{ $att->file_name }}</a>
                                                @else
                                                    <span class="text-gray-700 truncate max-w-xs">{{ $att->file_name }}</span>
                                                @endif
                                                <span class="text-gray-400">{{ $att->created_at->format('d M Y') }}</span>
                                                @if($canEdit)
                                                    <form method="POST" action="{{ route('case.workflow.steps.detach', [$case->id, $step->id, $att->id]) }}" data-confirm="Unlink &quot;{{ $att->file_name }}&quot; from this step? The file stays in the case files.">
                                                        @csrf @method('DELETE')
                                                        <button type="submit" class="text-gray-400 hover:text-red-600 flex items-center" title="Unlink from step"><span class="material-icons" style="font-size:13px">link_off</span></button>
                                                    </form>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                @php $shortcuts = $stepShortcuts($step); @endphp
                                @if($shortcuts)
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                        @foreach($shortcuts as $sc)
                                            @if(! empty($sc['muted']))
                                                <span class="inline-flex items-center text-[11px] text-gray-500"><span class="material-icons text-[13px] mr-0.5">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</span>
                                            @elseif(! empty($sc['append']))
                                                <button type="button" @click="open('append', { template_id: '{{ $sc['append'] }}' })" class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium text-blue-700 bg-blue-50 border border-blue-200 hover:bg-blue-100" style="border-radius: 2px"><span class="material-icons text-[13px] mr-1">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</button>
                                            @elseif(! empty($sc['dispatch']))
                                                <button type="button" @click="$dispatch('open-letter', '{{ $sc['dispatch'] }}')" class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium text-blue-700 bg-blue-50 border border-blue-200 hover:bg-blue-100" style="border-radius: 2px"><span class="material-icons text-[13px] mr-1">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</button>
                                            @else
                                                <a href="{{ $sc['href'] }}" @if(! empty($sc['blank'])) target="_blank" @endif class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium text-blue-700 bg-blue-50 border border-blue-200 hover:bg-blue-100" style="border-radius: 2px"><span class="material-icons text-[13px] mr-1">{{ $sc['icon'] }}</span>{{ $sc['label'] }}</a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                                @if(in_array($step->status, ['done', 'skipped'], true))
                                    <p class="text-[11px] text-gray-500 mt-1">
                                        {{ $step->status === 'done' ? 'Done' : 'Skipped' }} {{ $fmt($step->completed_at) }}{{ $step->completedBy ? ' by '.$step->completedBy->name : '' }}
                                        @if($step->status === 'skipped' && $step->branchStep)
                                            · not needed after "{{ \Illuminate\Support\Str::limit($step->branchStep->title, 40) }}" → {{ $step->branchStep->outcome }}
                                        @endif
                                    </p>
                                @elseif($step->branchStep)
                                    <p class="text-[11px] text-blue-700 mt-1">Opened by "{{ \Illuminate\Support\Str::limit($step->branchStep->title, 40) }}" → {{ $step->branchStep->outcome }}</p>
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
                                    @elseif($slaLabel !== '' && $base)
                                        <div class="text-[11px] text-gray-500">{{ $slaLabel }} after<br><span class="text-gray-700">{{ \Illuminate\Support\Str::limit($base->title, 40) }}</span></div>
                                    @endif
                                @elseif($step->due_date)
                                    <div class="text-[11px] text-gray-400">Due {{ $fmt($step->due_date) }}</div>
                                @endif
                            </div>

                            @if($canEdit)
                                <div class="w-48 shrink-0 flex justify-end gap-1.5">
                                    <button type="button" @click='open("attach", @json($payload))' class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Attach a document">
                                        <span class="material-icons text-xs">attach_file</span>
                                    </button>
                                    @if($step->status === 'waiting')
                                        <form method="POST" action="{{ route('case.workflow.steps.activate', [$case->id, $step->id]) }}">
                                            @csrf
                                            <button type="submit" class="border border-blue-300 bg-white text-blue-700 px-2 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-blue-50" title="This step applies to the case: open it now">
                                                <span class="material-icons text-xs mr-0.5">play_arrow</span>Open now
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('case.workflow.steps.skip', [$case->id, $step->id]) }}" data-confirm="Skip &quot;{{ $step->title }}&quot;? It does not apply to this case.">
                                            @csrf
                                            <button type="submit" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Skip (not applicable)">
                                                <span class="material-icons text-xs">redo</span>
                                            </button>
                                        </form>
                                    @elseif($step->status === 'pending')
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
                                        <form method="POST" action="{{ route('case.workflow.steps.reopen', [$case->id, $step->id]) }}"
                                              @if($step->outcome) data-confirm="Reopen &quot;{{ $step->title }}&quot;? Steps opened or skipped by its outcome (&quot;{{ $step->outcome }}&quot;) go back to waiting, unless they are already done." @endif>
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
        {{-- Mark step as done / attach documents (one form, the action switches) --}}
        <div class="modal-overlay" x-show="modal === 'complete' || modal === 'attach'" x-cloak @click.self="close()">
            <form method="POST" :action="modal === 'complete' ? step.complete_url : step.attach_url" enctype="multipart/form-data" class="modal-panel"
                  x-data="{ picked: 0, linked: '', outcomeResult: '' }" x-effect="if (modal && step) { picked = 0; linked = ''; outcomeResult = ''; const f = $el.querySelector('input[type=file]'); if (f) f.value = ''; }">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons" x-text="modal === 'complete' ? 'task_alt' : 'attach_file'"></span><span x-text="modal === 'complete' ? 'Mark step as done' : 'Attach document'"></span></h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-800 font-medium mb-3" x-text="step.title"></p>
                <template x-if="modal === 'complete'">
                    <div>
                        <div class="mb-3">
                            <label class="block text-xs font-medium text-gray-700 mb-1">Date completed</label>
                            <input type="date" name="completed_at" :value="step.default_date || @js(now()->toDateString())" max="{{ now()->toDateString() }}" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="text-[11px] text-gray-500 mt-1">Use the actual date (e.g. the date the writ was received). Deadlines that depend on this step are counted from it.</p>
                        </div>
                        <template x-if="step.outcomes && step.outcomes.length">
                            <div class="mb-3">
                                <label class="block text-xs font-medium text-gray-700 mb-1">Outcome *</label>
                                <div class="space-y-1">
                                    <template x-for="o in step.outcomes" :key="o.label">
                                        <label class="flex items-center text-xs text-gray-800">
                                            <input type="radio" name="outcome" :value="o.label" required
                                                   @change="outcomeResult = o.result || ''; const r = $el.closest('form').querySelector('[name=judgment_result]'); if (r) r.value = o.result || step.judgment_result || ''"
                                                   class="border-gray-300 text-blue-600 mr-2">
                                            <span x-text="o.label"></span>
                                        </label>
                                    </template>
                                </div>
                                <p class="text-[11px] text-gray-500 mt-1">The outcome opens the steps that now apply and skips the ones that no longer do.</p>
                            </div>
                        </template>
                        <template x-if="step.records_judgment">
                            <div class="mb-3 border border-purple-200 bg-purple-50 rounded-sm p-3">
                                <div class="text-xs font-medium text-purple-900 mb-2 flex items-center"><span class="material-icons text-sm mr-1">gavel</span>Judgment</div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Result *</label>
                                        <select name="judgment_result" :required="!outcomeResult" x-init="$el.value = step.judgment_result || ''" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                                            <option value="">Select...</option>
                                            @foreach($judgmentResults as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Court *</label>
                                        <select name="court_level" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                                            <option value="">Select...</option>
                                            @foreach($courtLevels as $code => $label)<option value="{{ $code }}" @selected($defaultCourtLevel === $code)>{{ $label }}</option>@endforeach
                                        </select>
                                    </div>
                                </div>
                                <p class="text-[11px] text-gray-600 mt-2">Date completed = date of the judgment. The Notice of Appeal deadline is counted from it: 14 days for a Subordinate Court, 1 month for the High Court or Court of Appeal. Notes are kept with the judgment.</p>
                            </div>
                        </template>
                        <div class="mb-3">
                            <label class="block text-xs font-medium text-gray-700 mb-1">Notes (optional)</label>
                            <textarea name="notes" rows="2" :value="step.notes || step.judgment_notes || ''" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                        </div>
                    </div>
                </template>

                <div class="border rounded-sm p-3" :class="modal === 'complete' && step.requires_attachment && !step.has_files ? 'border-amber-300 bg-amber-50' : 'border-gray-200 bg-gray-50'">
                    <div class="text-xs font-medium text-gray-700 mb-1">
                        <span x-show="modal === 'complete' && step.requires_attachment && !step.has_files">Document required *</span>
                        <span x-show="!(modal === 'complete' && step.requires_attachment && !step.has_files)">Attachments<span x-show="modal === 'complete'"> (optional)</span></span>
                    </div>
                    <p class="text-[11px] text-amber-800 mb-2" x-show="step.requires_attachment && step.attachment_hint" x-text="'Attach: ' + step.attachment_hint"></p>
                    <p class="text-[11px] text-gray-500 mb-2" x-show="step.has_files">This step already has a document. You can add more.</p>
                    @if($canUpload)
                        <input type="file" name="attachments[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.zip,.rar"
                               @change="picked = $event.target.files.length"
                               class="block w-full text-xs text-gray-700 file:mr-2 file:py-1.5 file:px-3 file:border-0 file:rounded-sm file:text-xs file:bg-blue-600 file:text-white hover:file:bg-blue-700">
                        <p class="text-[11px] text-gray-500 mt-1">PDF, Word, Excel, image, ZIP or RAR, up to 10 MB each. Saved in the case files (File Management), linked to this step.</p>
                        <div class="mt-2">
                            <label class="block text-[11px] font-medium text-gray-700 mb-1">File type</label>
                            <select name="file_type" class="w-full px-3 py-1.5 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Default for this step</option>
                                @foreach($stepFileTypes as $code => $label)
                                    <option value="{{ $code }}" :selected="step.attachment_file_type === @js($code)">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <p class="text-[11px] text-gray-500">You do not have permission to upload files. You can link a file already in this case.</p>
                    @endif
                    @if($linkableFiles->isNotEmpty())
                        <div class="mt-2">
                            <label class="block text-[11px] font-medium text-gray-700 mb-1">Or link a file already in this case (e.g. a generated letter)</label>
                            <select name="existing_files[]" x-model="linked" class="w-full px-3 py-1.5 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">None</option>
                                @foreach($linkableFiles as $lf)
                                    <option value="{{ $lf['id'] }}">{{ \Illuminate\Support\Str::limit($lf['name'], 90) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary"
                            :disabled="(modal === 'attach' && !picked && !linked) || (modal === 'complete' && step.requires_attachment && !step.has_files && !picked && !linked)"
                            :class="{ 'opacity-50 cursor-not-allowed': (modal === 'attach' && !picked && !linked) || (modal === 'complete' && step.requires_attachment && !step.has_files && !picked && !linked) }"
                            x-text="modal === 'complete' ? 'Mark as done' : 'Attach'"></button>
                </div>
            </form>
        </div>

        {{-- Load another workflow template --}}
        <div class="modal-overlay" x-show="modal === 'change'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('case.workflow.start', $case->id) }}" class="modal-panel"
                  data-confirm="Change this case's workflow? Open steps and due dates of the current workflow are replaced by the new template.">
                @csrf
                <input type="hidden" name="replace" value="1">
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">swap_horiz</span>Change workflow</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-600 mb-3">Load another template from Settings &gt; Template &gt; Workflow Templates. Current: <span class="font-medium text-gray-800">{{ $workflow->name }}</span></p>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Workflow template *</label>
                    <select name="workflow_template_id" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Select a workflow...</option>
                        @if($suggested->isNotEmpty())
                            <optgroup label="Suggested for this case">
                                @foreach($suggested as $t)<option value="{{ $t->id }}">{{ $templateLabel($t) }}</option>@endforeach
                            </optgroup>
                        @endif
                        <optgroup label="{{ $suggested->isNotEmpty() ? 'Other workflows' : 'All workflows' }}">
                            @foreach($others as $t)<option value="{{ $t->id }}">{{ $templateLabel($t) }}</option>@endforeach
                        </optgroup>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Start date</label>
                    <input type="date" name="started_at" value="{{ $workflow->started_at?->toDateString() ?? now()->toDateString() }}" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-[11px] text-gray-500 mt-1">SLA deadlines that count from the workflow start use this date.</p>
                </div>
                <label class="inline-flex items-start text-xs text-gray-700">
                    <input type="checkbox" name="keep_finished" value="1" checked class="rounded-sm border-gray-300 text-blue-600 mr-2 mt-0.5">
                    <span>Keep steps already done or skipped (matched by step name), with their attachments</span>
                </label>
                <p class="text-[11px] text-gray-500 mt-2">Files attached to steps are never deleted. They stay in the case files.</p>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Change workflow</button>
                </div>
            </form>
        </div>

        {{-- Add another template's steps (a stage) to the end of this workflow --}}
        <div class="modal-overlay" x-show="modal === 'append'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('case.workflow.append', $case->id) }}" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">playlist_add</span>Add stage</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-600 mb-3">Adds the steps of another template to the end of this workflow, e.g. the enforcement stage (garnishee, writ of seizure and sale, judgment debtor summons) after judgment. Steps already here are not changed.</p>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Template *</label>
                    <select name="workflow_template_id" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Select a template...</option>
                        @foreach($workflowTemplates as $t)
                            <option value="{{ $t->id }}" :selected="step.template_id == '{{ $t->id }}'">{{ $templateLabel($t) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Start date</label>
                    <input type="date" name="started_at" value="{{ now()->toDateString() }}" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-[11px] text-gray-500 mt-1">Deadlines of the new steps that count from the start use this date.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add stage</button>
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
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Due date</label>
                    <input type="date" name="due_date" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div x-data="{ req: false }">
                    <label class="inline-flex items-center text-xs text-gray-700">
                        <input type="checkbox" name="requires_attachment" value="1" x-model="req" class="rounded-sm border-gray-300 text-blue-600 mr-2">
                        Requires attachment to mark done
                    </label>
                    <input type="text" name="attachment_hint" x-show="req" :disabled="!req" x-cloak maxlength="255" placeholder="What to attach, e.g. Copy of the letter sent" class="mt-2 w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add step</button>
                </div>
            </form>
        </div>
    @endif
</div>
