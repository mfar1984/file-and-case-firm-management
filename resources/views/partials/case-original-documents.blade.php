{{-- Register of original documents received from / returned to the client. Expects $case. --}}
@php
    $originals = \App\Models\CaseOriginalDocument::forFirm($case->firm_id)->where('case_id', $case->id)
        ->with('returnedBy')->orderBy('received_at')->orderBy('id')->get();
    $heldCount = $originals->whereNull('returned_at')->count();
    $canEditOriginals = auth()->user()->can('edit-cases');
@endphp
<div id="originals" class="bg-blue-50 p-4 rounded-sm mb-6 scroll-mt-4"
     x-data="{ modal: null, doc: {}, selected: [], open(m, d = {}) { this.doc = d; this.modal = m; }, close() { this.modal = null; },
               submitAck(type) { if (!this.selected.length) { alert('Tick at least one document first.'); return; } this.$refs.ackType.value = type; this.$refs.ackForm.submit(); } }"
     @keydown.escape.window="close()">
    <div class="p-2 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-700 text-white -mx-4 -mt-4">
        <div class="flex justify-between items-center gap-2">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-xs">inventory_2</span>
                <h2 class="text-sm font-semibold">Original Documents</h2>
                @if($originals->isNotEmpty())
                    <span class="ml-2 text-[10px] bg-white/20 px-2 py-0.5" style="border-radius: 2px">{{ $heldCount }} held &middot; {{ $originals->count() - $heldCount }} returned</span>
                @endif
            </div>
            @if($canEditOriginals)
                <button type="button" @click="open('add')" class="bg-white text-blue-600 px-3 py-1 text-xs font-medium flex items-center hover:bg-gray-50" style="border-radius: 2px !important;">
                    <span class="material-icons text-xs mr-1">add</span>Record Received
                </button>
            @endif
        </div>
    </div>
    <div class="p-4">
        @if($originals->isEmpty())
            <div class="text-center py-4">
                <span class="material-icons text-gray-400 text-3xl mb-2">inventory_2</span>
                <p class="text-xs text-gray-500">No original documents recorded. Record title deeds, grants, IC copies, agreements and other originals the client hands over.</p>
            </div>
        @else
            <form x-ref="ackForm" method="POST" action="{{ route('case.originals.acknowledgement', $case->id) }}">
                @csrf
                <input type="hidden" name="type" x-ref="ackType" value="receipt">
                <div class="bg-white border border-gray-200 rounded-sm overflow-x-auto">
                    <table class="min-w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                @if($canEditOriginals)<th class="px-3 py-2 w-6"></th>@endif
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Document</th>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Received</th>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Location</th>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Status</th>
                                @if($canEditOriginals)<th class="px-3 py-2 text-right text-[10px] text-gray-600">Actions</th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($originals as $doc)
                                <tr>
                                    @if($canEditOriginals)
                                        <td class="px-3 py-2"><input type="checkbox" name="ids[]" value="{{ $doc->id }}" x-model="selected" class="rounded-sm border-gray-300"></td>
                                    @endif
                                    <td class="px-3 py-2 text-[11px]">
                                        <span class="font-medium text-gray-900">{{ $doc->description }}</span>
                                        @if($doc->notes)<div class="text-[10px] text-gray-500">{{ $doc->notes }}</div>@endif
                                    </td>
                                    <td class="px-3 py-2 text-[11px]">{{ $doc->received_at->format('d/m/Y') }}@if($doc->received_from)<div class="text-[10px] text-gray-500">from {{ $doc->received_from }}</div>@endif</td>
                                    <td class="px-3 py-2 text-[11px]">{{ $doc->location ?: '-' }}</td>
                                    <td class="px-3 py-2 text-[11px]">
                                        @if($doc->isReturned())
                                            <span class="inline-block px-2 py-0.5 bg-green-100 text-green-800 text-[10px]" style="border-radius: 2px">Returned {{ $doc->returned_at->format('d/m/Y') }}</span>
                                            <div class="text-[10px] text-gray-500">to {{ $doc->returned_to }}{{ $doc->returned_to_ic ? ' (' . $doc->returned_to_ic . ')' : '' }}</div>
                                        @else
                                            <span class="inline-block px-2 py-0.5 bg-amber-100 text-amber-800 text-[10px]" style="border-radius: 2px">Held by firm</span>
                                        @endif
                                    </td>
                                    @if($canEditOriginals)
                                        <td class="px-3 py-2 text-right whitespace-nowrap">
                                            @unless($doc->isReturned())
                                                <button type="button" title="Mark returned" class="p-1 bg-green-50 hover:bg-green-100 border border-green-100" style="border-radius: 2px !important;"
                                                        @click="open('return', @js(['description' => $doc->description, 'url' => route('case.originals.return', [$case->id, $doc->id]), 'min' => $doc->received_at->toDateString()]))">
                                                    <span class="material-icons text-green-600 text-xs">assignment_return</span>
                                                </button>
                                            @endunless
                                            <button type="button" title="Remove from register" class="p-1 bg-red-50 hover:bg-red-100 border border-red-100" style="border-radius: 2px !important;"
                                                    @click="if (confirm('Remove this document from the register?')) { $refs['del{{ $doc->id }}'].submit() }">
                                                <span class="material-icons text-red-600 text-xs">delete</span>
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
            @if($canEditOriginals)
                @foreach($originals as $doc)
                    <form x-ref="del{{ $doc->id }}" method="POST" action="{{ route('case.originals.destroy', [$case->id, $doc->id]) }}" class="hidden">@csrf @method('DELETE')</form>
                @endforeach
                <div class="flex flex-wrap items-center gap-2 mt-3">
                    <span class="text-[11px] text-gray-600">Akuan Terima for ticked documents:</span>
                    <button type="button" @click="submitAck('receipt')" class="btn btn-secondary">Receipt by firm</button>
                    <button type="button" @click="submitAck('return')" class="btn btn-secondary">Return to client</button>
                    <span class="text-[10px] text-gray-500">The PDF is saved under Documents.</span>
                </div>
            @endif
        @endif
    </div>

    @if($canEditOriginals)
        <div class="modal-overlay" x-show="modal === 'add'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('case.originals.store', $case->id) }}" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">inventory_2</span>Record original document</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Document *</label>
                    <input type="text" name="description" required maxlength="255" placeholder="e.g. Original title deed (Geran) No. 12345" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Date received *</label>
                        <input type="date" name="received_at" required value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Received from</label>
                        <input type="text" name="received_from" maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Storage location</label>
                    <input type="text" name="location" maxlength="255" placeholder="e.g. Safe 1, Drawer B" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Notes</label>
                    <textarea name="notes" rows="2" maxlength="2000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>

        <div class="modal-overlay" x-show="modal === 'return'" x-cloak @click.self="close()">
            <form method="POST" :action="doc.url" class="modal-panel">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">assignment_return</span>Mark as returned</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-800 font-medium mb-3" x-text="doc.description"></p>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Date returned *</label>
                    <input type="date" name="returned_at" required value="{{ now()->toDateString() }}" :min="doc.min" max="{{ now()->toDateString() }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Returned to *</label>
                        <input type="text" name="returned_to" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">NRIC of recipient</label>
                        <input type="text" name="returned_to_ic" maxlength="50" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Mark returned</button>
                </div>
            </form>
        </div>
    @endif
</div>
