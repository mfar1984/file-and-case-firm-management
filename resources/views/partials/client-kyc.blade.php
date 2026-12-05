{{-- KYC / AMLA due diligence for a client. Expects $client. --}}
@php
    $kyc = $client->kycBadge();
    $kycDocs = \App\Models\ClientDocument::forFirm($client->firm_id)->where('client_id', $client->id)->with('uploader:id,name')->latest()->get();
    $canEditKyc = auth()->user()->can('edit-clients');
    $verifier = $client->kyc_verified_by ? \App\Models\User::find($client->kyc_verified_by) : null;
    $riskClass = ['low' => 'bg-green-100 text-green-800', 'medium' => 'bg-amber-100 text-amber-800', 'high' => 'bg-red-100 text-red-800'];
@endphp
<div id="kyc" class="bg-gray-50 p-4 rounded-sm mb-6 scroll-mt-4"
     x-data="{ modal: {{ $errors->hasAny(['kyc_status', 'kyc_verified_at', 'risk_rating', 'kyc_review_date']) ? "'edit'" : ($errors->hasAny(['document_type', 'file', 'expiry_date']) ? "'upload'" : 'null') }}, status: @js(old('kyc_status', $client->kyc_status ?: 'pending')), close() { this.modal = null } }"
     @keydown.escape.window="close()">
    <div class="p-2 border-b border-gray-200 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white -mx-4 -mt-4">
        <div class="flex justify-between items-center gap-2">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-xs">verified_user</span>
                <h2 class="text-sm font-semibold">KYC / Anti-Money Laundering</h2>
            </div>
            @if($canEditKyc)
                <div class="flex items-center gap-2">
                    <button type="button" @click="modal = 'upload'" class="bg-white text-indigo-700 px-3 py-1 text-xs font-medium flex items-center hover:bg-gray-50" style="border-radius: 2px !important;"><span class="material-icons text-xs mr-1">upload_file</span>Upload ID</button>
                    <button type="button" @click="modal = 'edit'" class="bg-white text-indigo-700 px-3 py-1 text-xs font-medium flex items-center hover:bg-gray-50" style="border-radius: 2px !important;"><span class="material-icons text-xs mr-1">edit</span>Update KYC</button>
                </div>
            @endif
        </div>
    </div>
    <div class="p-4">
        @if(in_array($client->kycState(), ['pending', 'review_due', 'rejected'], true))
            <div class="mb-4 p-3 text-xs {{ $client->kycState() === 'rejected' ? 'bg-red-50 border border-red-200 text-red-800' : 'bg-amber-50 border border-amber-200 text-amber-800' }} flex items-start" style="border-radius: 2px">
                <span class="material-icons text-base mr-2">warning</span>
                <span>
                    @switch($client->kycState())
                        @case('review_due') KYC review was due on {{ $client->kyc_review_date->format('d M Y') }}. Re-verify the client's identity and update the risk assessment. @break
                        @case('rejected') KYC was rejected. Do not accept new matters or client money without partner approval. @break
                        @default Identity not yet verified. Verify the client's identity (and beneficial owners for companies) before accepting client money.
                    @endswitch
                </span>
            </div>
        @endif
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                <span class="inline-flex items-center px-2 py-1 text-[11px] font-medium {{ $kyc['class'] }}" style="border-radius: 2px"><span class="material-icons text-[13px] mr-1">{{ $kyc['icon'] }}</span>{{ $kyc['label'] }}</span>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Risk rating</label>
                @if($client->risk_rating)
                    <span class="inline-block px-2 py-1 text-[11px] font-medium {{ $riskClass[$client->risk_rating] ?? '' }}" style="border-radius: 2px">{{ ucfirst($client->risk_rating) }}</span>
                @else
                    <p class="text-[11px] text-gray-500">Not assessed</p>
                @endif
                @if($client->is_pep)<span class="ml-1 inline-block px-2 py-1 text-[11px] font-medium bg-red-600 text-white" style="border-radius: 2px">PEP</span>@endif
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Verified</label>
                <p class="text-[11px] text-gray-900">{{ $client->kyc_verified_at ? $client->kyc_verified_at->format('d M Y') : '-' }}@if($verifier) <span class="text-gray-500">by {{ $verifier->name }}</span>@endif</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Next review</label>
                <p class="text-[11px] {{ $client->kycState() === 'review_due' ? 'text-red-700 font-medium' : 'text-gray-900' }}">{{ $client->kyc_review_date ? $client->kyc_review_date->format('d M Y') : '-' }}</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Source of funds</label>
                <p class="text-[11px] text-gray-900">{{ $client->source_of_funds ?: '-' }}</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Source of wealth</label>
                <p class="text-[11px] text-gray-900">{{ $client->source_of_wealth ?: '-' }}</p>
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-medium text-gray-700 mb-1">Due diligence notes</label>
                <p class="text-[11px] text-gray-900 whitespace-pre-line">{{ $client->kyc_notes ?: '-' }}</p>
            </div>
        </div>

        <div class="mt-5">
            <h3 class="text-xs font-semibold text-gray-800 mb-2">Identification documents ({{ $kycDocs->count() }})</h3>
            @if($kycDocs->isEmpty())
                <p class="text-[11px] text-gray-500">No documents uploaded. Upload a copy of the NRIC/passport (individuals) or SSM documents and authorisation (companies).</p>
            @else
                <div class="bg-white border border-gray-200 rounded-sm overflow-x-auto">
                    <table class="min-w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Type</th>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">File</th>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Expiry</th>
                                <th class="px-3 py-2 text-left text-[10px] text-gray-600">Uploaded</th>
                                <th class="px-3 py-2 text-right text-[10px] text-gray-600"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($kycDocs as $doc)
                                <tr>
                                    <td class="px-3 py-2 text-[11px]">{{ $doc->typeLabel() }}</td>
                                    <td class="px-3 py-2 text-[11px]">{{ $doc->file_name }}</td>
                                    <td class="px-3 py-2 text-[11px]">
                                        @if($doc->expiry_date)
                                            <span class="{{ $doc->isExpired() ? 'text-red-700 font-medium' : '' }}">{{ $doc->expiry_date->format('d/m/Y') }}{{ $doc->isExpired() ? ' (expired)' : '' }}</span>
                                        @else - @endif
                                    </td>
                                    <td class="px-3 py-2 text-[11px]">{{ $doc->created_at->format('d/m/Y') }}<div class="text-[10px] text-gray-500">{{ $doc->uploader->name ?? '' }}</div></td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        <a href="{{ route('client.kyc.documents.download', [$client->id, $doc->id]) }}" class="inline-flex p-1 bg-green-50 hover:bg-green-100 border border-green-100" title="Download" style="border-radius: 2px !important;"><span class="material-icons text-green-600 text-xs">download</span></a>
                                        @if($canEditKyc)
                                            <form method="POST" action="{{ route('client.kyc.documents.destroy', [$client->id, $doc->id]) }}" class="inline" data-confirm="Delete this KYC document?">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="p-1 bg-red-50 hover:bg-red-100 border border-red-100" title="Delete" style="border-radius: 2px !important;"><span class="material-icons text-red-600 text-xs">delete</span></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    @if($canEditKyc)
        <div class="modal-overlay" x-show="modal === 'edit'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('client.kyc.update', $client->id) }}" class="modal-panel" style="max-width: 36rem">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">verified_user</span>Update KYC</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Status *</label>
                        <select name="kyc_status" x-model="status" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="pending">Pending</option>
                            <option value="verified">Verified</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Risk rating <span x-show="status === 'verified'">*</span></label>
                        <select name="risk_rating" :required="status === 'verified'" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">-</option>
                            @foreach(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $k => $v)
                                <option value="{{ $k }}" @selected(old('risk_rating', $client->risk_rating) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="status === 'verified'">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Date verified *</label>
                        <input type="date" name="kyc_verified_at" :required="status === 'verified'" value="{{ old('kyc_verified_at', optional($client->kyc_verified_at)->toDateString() ?? now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div x-show="status === 'verified'">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Next review</label>
                        <input type="date" name="kyc_review_date" value="{{ old('kyc_review_date', optional($client->kyc_review_date)->toDateString()) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <p class="text-[10px] text-gray-500 mt-1">Empty: high risk 1 year, medium 2 years, low 3 years.</p>
                    </div>
                </div>
                <label class="flex items-center gap-2 text-xs text-gray-700 mb-3">
                    <input type="hidden" name="is_pep" value="0">
                    <input type="checkbox" name="is_pep" value="1" class="rounded-sm border-gray-300" @checked(old('is_pep', $client->is_pep))>
                    Politically exposed person (PEP) or family member / close associate &mdash; rated high risk
                </label>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Source of funds</label>
                        <input type="text" name="source_of_funds" maxlength="255" value="{{ old('source_of_funds', $client->source_of_funds) }}" placeholder="e.g. Salary, sale of property, bank loan" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Source of wealth</label>
                        <input type="text" name="source_of_wealth" maxlength="255" value="{{ old('source_of_wealth', $client->source_of_wealth) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Due diligence notes</label>
                    <textarea name="kyc_notes" rows="3" maxlength="5000" placeholder="Documents sighted, beneficial owners, screening results..." class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('kyc_notes', $client->kyc_notes) }}</textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>

        <div class="modal-overlay" x-show="modal === 'upload'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('client.kyc.documents.store', $client->id) }}" enctype="multipart/form-data" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">upload_file</span>Upload KYC document</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Document type *</label>
                    <select name="document_type" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @foreach(\App\Models\ClientDocument::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">File *</label>
                    <input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs">
                    <p class="text-[10px] text-gray-500 mt-1">PDF or image, up to 10 MB. Stored privately.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Expiry date (passport etc.)</label>
                    <input type="date" name="expiry_date" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Upload</button>
                </div>
            </form>
        </div>
    @endif
</div>
