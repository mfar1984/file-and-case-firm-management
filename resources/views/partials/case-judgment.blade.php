{{-- Court judgment of the case (B5) and the Notice of Appeal deadline. Needs $case (with workflow.steps loaded). --}}
@php
    use App\Support\Judgment;
    $judgmentSteps = $case->workflow?->steps->where('records_judgment', true) ?? collect();
    $appealStep = $case->workflow?->steps->firstWhere('appeal_deadline', true);
    $showJudgment = $case->judgment_date || $judgmentSteps->isNotEmpty() || $case->jurisdiction;
    $canEditJudgment = auth()->user()->can('edit-cases');
    $appealDeadline = Judgment::caseDeadline($case);
    $appealDays = $appealDeadline ? (int) today()->diffInDays($appealDeadline, false) : null;
    $resultTone = match ($case->judgment_result) {
        'won' => 'bg-green-100 text-green-800',
        'lost' => 'bg-red-100 text-red-800',
        'partial' => 'bg-amber-100 text-amber-800',
        default => 'bg-gray-100 text-gray-800',
    };
    $judgmentLevel = $case->court_level ?: Judgment::levelFromJurisdiction($case->jurisdiction);
@endphp

@if($showJudgment)
<div id="judgment" class="bg-blue-50 p-4 rounded-sm mb-6 scroll-mt-4" x-data="{ editJudgment: {{ old('judgment_date') !== null && $errors->any() ? 'true' : 'false' }} }" @keydown.escape.window="editJudgment = false">
    <div class="p-2 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-700 text-white -mx-4 -mt-4">
        <div class="flex justify-between items-center gap-2">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-xs">gavel</span>
                <h2 class="text-sm font-semibold">Court Judgment</h2>
            </div>
            @if($canEditJudgment)
                <button type="button" @click="editJudgment = true" class="bg-white text-blue-600 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50">
                    <span class="material-icons text-xs mr-1">{{ $case->judgment_date ? 'edit' : 'add' }}</span>{{ $case->judgment_date ? 'Edit' : 'Record Judgment' }}
                </button>
            @endif
        </div>
    </div>

    <div class="pt-4">
        @if(! $case->judgment_date)
            <p class="text-xs text-gray-600">No judgment recorded yet.
                @if($judgmentSteps->isNotEmpty()) It is recorded when the workflow step "{{ $judgmentSteps->first()->title }}" is marked done, or with Record Judgment.@endif
            </p>
        @else
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="bg-white border border-gray-200 rounded-sm p-3">
                    <div class="text-[11px] text-gray-500">Result</div>
                    <span class="inline-block mt-1 text-xs font-semibold px-2 py-0.5 rounded-sm {{ $resultTone }}">{{ Judgment::RESULTS[$case->judgment_result] ?? $case->judgment_result }}</span>
                </div>
                <div class="bg-white border border-gray-200 rounded-sm p-3">
                    <div class="text-[11px] text-gray-500">Date of judgment</div>
                    <div class="text-sm font-semibold text-gray-900">{{ $case->judgment_date->format('d M Y') }}</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-sm p-3">
                    <div class="text-[11px] text-gray-500">Court</div>
                    <div class="text-xs font-semibold text-gray-900">{{ Judgment::COURT_LEVELS[$case->court_level] ?? '-' }}</div>
                </div>
                <div class="bg-white border rounded-sm p-3 {{ $appealDeadline && $appealDays !== null && $appealDays >= 0 && $appealDays <= 7 && ! in_array($appealStep?->status, ['done', 'skipped'], true) ? 'border-amber-300 bg-amber-50' : 'border-gray-200' }}">
                    <div class="text-[11px] text-gray-500">Notice of Appeal deadline</div>
                    @if($appealDeadline)
                        <div class="text-sm font-semibold text-gray-900">{{ $appealDeadline->format('d M Y') }}</div>
                        <div class="text-[11px] text-gray-500 mt-0.5">
                            @if($appealStep && in_array($appealStep->status, ['done', 'skipped'], true))
                                Step {{ $appealStep->status === 'done' ? 'done' : 'skipped' }}{{ $appealStep->branchStep?->outcome ? ' ('.$appealStep->branchStep->outcome.')' : '' }}
                            @elseif($appealDays < 0)
                                Passed {{ abs($appealDays) }} {{ abs($appealDays) === 1 ? 'day' : 'days' }} ago
                            @elseif($appealDays === 0)
                                Today
                            @else
                                {{ $appealDays }} {{ $appealDays === 1 ? 'day' : 'days' }} left
                            @endif
                        </div>
                    @else
                        <div class="text-xs text-gray-500">-</div>
                    @endif
                </div>
            </div>
            @if($appealDeadline)
                <p class="text-[11px] text-gray-500 mt-2">{{ ucfirst((string) Judgment::appealRule($case->court_level)) }}, moved to the next working day if it falls on a weekend or public holiday. Check the period that applies to the case (e.g. leave requirements, extensions).</p>
            @elseif($case->court_level === 'persekutuan')
                <p class="text-[11px] text-gray-500 mt-2">Decision of the Federal Court: no Notice of Appeal deadline.</p>
            @endif
            @if($appealStep && $appealStep->status === 'waiting' && in_array($case->judgment_result, ['lost', 'partial'], true))
                <p class="text-[11px] text-amber-700 mt-1">The workflow's Notice of Appeal step is still waiting: mark the judgment step done and choose the outcome to open it with this deadline.</p>
            @endif
            @if($case->judgment_notes)
                <p class="text-xs text-gray-700 mt-2"><span class="material-icons text-gray-400 align-middle mr-0.5" style="font-size:14px">sticky_note_2</span>{{ $case->judgment_notes }}</p>
            @endif
        @endif
    </div>

    @if($canEditJudgment)
        <div class="modal-overlay" x-show="editJudgment" x-cloak @click.self="editJudgment = false">
            <form method="POST" action="{{ route('case.judgment.update', $case->id) }}" class="modal-panel">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">gavel</span>{{ $case->judgment_date ? 'Edit judgment' : 'Record judgment' }}</h3>
                    <button type="button" class="modal-close" @click="editJudgment = false" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Date of judgment *</label>
                        <input type="date" name="judgment_date" required max="{{ now()->toDateString() }}" value="{{ old('judgment_date', $case->judgment_date?->toDateString() ?? now()->toDateString()) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                        @error('judgment_date')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Result (for our client) *</label>
                        <select name="judgment_result" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            <option value="">Select...</option>
                            @foreach(Judgment::RESULTS as $code => $label)<option value="{{ $code }}" @selected(old('judgment_result', $case->judgment_result) === $code)>{{ $label }}</option>@endforeach
                        </select>
                        @error('judgment_result')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Court *</label>
                        <select name="court_level" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            <option value="">Select...</option>
                            @foreach(Judgment::COURT_LEVELS as $code => $label)<option value="{{ $code }}" @selected(old('court_level', $judgmentLevel) === $code)>{{ $label }}</option>@endforeach
                        </select>
                        @error('court_level')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Notes</label>
                        <textarea name="judgment_notes" rows="2" maxlength="2000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs" placeholder="e.g. Judgment for RM50,000 with costs RM5,000">{{ old('judgment_notes', $case->judgment_notes) }}</textarea>
                    </div>
                    <p class="text-[11px] text-gray-500">Saved as the case's judgment and added to the timeline. Once the workflow's Notice of Appeal step is open, it takes its due date from this judgment. The outcome that opens the next steps (appeal or enforcement) is chosen on the workflow step.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="editJudgment = false">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    @endif
</div>
@endif
