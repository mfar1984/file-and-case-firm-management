{{-- Engagement / closing letter forms. Opened with $dispatch('open-letter', 'engagement' | 'closing'). Expects $case. --}}
@can('edit-cases')
<div x-data="{ letter: null }" @open-letter.window="letter = $event.detail" @keydown.escape.window="letter = null">
    <div class="modal-overlay" x-show="letter === 'engagement'" x-cloak @click.self="letter = null">
        <form method="POST" action="{{ route('case.letters.engagement', $case->id) }}" class="modal-panel" style="max-width: 40rem">
            @csrf
            <div class="modal-header">
                <h3 class="modal-title"><span class="material-icons">handshake</span>Letter of Engagement</h3>
                <button type="button" class="modal-close" @click="letter = null" aria-label="Close"><span class="material-icons">close</span></button>
            </div>
            <p class="text-[11px] text-gray-500 mb-3">The letter is addressed to the client party{{ $case->client_role ? ' (' . $case->client_role . ')' : '' }} and saved as a PDF under Documents.</p>
            <div class="mb-3">
                <label class="block text-xs font-medium text-gray-700 mb-1">Scope of work *</label>
                <textarea name="scope" rows="4" required maxlength="5000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('scope', optional($case->caseTemplate)->engagement_scope ?: 'To act for you in ' . ($case->title ?: 'the above matter') . ', including taking instructions, preparing and filing the necessary documents, and attending to the matter up to its conclusion at first instance.') }}</textarea>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
                <div class="md:col-span-1">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Fee basis</label>
                    <input type="text" name="fee_basis" maxlength="255" value="{{ old('fee_basis', optional($case->caseTemplate)->fee_basis) }}" placeholder="e.g. Fixed fee / Scale fee" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Professional fee (RM)</label>
                    <input type="number" name="professional_fee" step="0.01" min="0" value="{{ old('professional_fee', optional($case->caseTemplate)->professional_fee) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Deposit (RM)</label>
                    <input type="number" name="deposit" step="0.01" min="0" value="{{ old('deposit', optional($case->caseTemplate)->deposit) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div class="mb-3">
                <label class="block text-xs font-medium text-gray-700 mb-1">Additional terms</label>
                <textarea name="additional_terms" rows="2" maxlength="5000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('additional_terms') }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Signed by *</label>
                <input type="text" name="signatory" required maxlength="255" value="{{ old('signatory', auth()->user()->name) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" @click="letter = null">Cancel</button>
                <button type="submit" class="btn btn-primary">Generate PDF</button>
            </div>
        </form>
    </div>

    <div class="modal-overlay" x-show="letter === 'closing'" x-cloak @click.self="letter = null">
        <form method="POST" action="{{ route('case.letters.closing', $case->id) }}" class="modal-panel" style="max-width: 40rem">
            @csrf
            <div class="modal-header">
                <h3 class="modal-title"><span class="material-icons">mark_email_read</span>Closing Letter</h3>
                <button type="button" class="modal-close" @click="letter = null" aria-label="Close"><span class="material-icons">close</span></button>
            </div>
            <p class="text-[11px] text-gray-500 mb-3">The letter includes the account summary (invoiced, paid, client account balance), the original documents register and the file retention date.</p>
            <div class="mb-3">
                <label class="block text-xs font-medium text-gray-700 mb-1">Outcome of the matter *</label>
                <textarea name="outcome" rows="4" required maxlength="5000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="e.g. Judgment was entered in your favour on ... / The matter was settled by consent on ...">{{ old('outcome') }}</textarea>
            </div>
            <div class="mb-3">
                <label class="block text-xs font-medium text-gray-700 mb-1">Other matters</label>
                <textarea name="notes" rows="2" maxlength="5000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes') }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Signed by *</label>
                <input type="text" name="signatory" required maxlength="255" value="{{ old('signatory', auth()->user()->name) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            {{-- Close the file together with the letter --}}
            @php $closedStatuses = \App\Http\Controllers\CaseLetterController::closedStatuses($case); @endphp
            <div class="mt-3 p-3 border rounded-sm {{ $case->isClosed() ? 'bg-gray-50 border-gray-200' : 'bg-green-50 border-green-200' }}" x-data="{ close: {{ old('close_case', $case->isClosed() ? 0 : 1) ? 'true' : 'false' }} }">
                @if($case->isClosed())
                    <p class="text-xs text-gray-700 flex items-center"><span class="material-icons text-gray-500 text-base mr-1.5">lock</span>This case is already closed ({{ $case->closed_at->format('d M Y') }}); file kept until {{ optional($case->retention_until)->format('d M Y') ?? '-' }}.</p>
                @elseif($closedStatuses->isEmpty())
                    <p class="text-xs text-amber-800 flex items-start"><span class="material-icons text-amber-600 text-base mr-1.5">warning</span>No "Closed" case status exists for this firm, so the case cannot be closed from here. Add one in Settings &gt; Category &gt; Case Status.</p>
                @else
                    <label class="flex items-start gap-2 text-xs text-gray-800">
                        <input type="hidden" name="close_case" value="0">
                        <input type="checkbox" name="close_case" value="1" x-model="close" class="mt-0.5 rounded-sm border-gray-300 text-green-600">
                        <span><strong>Close the case now</strong><br>
                            <span class="text-gray-600">Changes the case status, sets the closed date and the file retention date (shown in the letter), and marks the workflow's closing-letter step done.</span></span>
                    </label>
                    <div class="mt-2 ml-6 flex items-center gap-2" x-show="close" x-cloak>
                        <label class="text-xs text-gray-700">New status</label>
                        <select name="closed_status_id" :disabled="!close" class="no-override px-2 py-1 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            @foreach($closedStatuses as $status)
                                <option value="{{ $status->id }}" @selected((int) old('closed_status_id') === $status->id)>{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @error('closed_status_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" @click="letter = null">Cancel</button>
                <button type="submit" class="btn btn-primary">Generate PDF</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- A document was just generated: start its download. --}}
@if(session('download_file_id'))
    @can('download-files')
        <script>
            window.addEventListener('load', () => { window.location.href = @js(route('file-management.download', session('download_file_id'))); });
        </script>
    @endcan
@endif
