{{-- Related cases: the case this one was opened from, and cases opened from it
     (appeal, bankruptcy, winding-up, enforcement). Expects $case. --}}
@php
    use App\Support\CaseRelation;
    $relatedFrom = $case->relatedFrom;
    $relatedCases = $case->relatedCases->sortByDesc('created_at');
    $canOpenRelated = auth()->user()->can('create-cases');
    $canLinkRelated = auth()->user()->can('edit-cases');
    // Cases of the same firm this one may be linked under: not itself, nor a case opened from it
    // (deeper loops are refused when saving).
    $linkChoices = $canLinkRelated && ! $relatedFrom
        ? \App\Models\CourtCase::withoutGlobalScopes()->where('firm_id', $case->firm_id)
            ->whereNotIn('id', array_merge([$case->id], $relatedCases->pluck('id')->all()))
            ->orderBy('case_number')->pluck('case_number', 'id')
        : collect();
    $showRelated = $relatedFrom || $relatedCases->isNotEmpty() || $canOpenRelated || $canLinkRelated;
    $relationTone = fn ($type) => match ($type) {
        'appeal' => 'bg-purple-100 text-purple-700',
        'bankruptcy', 'winding_up' => 'bg-red-100 text-red-700',
        'enforcement' => 'bg-amber-100 text-amber-700',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp
@if($showRelated)
<div id="related" class="bg-blue-50 p-4 rounded-sm mb-6 scroll-mt-4"
     x-data="{ linkRelated: {{ $errors->has('related_case_id') || $errors->has('relation_type') ? 'true' : 'false' }}, openMenu: false }"
     @keydown.escape.window="linkRelated = false; openMenu = false">
    <div class="p-2 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-700 text-white -mx-4 -mt-4">
        <div class="flex justify-between items-center gap-2">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-xs">call_split</span>
                <h2 class="text-sm font-semibold">Related Cases</h2>
            </div>
            <div class="flex items-center gap-2">
                @if($canLinkRelated && ! $relatedFrom && $linkChoices->isNotEmpty())
                    <button type="button" @click="linkRelated = true" class="bg-white text-blue-600 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50">
                        <span class="material-icons text-xs mr-1">link</span>Link to existing case
                    </button>
                @endif
                @if($canOpenRelated)
                    <div class="relative" @click.outside="openMenu = false">
                        <button type="button" @click="openMenu = !openMenu" class="bg-white text-blue-600 px-3 py-1 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50">
                            <span class="material-icons text-xs mr-1">add</span>Open related case<span class="material-icons text-xs ml-1">expand_more</span>
                        </button>
                        <div x-show="openMenu" x-cloak class="absolute right-0 mt-1 w-56 bg-white border border-gray-200 shadow-lg rounded-sm z-20 py-1">
                            @foreach(CaseRelation::TYPES as $key => $label)
                                <a href="{{ route('case.create', ['related_to' => $case->id, 'relation' => $key]) }}" class="block px-3 py-1.5 text-xs text-gray-700 hover:bg-blue-50">{{ $label }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="pt-4 space-y-3">
        @if($relatedFrom)
            <div class="bg-white border border-gray-200 rounded-sm p-3 flex flex-wrap items-center gap-2 text-xs">
                <span class="text-gray-500">Opened from</span>
                <span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold rounded-sm {{ $relationTone($case->relation_type) }}">{{ CaseRelation::short($case->relation_type) }}</span>
                <a href="{{ route('case.show', $relatedFrom->id) }}" class="text-blue-600 hover:underline font-medium">{{ $relatedFrom->case_number }}</a>
                <span class="text-gray-600 truncate max-w-md">{{ $relatedFrom->title }}</span>
                @if($relatedFrom->judgment_date)
                    <span class="text-gray-500">· judgment {{ $relatedFrom->judgment_date->format('d/m/Y') }}</span>
                @endif
                @if($canLinkRelated)
                    <form method="POST" action="{{ route('case.related.unlink', $case->id) }}" class="ml-auto" data-confirm="Remove the link to case {{ $relatedFrom->case_number }}? Both cases stay as they are.">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-[11px] text-gray-500 hover:text-red-600 hover:underline">Remove link</button>
                    </form>
                @endif
            </div>
        @endif

        @if($relatedCases->isNotEmpty())
            <div class="bg-white border border-gray-200 rounded-sm overflow-hidden">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="text-left px-3 py-2 font-medium">Opened from this case</th>
                            <th class="text-left px-3 py-2 font-medium">Type</th>
                            <th class="text-left px-3 py-2 font-medium">Status</th>
                            <th class="text-left px-3 py-2 font-medium">Opened</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($relatedCases as $child)
                            <tr>
                                <td class="px-3 py-2">
                                    <a href="{{ route('case.show', $child->id) }}" class="text-blue-600 hover:underline font-medium">{{ $child->case_number }}</a>
                                    <span class="block text-[11px] text-gray-500 truncate max-w-md">{{ $child->title }}</span>
                                </td>
                                <td class="px-3 py-2"><span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold rounded-sm {{ $relationTone($child->relation_type) }}">{{ CaseRelation::short($child->relation_type) }}</span></td>
                                <td class="px-3 py-2 text-gray-700">{{ $child->caseStatus->name ?? '-' }}</td>
                                <td class="px-3 py-2 text-gray-500">{{ $child->created_at?->format('d/m/Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if(! $relatedFrom && $relatedCases->isEmpty())
            <p class="text-xs text-gray-600">No related cases. An appeal, bankruptcy or winding-up petition, or separate enforcement proceedings get their own case number: use <span class="font-medium">Open related case</span> to register one with the parties of this case already filled in.</p>
        @endif
    </div>

    @if($canLinkRelated && ! $relatedFrom && $linkChoices->isNotEmpty())
        <div class="modal-overlay" x-show="linkRelated" x-cloak @click.self="linkRelated = false">
            <form method="POST" action="{{ route('case.related.link', $case->id) }}" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">link</span>Link to an existing case</h3>
                    <button type="button" class="modal-close" @click="linkRelated = false" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-600 mb-3">Use this when the related case was already registered. Case {{ $case->case_number }} will show as opened from the case you choose.</p>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Opened from case *</label>
                        <select name="related_case_id" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            <option value="">Select a case...</option>
                            @foreach($linkChoices as $choiceId => $choiceNumber)
                                <option value="{{ $choiceId }}" @selected((string) old('related_case_id') === (string) $choiceId)>{{ $choiceNumber }}</option>
                            @endforeach
                        </select>
                        @error('related_case_id')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">This case is *</label>
                        <select name="relation_type" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            @foreach(CaseRelation::TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(old('relation_type', 'appeal') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('relation_type')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="linkRelated = false">Cancel</button>
                    <button type="submit" class="btn btn-primary">Link</button>
                </div>
            </form>
        </div>
    @endif
</div>
@endif
