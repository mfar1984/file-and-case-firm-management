@extends('layouts.app')

@section('breadcrumb')
    {{ isset($case) ? 'Case > Edit Case' : 'Case > Add New Case' }}
@endsection

@section('content')
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex justify-between items-start">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-purple-600">{{ isset($case) ? 'edit' : 'add_circle' }}</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">{{ isset($case) ? 'Edit Case' : 'Add New Case' }}</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">{{ isset($case) ? 'Update the case details.' : 'Create a new court case with all necessary details.' }}</p>
                </div>
            </div>
        </div>
        
        <div class="p-4 md:p-6">
            @php
                // Parties shown when the form opens: the posted rows after a failed
                // validation, the saved parties when editing, otherwise none.
                $partyRow = fn ($p) => [
                    'name' => $p['name'] ?? '',
                    'ic' => $p['ic'] ?? '',
                    'phone' => $p['phone'] ?? '',
                    'email' => $p['email'] ?? '',
                    'gender' => $p['gender'] ?? '',
                    'nationality' => $p['nationality'] ?? '',
                    'role' => $p['role'] ?? '',
                    'client_id' => ! empty($p['client_id']) ? (int) $p['client_id'] : null,
                ];
                $savedRow = fn ($p) => [
                    'name' => $p->name,
                    'ic' => $p->ic_passport,
                    'phone' => $p->phone,
                    'email' => $p->email,
                    'gender' => $p->gender,
                    'nationality' => $p->nationality,
                    'role' => $p->role,
                    'client_id' => $p->client_id,
                ];
                if (session()->hasOldInput()) {
                    $initPlaintiffs = collect(old('plaintiffs', []))->map($partyRow)->values();
                    $initDefendants = collect(old('defendants', []))->map($partyRow)->values();
                } elseif (! isset($case) && ! empty($relatedPrefill)) {
                    // Opened from another case: its parties, our clients still linked.
                    $initPlaintiffs = collect($relatedPrefill['plaintiffs']);
                    $initDefendants = collect($relatedPrefill['defendants']);
                } elseif (isset($case)) {
                    // Older cases may store 'applicant' / 'respondent': load them too, so saving keeps them.
                    $initPlaintiffs = $case->parties->whereIn('party_type', ['plaintiff', 'applicant'])->map($savedRow)->values();
                    $initDefendants = $case->parties->whereIn('party_type', ['defendant', 'respondent'])->map($savedRow)->values();
                } else {
                    $initPlaintiffs = collect();
                    $initDefendants = collect();
                }
                $caseTemplate = $caseTemplate ?? null;
                // A related case (appeal, bankruptcy, ...) decides the side and roles; a chosen
                // case template decides section, case type and jurisdiction.
                $rel = isset($case) ? null : ($relatedPrefill ?? null);
                // With a related case the side never falls back to the template: our clients were
                // placed using the related case's side (or none, for older cases).
                $initClientSide = old('client_side', $case->client_side ?? ($rel ? ($rel['client_side'] ?? '') : ($caseTemplate->client_side ?? '')));
                $initClientRole = old('client_role', $case->client_role ?? ($rel ? ($rel['client_role'] ?? '') : ($caseTemplate->client_role ?? '')));
                // A template only overrides the values it defines.
                $tplSectionId = ($caseTemplate?->section_code ? optional($sectionTypes->firstWhere('code', $caseTemplate->section_code))->id : null) ?? ($rel['section'] ?? null);
                $tplCaseTypeId = ($caseTemplate?->case_type_code ? optional($caseTypes->firstWhere('code', $caseTemplate->case_type_code))->id : null) ?? ($rel['case_type_id'] ?? null);
                $relatedQuery = $rel ? http_build_query(['related_to' => $relatedCase->id, 'relation' => $relationType]) : '';
                $prefillDoc = old('initiating_document', isset($case) ? $case->initiating_document : ($caseTemplate->initiating_document ?? null));
            @endphp
            <form method="POST" action="{{ isset($case) ? route('case.update', $case->id) : route('case.store') }}" enctype="multipart/form-data" class="space-y-0" x-data="{
                // applicant side = plaintiffs[], respondent side = defendants[]
                plaintiffs: @js($initPlaintiffs),
                defendants: @js($initDefendants),
                partners: @js(isset($case) ? $case->partners->map(function($cp){
                    return [
                        'partner_id' => $cp->partner_id,
                        'name' => optional($cp->partner)->incharge_name,
                        'firm_name' => optional($cp->partner)->firm_name,
                        'email' => optional($cp->partner)->incharge_email,
                        'contact' => optional($cp->partner)->incharge_contact,
                        'specialization' => optional($cp->partner)->specialization,
                        'role' => $cp->role,
                    ];
                })->values() : []),
                documents: @js(isset($case) ? $case->files->map(function($f){
                    return [
                        'existing' => true,
                        'id' => $f->id,
                        'file_name' => $f->file_name,
                        'file_size' => $f->file_size,
                        'type' => $f->category_id,
                        'filed_by' => $f->taken_by,
                        'filing_date' => optional($f->created_at)->format('Y-m-d'),
                        'status' => $f->status,
                    ];
                })->values() : []),
                // Section-dependent party sides and roles (config/legal.php)
                roleConfig: @js(config('legal.party_roles')),
                sectionCode: @js(isset($case) ? $case->sectionCode() : (optional($sectionTypes->firstWhere('id', old('section')))->code ?? ($caseTemplate->section_code ?? ($rel['section_code'] ?? null)))),
                clientRole: @js($initClientRole),
                clientSide: @js($initClientSide),
                get sides() {
                    return this.roleConfig[(this.sectionCode || '').toUpperCase()] || this.roleConfig['default'];
                },
                get allRoles() {
                    return [...new Set([...this.sides.applicant.roles, ...this.sides.respondent.roles])];
                },
                // Our side / opposing side
                get ourSide() { return this.clientSide === 'respondent' ? 'respondent' : 'applicant'; },
                get oppSide() { return this.ourSide === 'applicant' ? 'respondent' : 'applicant'; },
                get ourKey() { return this.ourSide === 'applicant' ? 'plaintiffs' : 'defendants'; },
                get oppKey() { return this.ourSide === 'applicant' ? 'defendants' : 'plaintiffs'; },
                get ourParties() { return this[this.ourKey]; },
                get oppParties() { return this[this.oppKey]; },
                get ourRoles() { return this.clientSide ? this.sides[this.clientSide].roles : this.allRoles; },
                setClientSide(side) {
                    if (side === this.clientSide) return;
                    const previous = this.clientSide;
                    const linked = list => list.some(p => p.client_id);
                    // First choice on an older case: if our clients were stored on the other
                    // side, move both lists so they stay on our side.
                    const swap = previous
                        || (side === 'applicant' && linked(this.defendants) && !linked(this.plaintiffs))
                        || (side === 'respondent' && linked(this.plaintiffs) && !linked(this.defendants));
                    this.clientSide = side;
                    if (swap) {
                        // Our clients stay ours: move both lists to the other side.
                        [this.plaintiffs, this.defendants] = [this.defendants, this.plaintiffs];
                        this.plaintiffs.forEach(p => { if (!this.sides.applicant.roles.includes(p.role)) p.role = this.defaultRole('applicant'); });
                        this.defendants.forEach(p => { if (!this.sides.respondent.roles.includes(p.role)) p.role = this.defaultRole('respondent'); });
                    }
                    if (this.clientRole && !this.sides[side].roles.includes(this.clientRole)) this.clientRole = '';
                    this.unlinkOpposing();
                },
                // Only our side links to client records; opposing parties are typed in.
                unlinkOpposing() {
                    if (!this.clientSide) return;
                    this[this.oppKey].forEach(p => { p.client_id = null; });
                },
                // Client picker (our side)
                clientList: @js($clients->map->toCaseOption()->values()),
                clientSearch: '',
                showClientPicker: false,
                clientsLoading: false,
                get filteredClients() {
                    const q = this.clientSearch.trim().toLowerCase();
                    const taken = new Set(this.ourParties.filter(p => p.client_id).map(p => String(p.client_id)));
                    return this.clientList.filter(c => !taken.has(String(c.id)) && (!q
                        || c.name.toLowerCase().includes(q)
                        || (c.ic || '').toLowerCase().replace(/[\s-]/g, '').includes(q.replace(/[\s-]/g, ''))
                        || (c.phone || '').includes(q))).slice(0, 50);
                },
                async reloadClients() {
                    this.clientsLoading = true;
                    try {
                        const res = await fetch(@js(route('case.client-options')), { headers: { 'Accept': 'application/json' } });
                        if (res.ok) this.clientList = await res.json();
                    } finally {
                        this.clientsLoading = false;
                    }
                },
                addOurClient(client) {
                    this[this.ourKey].push({
                        name: client.name, ic: client.ic, phone: client.phone, email: client.email,
                        gender: client.gender, nationality: client.nationality,
                        role: this.clientRole || this.defaultRole(this.ourSide),
                        client_id: client.id,
                    });
                    this.clientSearch = '';
                    this.showClientPicker = false;
                },
                addOpposingParty() {
                    this[this.oppKey].push({ name: '', ic: '', phone: '', email: '', gender: '', nationality: '', role: this.defaultRole(this.oppSide), client_id: null });
                },
                removeParty(key, index) {
                    this[key].splice(index, 1);
                },
                // Warrant to Act
                generateWta: @js((string) old('generate_wta', isset($caseTemplate) && $caseTemplate && ! $caseTemplate->generate_wta ? '0' : '1')),
                wtaPartyType: @js(old('wta_party_type', 'our_client')),
                wtaSpecificParty: @js(old('wta_specific_party', '')),
                get wtaPartyLabel() {
                    if (this.generateWta !== '1') return 'None';
                    const first = list => (list.find(p => p.client_id) || list[0] || {}).name;
                    switch (this.wtaPartyType) {
                        case 'our_client': return first(this.ourParties) || 'First of our clients (add a client above)';
                        case 'applicant': return (this.plaintiffs[0] || {}).name || 'First ' + this.sides.applicant.label;
                        case 'respondent': return (this.defendants[0] || {}).name || 'First ' + this.sides.respondent.label;
                        default: {
                            const [side, i] = (this.wtaSpecificParty || '').split('_');
                            const p = (side === 'applicant' ? this.plaintiffs : this.defendants)[Number(i)];
                            return p ? p.name : 'Select specific party';
                        }
                    }
                },
                // Conflict check
                conflicts: null,
                kycWarnings: [],
                conflictLoading: false,
                conflictTimer: null,
                init() {
                    this.unlinkOpposing();
                    this.$watch('plaintiffs', () => this.queueConflictCheck(), { deep: true });
                    this.$watch('defendants', () => this.queueConflictCheck(), { deep: true });
                    this.$watch('clientSide', () => this.queueConflictCheck());
                    if (this.plaintiffs.length || this.defendants.length) this.queueConflictCheck();
                },
                queueConflictCheck() {
                    clearTimeout(this.conflictTimer);
                    this.conflictTimer = setTimeout(() => this.runConflictCheck(), 400);
                },
                async runConflictCheck() {
                    const parties = [
                        ...this.plaintiffs.map(p => ({ name: p.name, ic: p.ic, side: 'applicant', client_id: p.client_id, ours: this.clientSide ? this.ourSide === 'applicant' : null })),
                        ...this.defendants.map(p => ({ name: p.name, ic: p.ic, side: 'respondent', client_id: p.client_id, ours: this.clientSide ? this.ourSide === 'respondent' : null })),
                    ].filter(p => p.name || p.ic);
                    if (!parties.length) { this.conflicts = null; return; }
                    this.conflictLoading = true;
                    try {
                        const res = await fetch(@js(route('case.conflict-check')), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ parties, exclude_case_id: @js($case->id ?? null) }),
                        });
                        const body = res.ok ? await res.json() : null;
                        this.conflicts = body ? body.matches : null;
                        this.kycWarnings = body ? (body.kyc || []) : [];
                    } catch (e) {
                        this.conflicts = null;
                    } finally {
                        this.conflictLoading = false;
                    }
                },
                defaultRole(side) {
                    return this.sides[side].roles[0] || '';
                },
                showPartnerDropdown: false,
                selectedPartner: '',
                partnerList: @js($partners->map(function($partner) {
                    return [
                        'id' => $partner->id,
                        'name' => $partner->incharge_name,
                        'firm_name' => $partner->firm_name,
                        'email' => $partner->incharge_email,
                        'contact' => $partner->incharge_contact,
                        'specialization' => $partner->specialization
                    ];
                })->values()),

                // File upload handling
                handleFileUpload(event, index) {
                    const file = event.target.files[0];
                    if (file) {
                        this.documents[index].file = file;
                        this.documents[index].file_name = file.name;
                        this.documents[index].file_size = this.formatFileSize(file.size);
                    }
                },

                formatFileSize(bytes) {
                    if (bytes === 0) return '0 Bytes';
                    const k = 1024;
                    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
                    const i = Math.floor(Math.log(bytes) / Math.log(k));
                    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
                },

                addPartner() {
                    this.partners.push({ partner_id: '', role: '' });
                },
                removePartner(index) {
                    this.partners.splice(index, 1);
                },
                addDocument() {
                    this.documents.push({
                        existing: false,
                        id: null,
                        file: null,
                        file_name: '',
                        file_size: '',
                        type: '',
                        filed_by: '',
                        filing_date: '',
                        status: 'pending'
                    });
                },
                removeDocument(index) {
                    this.documents.splice(index, 1);
                },
                addSelectedPartner() {
                    if (this.selectedPartner) {
                        const partner = this.partnerList.find(p => p.id == this.selectedPartner);
                        if (partner) {
                            this.partners.push({ partner_id: partner.id, name: partner.name, firm_name: partner.firm_name, email: partner.email, contact: partner.contact, specialization: partner.specialization, role: '' });
                        }
                        this.selectedPartner = '';
                        this.showPartnerDropdown = false;
                    }
                }
            }" @submit.prevent="window.submitCaseForm($el)">
                @csrf
                @if(isset($case))
                    @method('PUT')
                @endif

                @if($rel)
                <!-- Opened from another case -->
                <div class="bg-amber-50 border border-amber-200 p-4 rounded-sm mb-6 text-xs text-gray-700">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="material-icons text-amber-600">call_split</span>
                        <span class="font-semibold">Related to case</span>
                        <a href="{{ route('case.show', $relatedCase->id) }}" target="_blank" class="text-blue-600 hover:underline font-medium">{{ $relatedCase->case_number }}</a>
                        <span class="text-gray-500 truncate max-w-xs">{{ $relatedCase->title }}</span>
                        <label for="relation-type-picker" class="ml-2 text-gray-600">Type</label>
                        <select id="relation-type-picker" class="no-override px-2 py-1 border border-amber-300 rounded-sm text-xs bg-white"
                                @change="(plaintiffs.length || defendants.length) && !confirm(@js('Change the type? The parties will be filled in again from case '.$relatedCase->case_number.'.'))
                                    ? $event.target.value = @js($relationType)
                                    : window.location = @js(route('case.create')) + '?' + [@js($caseTemplate ? 'template='.$caseTemplate->id : ''), 'related_to={{ $relatedCase->id }}&relation=' + $event.target.value].filter(Boolean).join('&')">
                            @foreach(\App\Support\CaseRelation::TYPES as $key => $label)
                                <option value="{{ $key }}" @selected($relationType === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <a href="{{ route('case.create', $caseTemplate ? ['template' => $caseTemplate->id] : []) }}" class="ml-auto text-gray-500 hover:text-red-600 hover:underline">Remove link</a>
                    </div>
                    <p class="mt-2 text-gray-600">Parties, section and court are filled in from {{ $relatedCase->case_number }}: our clients stay linked, the other side is copied as typed-in parties. Check them before saving.
                        @unless($caseTemplate) No workflow starts automatically for a related case: choose a case template above, or start one from the case page.@endunless
                    </p>
                    <input type="hidden" name="related_case_id" value="{{ $relatedCase->id }}">
                    <input type="hidden" name="relation_type" value="{{ $relationType }}">
                    <input type="hidden" name="case_description" value="{{ old('case_description', $rel['description']) }}">
                </div>
                @endif

                @if(!isset($case) && isset($caseTemplates) && $caseTemplates->count())
                <!-- Start from template -->
                <div class="bg-indigo-50 border border-indigo-200 p-4 rounded-sm mb-6">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="material-icons text-indigo-600">content_paste_go</span>
                        <label for="case-template-picker" class="text-xs font-semibold text-gray-700">Start from template</label>
                        <select id="case-template-picker" class="no-override px-3 py-2 border border-indigo-300 rounded-sm text-xs bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 min-w-[18rem]"
                                @change="(plaintiffs.length || defendants.length) && !confirm('Load this template? The parties you added will be cleared.')
                                    ? $event.target.value = @js((string) ($caseTemplate->id ?? ''))
                                    : window.location = @js(route('case.create')) + '?' + [($event.target.value ? 'template=' + $event.target.value : ''), @js($relatedQuery)].filter(Boolean).join('&')">
                            <option value="">- No template (blank form) -</option>
                            @foreach($caseTemplates as $t)
                                <option value="{{ $t->id }}" @selected($caseTemplate && $caseTemplate->id === $t->id)>{{ $t->name }}</option>
                            @endforeach
                        </select>
                        @if(\App\Helpers\PermissionHelper::hasPermission('manage-firm-settings'))
                            <a href="{{ route('case-template.index') }}" class="text-xs text-indigo-700 hover:underline">Manage templates</a>
                        @endif
                    </div>
                    @if($caseTemplate)
                        <input type="hidden" name="case_template_id" value="{{ $caseTemplate->id }}">
                        <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-gray-700">
                            <div>
                                @if($caseTemplate->description)<p class="mb-1">{{ $caseTemplate->description }}</p>@endif
                                <p><span class="text-gray-500">Workflow:</span> {{ $caseTemplate->workflowTemplate->name ?? 'Matched by section and side' }} <span class="text-gray-500">(starts when the case is saved)</span></p>
                                @if($caseTemplate->instructions)
                                    <p class="mt-2 p-2 bg-white border border-indigo-100 rounded-sm"><span class="material-icons text-xs text-indigo-600 align-middle mr-1">lightbulb</span>{{ $caseTemplate->instructions }}</p>
                                @endif
                            </div>
                            @if(!empty($caseTemplate->document_checklist))
                            <div>
                                <p class="font-semibold text-gray-700 mb-1">Documents to collect</p>
                                <ul class="list-disc ml-5 space-y-0.5">
                                    @foreach($caseTemplate->document_checklist as $item)<li>{{ $item }}</li>@endforeach
                                </ul>
                            </div>
                            @endif
                        </div>
                    @endif
                </div>
                @endif


                <!-- Case Information Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-blue-600 text-base mr-2">gavel</span>
                        Case Information
                    </h3>
                    <p class="text-xs text-gray-600 mb-4 ml-6">Enter the basic case details and court information</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">
                                Case Reference
                                @if(!isset($case))
                                    <span class="text-green-600 text-xs">(Auto-Generated)</span>
                                @else
                                    *
                                @endif
                            </label>
                            @if(isset($case))
                                <!-- Edit mode: show existing case number (editable) -->
                                <input type="text" name="case_ref" value="{{ old('case_ref', $case->case_number ?? '') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="e.g., 2025-11-A7JG8K" required>
                            @else
                                <!-- Create mode: auto-generated, readonly with green background -->
                                {{-- Display only: no name attribute, so the server generates the number. --}}
                                <input type="text" value="Auto-generated when saved" readonly class="w-full px-3 py-2 border border-green-300 bg-green-50 rounded-sm text-xs text-green-700 font-medium cursor-not-allowed">
                                <p class="text-xs text-green-600 mt-1">Format: YEAR-SECTION-RUNNING NO.-CLIENT (e.g., 2025-CA-1-MFBAR)</p>
                            @endif
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Person In Charge *</label>
                            <input type="text" name="person_in_charge" value="{{ old('person_in_charge', $case->person_in_charge ?? ($rel['person_in_charge'] ?? '')) }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="e.g., Ahmad bin Ali" required>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Court Reference</label>
                            <input type="text" name="court_ref" value="{{ old('court_ref', $case->court_ref ?? '') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="e.g., CR-2025-001">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Case Type *</label>
                            <select name="case_type_id" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                                <option value="">Select case type...</option>
                                @foreach($caseTypes as $caseType)
                                    <option value="{{ $caseType->id }}" {{ old('case_type_id', $case->case_type_id ?? $tplCaseTypeId) == $caseType->id ? 'selected' : '' }}>{{ $caseType->description }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Judge Name</label>
                            <input type="text" name="judge_name" value="{{ old('judge_name', $case->judge_name ?? '') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="e.g., Y.A. Dato' Ahmad">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Court Location</label>
                            <select name="court_name" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Select court location...</option>
                                @if(isset($case) && !empty($case->court_location))
                                    <option value="{{ $case->court_location }}" selected>{{ $case->court_location }}</option>
                                @endif
                                
                                <!-- All -->
                                <optgroup label="All">
                                    <option value="Pejabat Tanah" {{ old('court_name', $case->court_location ?? '') == 'Pejabat Tanah' ? 'selected' : '' }}>Pejabat Tanah</option>
                                </optgroup>
                                
                                <!-- Kuala Lumpur & Putrajaya -->
                                <optgroup label="Kuala Lumpur & Putrajaya">
                                    <option value="Dewan Bandaraya Kuala Lumpur" {{ old('court_name', $case->court_location ?? '') == 'Dewan Bandaraya Kuala Lumpur' ? 'selected' : '' }}>Dewan Bandaraya Kuala Lumpur</option>
                                    <option value="Kompleks Mahkamah Kuala Lumpur">Kompleks Mahkamah Kuala Lumpur</option>
                                    <option value="Kompleks Mahkamah Putrajaya">Kompleks Mahkamah Putrajaya</option>
                                </optgroup>

                                <!-- Selangor -->
                                <optgroup label="Selangor">
                                    <option value="Kompleks Sultan Salahuddin Abdul Aziz Shah">Kompleks Sultan Salahuddin Abdul Aziz Shah</option>
                                    <option value="Kompleks Mahkamah Ampang">Kompleks Mahkamah Ampang</option>
                                    <option value="Kompleks Mahkamah Petaling Jaya">Kompleks Mahkamah Petaling Jaya</option>
                                    <option value="Kompleks Mahkamah Selayang">Kompleks Mahkamah Selayang</option>
                                    <option value="Kompleks Mahkamah Kuala Kubu Bharu">Kompleks Mahkamah Kuala Kubu Bharu</option>
                                    <option value="Kompleks Mahkamah Sungai Besar">Kompleks Mahkamah Sungai Besar</option>
                                    <option value="Kompleks Mahkamah Telok Datok">Kompleks Mahkamah Telok Datok</option>
                                    <option value="Kompleks Mahkamah Kajang">Kompleks Mahkamah Kajang</option>
                                    <option value="Kompleks Mahkamah Bandar Baru Bangi">Kompleks Mahkamah Bandar Baru Bangi</option>
                                    <option value="Kompleks Mahkamah Kuala Selangor">Kompleks Mahkamah Kuala Selangor</option>
                                    <option value="Kompleks Mahkamah Sepang">Kompleks Mahkamah Sepang</option>
                                    <option value="Kompleks Mahkamah Klang">Kompleks Mahkamah Klang</option>
                                </optgroup>

                                <!-- Perak -->
                                <optgroup label="Perak">
                                    <option value="Kompleks Mahkamah Ipoh">Kompleks Mahkamah Ipoh</option>
                                    <option value="Kompleks Mahkamah Taiping">Kompleks Mahkamah Taiping</option>
                                    <option value="Kompleks Mahkamah Teluk Intan">Kompleks Mahkamah Teluk Intan</option>
                                    <option value="Kompleks Mahkamah Batu Gajah">Kompleks Mahkamah Batu Gajah</option>
                                    <option value="Kompleks Mahkamah Sg. Siput">Kompleks Mahkamah Sg. Siput</option>
                                    <option value="Kompleks Mahkamah Kuala Kangsar">Kompleks Mahkamah Kuala Kangsar</option>
                                    <option value="Kompleks Mahkamah Seri Manjung">Kompleks Mahkamah Seri Manjung</option>
                                    <option value="Kompleks Mahkamah Slim River">Kompleks Mahkamah Slim River</option>
                                    <option value="Kompleks Mahkamah Parit Buntar">Kompleks Mahkamah Parit Buntar</option>
                                    <option value="Kompleks Mahkamah Pantai Remis">Kompleks Mahkamah Pantai Remis</option>
                                    <option value="Kompleks Mahkamah Tanjung Malim">Kompleks Mahkamah Tanjung Malim</option>
                                    <option value="Kompleks Mahkamah Selama">Kompleks Mahkamah Selama</option>
                                    <option value="Kompleks Mahkamah Pengkalan Hulu">Kompleks Mahkamah Pengkalan Hulu</option>
                                    <option value="Kompleks Mahkamah Lenggong">Kompleks Mahkamah Lenggong</option>
                                </optgroup>

                                <!-- Pulau Pinang -->
                                <optgroup label="Pulau Pinang">
                                    <option value="Kompleks Mahkamah Pulau Pinang">Kompleks Mahkamah Pulau Pinang</option>
                                    <option value="Kompleks Mahkamah Butterworth">Kompleks Mahkamah Butterworth</option>
                                    <option value="Kompleks Mahkamah Bukit Mertajam">Kompleks Mahkamah Bukit Mertajam</option>
                                    <option value="Kompleks Mahkamah Balik Pulau">Kompleks Mahkamah Balik Pulau</option>
                                    <option value="Kompleks Mahkamah Jawi">Kompleks Mahkamah Jawi</option>
                                </optgroup>

                                <!-- Kedah -->
                                <optgroup label="Kedah">
                                    <option value="Kompleks Mahkamah Kangar">Kompleks Mahkamah Kangar</option>
                                    <option value="Kompleks Mahkamah Alor Setar">Kompleks Mahkamah Alor Setar</option>
                                    <option value="Kompleks Mahkamah Sungai Petani">Kompleks Mahkamah Sungai Petani</option>
                                    <option value="Kompleks Mahkamah Jitra">Kompleks Mahkamah Jitra</option>
                                    <option value="Kompleks Mahkamah Langkawi">Kompleks Mahkamah Langkawi</option>
                                    <option value="Kompleks Mahkamah Gurun">Kompleks Mahkamah Gurun</option>
                                    <option value="Kompleks Mahkamah Kulim">Kompleks Mahkamah Kulim</option>
                                    <option value="Kompleks Mahkamah Baling">Kompleks Mahkamah Baling</option>
                                    <option value="Kompleks Mahkamah Yan">Kompleks Mahkamah Yan</option>
                                    <option value="Kompleks Mahkamah Kuala Nerang">Kompleks Mahkamah Kuala Nerang</option>
                                    <option value="Kompleks Mahkamah Sik">Kompleks Mahkamah Sik</option>
                                    <option value="Kompleks Mahkamah Bandar Baharu">Kompleks Mahkamah Bandar Baharu</option>
                                </optgroup>

                                <!-- Negeri Sembilan -->
                                <optgroup label="Negeri Sembilan">
                                    <option value="Kompleks Mahkamah Alor Gajah">Kompleks Mahkamah Alor Gajah</option>
                                    <option value="Kompleks Mahkamah Seremban">Kompleks Mahkamah Seremban</option>
                                    <option value="Kompleks Mahkamah Kuala Pilah">Kompleks Mahkamah Kuala Pilah</option>
                                    <option value="Kompleks Mahkamah Tampin">Kompleks Mahkamah Tampin</option>
                                    <option value="Kompleks Mahkamah Port Dickson">Kompleks Mahkamah Port Dickson</option>
                                    <option value="Kompleks Mahkamah Bahau">Kompleks Mahkamah Bahau</option>
                                    <option value="Kompleks Mahkamah Rembau">Kompleks Mahkamah Rembau</option>
                                    <option value="Kompleks Mahkamah Gemas">Kompleks Mahkamah Gemas</option>
                                    <option value="Kompleks Mahkamah Jelebu">Kompleks Mahkamah Jelebu</option>
                                </optgroup>

                                <!-- Melaka -->
                                <optgroup label="Melaka">
                                    <option value="Kompleks Mahkamah Melaka">Kompleks Mahkamah Melaka</option>
                                    <option value="Kompleks Mahkamah Jasin">Kompleks Mahkamah Jasin</option>
                                </optgroup>

                                <!-- Johor -->
                                <optgroup label="Johor">
                                    <option value="Kompleks Mahkamah Batu Pahat">Kompleks Mahkamah Batu Pahat</option>
                                    <option value="Kompleks Mahkamah Muar">Kompleks Mahkamah Muar</option>
                                    <option value="Kompleks Mahkamah Segamat">Kompleks Mahkamah Segamat</option>
                                    <option value="Kompleks Mahkamah Tangkak">Kompleks Mahkamah Tangkak</option>
                                    <option value="Kompleks Mahkamah Kulai">Kompleks Mahkamah Kulai</option>
                                    <option value="Kompleks Mahkamah Kluang">Kompleks Mahkamah Kluang</option>
                                    <option value="Kompleks Mahkamah Kota Tinggi">Kompleks Mahkamah Kota Tinggi</option>
                                    <option value="Kompleks Mahkamah Pontian">Kompleks Mahkamah Pontian</option>
                                    <option value="Kompleks Mahkamah Mersing">Kompleks Mahkamah Mersing</option>
                                    <option value="Kompleks Mahkamah Yong Peng">Kompleks Mahkamah Yong Peng</option>
                                    <option value="Mahkamah Johor Bahru">Mahkamah Johor Bahru</option>
                                    <option value="Mahkamah Majistret (Majlis Bandaraya) Johor Bahru">Mahkamah Majistret (Majlis Bandaraya) Johor Bahru</option>
                                    <option value="Mahkamah Sesyen Khas PATI Ajil">Mahkamah Sesyen Khas PATI Ajil</option>
                                    <option value="Mahkamah Sesyen Khas PATI Lenggeng">Mahkamah Sesyen Khas PATI Lenggeng</option>
                                    <option value="Mahkamah Sesyen Khas PATI Machap Umboo">Mahkamah Sesyen Khas PATI Machap Umboo</option>
                                    <option value="Mahkamah Sesyen Khas PATI Pekan Nanas">Mahkamah Sesyen Khas PATI Pekan Nanas</option>
                                    <option value="Mahkamah Sesyen Khas PATI Semenyih">Mahkamah Sesyen Khas PATI Semenyih</option>
                                </optgroup>

                                <!-- Pahang -->
                                <optgroup label="Pahang">
                                    <option value="Kompleks Mahkamah Kuantan">Kompleks Mahkamah Kuantan</option>
                                    <option value="Kompleks Mahkamah Temerloh">Kompleks Mahkamah Temerloh</option>
                                    <option value="Kompleks Mahkamah Raub">Kompleks Mahkamah Raub</option>
                                    <option value="Kompleks Mahkamah Pekan">Kompleks Mahkamah Pekan</option>
                                    <option value="Kompleks Mahkamah Maran">Kompleks Mahkamah Maran</option>
                                    <option value="Kompleks Mahkamah Bentong">Kompleks Mahkamah Bentong</option>
                                    <option value="Kompleks Mahkamah Cameron Highlands">Kompleks Mahkamah Cameron Highlands</option>
                                    <option value="Kompleks Mahkamah Rompin">Kompleks Mahkamah Rompin</option>
                                    <option value="Kompleks Mahkamah Kuala Lipis">Kompleks Mahkamah Kuala Lipis</option>
                                    <option value="Kompleks Mahkamah Jerantut">Kompleks Mahkamah Jerantut</option>
                                </optgroup>

                                <!-- Terengganu -->
                                <optgroup label="Terengganu">
                                    <option value="Kompleks Mahkamah Kuala Terengganu">Kompleks Mahkamah Kuala Terengganu</option>
                                    <option value="Kompleks Mahkamah Kemaman">Kompleks Mahkamah Kemaman</option>
                                    <option value="Kompleks Mahkamah Dungun">Kompleks Mahkamah Dungun</option>
                                    <option value="Kompleks Mahkamah Besut">Kompleks Mahkamah Besut</option>
                                    <option value="Kompleks Mahkamah Kuala Berang">Kompleks Mahkamah Kuala Berang</option>
                                    <option value="Kompleks Mahkamah Marang">Kompleks Mahkamah Marang</option>
                                    <option value="Kompleks Mahkamah Setiu">Kompleks Mahkamah Setiu</option>
                                </optgroup>

                                <!-- Kelantan -->
                                <optgroup label="Kelantan">
                                    <option value="Kompleks Mahkamah Kota Bharu">Kompleks Mahkamah Kota Bharu</option>
                                    <option value="Kompleks Mahkamah Tumpat">Kompleks Mahkamah Tumpat</option>
                                    <option value="Kompleks Mahkamah Tanah Merah">Kompleks Mahkamah Tanah Merah</option>
                                    <option value="Kompleks Mahkamah Bachok">Kompleks Mahkamah Bachok</option>
                                    <option value="Kompleks Mahkamah Jeli">Kompleks Mahkamah Jeli</option>
                                    <option value="Kompleks Mahkamah Pasir Puteh">Kompleks Mahkamah Pasir Puteh</option>
                                    <option value="Kompleks Mahkamah Kuala Krai">Kompleks Mahkamah Kuala Krai</option>
                                    <option value="Kompleks Mahkamah Machang">Kompleks Mahkamah Machang</option>
                                    <option value="Kompleks Mahkamah Gua Musang">Kompleks Mahkamah Gua Musang</option>
                                    <option value="Kompleks Mahkamah Pasir Mas">Kompleks Mahkamah Pasir Mas</option>
                                </optgroup>

                                <!-- Sabah & Sarawak -->
                                <optgroup label="Sabah & Sarawak">
                                    <option value="Kompleks Mahkamah Pengerang">Kompleks Mahkamah Pengerang</option>
                                </optgroup>

                                <!-- Istana Kehakiman -->
                                <optgroup label="Istana Kehakiman">
                                    <option value="Istana Kehakiman">Istana Kehakiman</option>
                                </optgroup>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Jurisdiction</label>
                            <select name="jurisdiction" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                @php $jur = old('jurisdiction', $case->jurisdiction ?? ($caseTemplate->jurisdiction ?? ($rel['jurisdiction'] ?? ''))); @endphp
                                <option value="">Select jurisdiction...</option>
                                <option value="mahkamah_persekutuan" {{ $jur=='mahkamah_persekutuan' ? 'selected' : '' }}>Mahkamah Persekutuan</option>
                                <option value="mahkamah_rayuan" {{ $jur=='mahkamah_rayuan' ? 'selected' : '' }}>Mahkamah Rayuan</option>
                                <option value="mahkamah_tinggi" {{ $jur=='mahkamah_tinggi' ? 'selected' : '' }}>Mahkamah Tinggi</option>
                                <option value="mahkamah_sesyen" {{ $jur=='mahkamah_sesyen' ? 'selected' : '' }}>Mahkamah Sesyen</option>
                                <option value="mahkamah_majistret" {{ $jur=='mahkamah_majistret' ? 'selected' : '' }}>Mahkamah Majistret</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Section</label>
                            <select id="section-select" name="section" @change="sectionCode = $event.target.selectedOptions[0]?.dataset.code || ''" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                @php
                                    $sec = old('section', $case->section ?? ($tplSectionId ?? ''));
                                @endphp
                                <option value="">Select section...</option>
                                @foreach($sectionTypes as $sectionType)
                                    <option value="{{ $sectionType->id }}"
                                            data-code="{{ $sectionType->code }}"
                                            data-name="{{ $sectionType->name }}"
                                            {{ $sec==$sectionType->id || $sec==$sectionType->form_value ? 'selected' : '' }}>
                                        {{ $sectionType->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Case Initiating Documents</label>
                            <select id="documents-select" name="initiating_document" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" disabled>
                                <option value="">Please select a section first...</option>
                            </select>
                        </div>
                        <!-- Dynamic Custom Fields Container -->
                        <div id="custom-fields-container" class="contents">
                            <!-- Custom fields will be dynamically inserted here as grid items -->
                        </div>

                    </div>
                </div>

                <!-- SPACER -->
                <div class="h-6 bg-transparent"></div>



                <!-- Client Information Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-green-600 text-base mr-2">people</span>
                        Parties
                    </h3>
                    <p class="text-xs text-gray-600 ml-6 mb-4">
                        Choose the side the firm acts for. <strong>Our clients</strong> are picked from the client list (KYC, client account and portal stay linked to them).
                        The <strong>opposing party</strong> is typed in here only and is not registered as a client.
                        <a href="{{ route('help') }}" target="_blank" class="text-blue-600 hover:underline whitespace-nowrap">Learn more</a>
                    </p>

                    <!-- We act for -->
                    <div class="mb-4 ml-6">
                        <label class="block text-xs font-medium text-gray-700 mb-2">We act for <span class="text-red-500">*</span></label>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="side in ['applicant', 'respondent']" :key="side">
                                <label class="flex items-center gap-2 px-3 py-2 border rounded-sm text-xs cursor-pointer"
                                       :class="clientSide === side ? 'border-green-600 bg-green-50 text-green-800 font-semibold' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'">
                                    <input type="radio" name="client_side" :value="side" :checked="clientSide === side" @change="setClientSide(side)" class="text-green-600">
                                    <span x-text="sides[side].label"></span>
                                </label>
                            </template>
                        </div>
                        @error('client_side')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        <div class="mt-3 flex flex-wrap items-center gap-2" x-show="clientSide" x-cloak>
                            <label class="text-xs font-medium text-gray-700">Our client's role</label>
                            <select name="client_role" x-model="clientRole" class="no-override px-2 py-1 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 min-w-[12rem]">
                                <option value="">Not set</option>
                                <template x-for="r in ourRoles" :key="r"><option :value="r" x-text="r" :selected="r === clientRole"></option></template>
                                <template x-if="clientRole && !ourRoles.includes(clientRole)"><option :value="clientRole" x-text="clientRole" selected></option></template>
                            </select>
                        </div>
                    </div>

                    <div x-show="!clientSide && !plaintiffs.length && !defendants.length" class="ml-6 p-3 bg-blue-50 border border-blue-200 rounded-sm text-xs text-blue-800 flex items-center">
                        <span class="material-icons text-blue-600 text-base mr-2">info</span>
                        Choose the side the firm acts for first, then add our client(s) and the opposing party.
                    </div>

                    <!-- Conflict check (runs automatically when parties change) -->
                    <div class="mb-4" x-show="conflictLoading || conflicts !== null" x-cloak>
                        <div x-show="conflictLoading" class="p-3 bg-white border border-gray-200 rounded-sm text-xs text-gray-600 flex items-center">
                            <span class="material-icons text-gray-400 mr-2 animate-spin">progress_activity</span>Checking for conflicts...
                        </div>
                        <template x-if="!conflictLoading && conflicts && conflicts.length === 0">
                            <div class="p-3 bg-green-50 border border-green-200 rounded-sm text-xs text-green-800 flex items-center">
                                <span class="material-icons text-green-600 mr-2">verified_user</span>Conflict check: no matches with other cases or clients.
                            </div>
                        </template>
                        <template x-if="!conflictLoading && conflicts && conflicts.length > 0">
                            <div class="p-3 border rounded-sm text-xs" :class="conflicts.some(c => c.level === 'conflict') ? 'bg-red-50 border-red-200' : 'bg-amber-50 border-amber-200'">
                                <div class="flex items-center font-semibold mb-2" :class="conflicts.some(c => c.level === 'conflict') ? 'text-red-800' : 'text-amber-800'">
                                    <span class="material-icons mr-2">gpp_maybe</span>
                                    <span x-text="conflicts.some(c => c.level === 'conflict') ? 'Possible conflict of interest - review before accepting this matter' : 'Related records found - please review'"></span>
                                </div>
                                <ul class="space-y-1">
                                    <template x-for="(m, i) in conflicts" :key="i">
                                        <li class="flex items-start">
                                            <span class="material-icons mr-1.5 mt-0.5" :class="m.level === 'conflict' ? 'text-red-600' : 'text-amber-600'" x-text="m.level === 'conflict' ? 'error' : 'info'"></span>
                                            <span class="text-gray-800">
                                                <strong x-text="m.party"></strong> <span x-text="m.message"></span>
                                                <template x-if="m.url"><a :href="m.url" target="_blank" class="text-blue-600 hover:underline ml-1" x-text="m.case_number"></a></template>
                                            </span>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>

                    <!-- KYC / AMLA warnings for parties who are firm clients -->
                    <div class="mb-4" x-show="!conflictLoading && kycWarnings.length" x-cloak>
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-sm text-xs">
                            <div class="flex items-center font-semibold mb-2 text-amber-800">
                                <span class="material-icons mr-2">badge</span>KYC / AMLA - check client due diligence before accepting money
                            </div>
                            <ul class="space-y-1">
                                <template x-for="(k, i) in kycWarnings" :key="i">
                                    <li class="flex items-start">
                                        <span class="material-icons mr-1.5 mt-0.5" :class="k.blocking ? 'text-amber-600' : 'text-red-600'" x-text="k.blocking ? 'pending' : 'flag'"></span>
                                        <span class="text-gray-800"><strong x-text="k.party"></strong>: <span x-text="k.message"></span>
                                            <a :href="k.url" target="_blank" class="text-blue-600 hover:underline ml-1">Open client KYC</a></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4" x-show="clientSide || plaintiffs.length || defendants.length" x-cloak>
                        <!-- OUR SIDE -->
                        <div class="bg-white border border-green-200 rounded-sm">
                            <div class="px-3 py-2 border-b border-green-200 bg-green-50 flex items-center justify-between">
                                <div class="text-xs font-semibold text-green-800 flex items-center">
                                    <span class="material-icons text-base mr-1">verified</span>
                                    Our client<span x-show="ourParties.length > 1">s</span>
                                    <span class="font-normal text-green-700 ml-1" x-show="clientSide">(<span x-text="sides[ourSide].label"></span>)</span>
                                </div>
                                <span class="text-xs text-green-700" x-text="ourParties.length + ' added'"></span>
                            </div>
                            <div class="p-3 space-y-3">
                                <!-- Searchable client picker -->
                                <div class="relative" @click.outside="showClientPicker = false" x-show="clientSide">
                                    <div class="flex gap-2">
                                        <div class="relative flex-1">
                                            <span class="material-icons absolute left-2 top-1/2 -translate-y-1/2 text-gray-400 text-base">search</span>
                                            <input type="text" x-model="clientSearch" @focus="showClientPicker = true" @input="showClientPicker = true"
                                                   @keydown.enter.prevent="filteredClients.length && addOurClient(filteredClients[0])" @keydown.escape="showClientPicker = false"
                                                   placeholder="Add our client: search name, IC or phone..." autocomplete="off"
                                                   class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-green-500">
                                        </div>
                                        <button type="button" @click="reloadClients()" class="px-2 py-1 border border-gray-300 rounded-sm text-xs text-gray-600 hover:bg-gray-50 flex items-center" title="Reload client list">
                                            <span class="material-icons text-base" :class="clientsLoading && 'animate-spin'">refresh</span>
                                        </button>
                                    </div>
                                    <div x-show="showClientPicker" x-transition class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-sm shadow-lg max-h-64 overflow-y-auto">
                                        <template x-for="c in filteredClients" :key="c.id">
                                            <button type="button" @click="addOurClient(c)" class="w-full text-left px-3 py-2 text-xs hover:bg-green-50 flex items-center justify-between gap-2 border-b border-gray-100">
                                                <span class="font-medium text-gray-800" x-text="c.name"></span>
                                                <span class="text-gray-500" x-text="c.ic || c.phone"></span>
                                            </button>
                                        </template>
                                        <div x-show="!filteredClients.length" class="px-3 py-3 text-xs text-gray-500">
                                            No matching client. Register the client first, then press <span class="material-icons text-xs align-middle">refresh</span>.
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Not in the list?
                                        <a href="{{ route('client.create') }}" target="_blank" class="text-blue-600 hover:underline">Register new client</a>
                                        (opens a new tab), then press <span class="material-icons text-xs align-middle">refresh</span>.
                                    </p>
                                </div>
                                @error('client_parties')<p class="text-xs text-red-600">{{ $message }}</p>@enderror

                                <template x-for="(p, index) in ourParties" :key="ourKey + index">
                                    <div class="border border-gray-200 rounded-sm p-3">
                                        <div class="flex items-center justify-between gap-2 mb-2">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <template x-if="p.client_id">
                                                    <a :href="'{{ url('client') }}/' + p.client_id" target="_blank" class="text-xs font-semibold text-blue-700 hover:underline truncate" x-text="p.name"></a>
                                                </template>
                                                <template x-if="!p.client_id">
                                                    <span class="text-xs font-semibold text-gray-800 truncate" x-text="p.name || 'Unnamed party'"></span>
                                                </template>
                                                <span x-show="p.client_id" class="px-1.5 py-0.5 rounded text-[10px] bg-green-100 text-green-800">Client</span>
                                                <span x-show="!p.client_id" class="px-1.5 py-0.5 rounded text-[10px] bg-amber-100 text-amber-800" title="Not linked to a client record">Not linked</span>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <select x-model="p.role" class="no-override px-2 py-1 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" aria-label="Role">
                                                    <option value="">Role...</option>
                                                    <template x-for="r in sides[ourSide].roles" :key="r"><option :value="r" x-text="r" :selected="r === p.role"></option></template>
                                                    <template x-if="p.role && !sides[ourSide].roles.includes(p.role)"><option :value="p.role" x-text="p.role" selected></option></template>
                                                </select>
                                                <button type="button" @click="removeParty(ourKey, index)" class="text-red-600 hover:text-red-800" title="Remove">
                                                    <span class="material-icons text-base">remove_circle</span>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs text-gray-600">
                                            <div><span class="text-gray-400">IC/SSM:</span> <span x-text="p.ic || '-'"></span></div>
                                            <div><span class="text-gray-400">Phone:</span> <span x-text="p.phone || '-'"></span></div>
                                            <div class="truncate"><span class="text-gray-400">Email:</span> <span x-text="p.email || '-'"></span></div>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="clientSide && !ourParties.length" class="text-xs text-gray-500">No client added yet. At least one is required.</p>
                            </div>
                        </div>

                        <!-- OPPOSING SIDE -->
                        <div class="bg-white border border-red-200 rounded-sm">
                            <div class="px-3 py-2 border-b border-red-200 bg-red-50 flex items-center justify-between">
                                <div class="text-xs font-semibold text-red-800 flex items-center">
                                    <span class="material-icons text-base mr-1">person_off</span>
                                    Opposing part<span x-text="oppParties.length > 1 ? 'ies' : 'y'"></span>
                                    <span class="font-normal text-red-700 ml-1" x-show="clientSide">(<span x-text="sides[oppSide].label"></span>)</span>
                                </div>
                                <button type="button" @click="addOpposingParty()" class="bg-red-600 hover:bg-red-700 text-white px-2 py-1 rounded-sm text-xs font-medium flex items-center">
                                    <span class="material-icons text-xs mr-1">add</span>Add opposing party
                                </button>
                            </div>
                            <div class="p-3 space-y-3">
                                <template x-for="(p, index) in oppParties" :key="oppKey + index">
                                    <div class="border border-gray-200 rounded-sm p-3">
                                        <div class="flex items-center justify-between gap-2 mb-2">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-medium text-gray-600">Party <span x-text="index + 1"></span></span>
                                                <span x-show="p.client_id" class="px-1.5 py-0.5 rounded text-[10px] bg-red-100 text-red-800" title="This person is a firm client">Firm client</span>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <select x-model="p.role" class="no-override px-2 py-1 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" aria-label="Role">
                                                    <option value="">Role...</option>
                                                    <template x-for="r in sides[oppSide].roles" :key="r"><option :value="r" x-text="r" :selected="r === p.role"></option></template>
                                                    <template x-if="p.role && !sides[oppSide].roles.includes(p.role)"><option :value="p.role" x-text="p.role" selected></option></template>
                                                </select>
                                                <button type="button" @click="removeParty(oppKey, index)" class="text-red-600 hover:text-red-800" title="Remove">
                                                    <span class="material-icons text-base">remove_circle</span>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <div>
                                                <label class="block text-xs font-medium text-gray-700 mb-1">Full name / company <span class="text-red-500">*</span></label>
                                                <input type="text" x-model="p.name" :readonly="!!p.client_id" :class="p.client_id && 'bg-gray-100'" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Full name or company name">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-medium text-gray-700 mb-1">IC / Passport / SSM no.</label>
                                                <input type="text" x-model="p.ic" :readonly="!!p.client_id" :class="p.client_id && 'bg-gray-100'" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Optional">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-medium text-gray-700 mb-1">Phone</label>
                                                <input type="text" x-model="p.phone" :readonly="!!p.client_id" :class="p.client_id && 'bg-gray-100'" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Optional">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-medium text-gray-700 mb-1">Email</label>
                                                <input type="email" x-model="p.email" :readonly="!!p.client_id" :class="p.client_id && 'bg-gray-100'" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Optional">
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="!oppParties.length" class="text-xs text-gray-500">No opposing party yet. Use "Add opposing party" to type one in.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SPACER -->
                <div class="h-6 bg-transparent"></div>

                <!-- Partner In Charge Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-orange-600 text-base mr-2">business</span>
                        Partner In Charge *
                    </h3>
                    <div class="flex items-center justify-between mb-3">
                        <p class="text-xs text-gray-600 ml-6">Assign partners to handle this case</p>
                        <button type="button" @click="showPartnerDropdown = !showPartnerDropdown" class="bg-blue-600 hover:bg-blue-700 text-white px-3 py-1.5 rounded-sm text-xs font-medium flex items-center">
                            <span class="material-icons text-xs mr-1">add</span>
                            Add Partner
                        </button>
                    </div>
                    
                    <!-- Partner Selection Dropdown -->
                    <div x-show="showPartnerDropdown" x-transition class="mb-4">
                        <div class="bg-white p-4 rounded border border-gray-200">
                            <h4 class="text-xs font-medium text-gray-700 mb-3">Select Partner</h4>
                            <select x-model="selectedPartner" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Choose partner from list...</option>
                                <template x-for="partner in partnerList" :key="partner.id">
                                    <option :value="partner.id" x-text="partner.name + ' - ' + partner.specialization"></option>
                                </template>
                            </select>
                            <div class="flex justify-end gap-2 mt-3">
                                <button type="button" @click="showPartnerDropdown = false" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-300 rounded hover:bg-gray-50">
                                    Cancel
                                </button>
                                <button type="button" @click="addSelectedPartner()" class="px-3 py-1.5 text-xs bg-blue-600 text-white rounded hover:bg-blue-700">
                                    Add Partner
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Partners Information (within Partner In Charge Section) -->
                    <div x-show="partners.length > 0" x-transition class="mt-6">
                        <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center">
                            <span class="material-icons text-orange-600 text-base mr-2">person</span>
                            Partners In Charge
                        </h4>
                        <div class="space-y-3">
                            <template x-for="(partner, index) in partners" :key="index">
                                <div class="bg-white p-3 rounded border border-gray-200">
                                    <div class="flex items-center justify-between mb-2">
                                        <span class="text-xs font-medium text-gray-600">Partner <span x-text="index + 1"></span></span>
                                        <button type="button" @click="removePartner(index)" class="text-red-600 hover:text-red-800 text-xs">
                                            <span class="material-icons text-xs">remove_circle</span>
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Firm Name</label>
                                            <input type="text" x-model="partner.firm_name" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-gray-100" placeholder="e.g., Firm Name" readonly>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Email</label>
                                            <input type="email" x-model="partner.email" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-gray-100" placeholder="e.g., info@firmname.com" readonly>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Role *</label>
                                            <input type="text" x-model="partner.role" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="e.g., Lead Partner, Associate" required>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Contact Number</label>
                                            <input type="text" x-model="partner.contact" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-gray-100" placeholder="e.g., +60 1234 567890" readonly>
                        </div>
                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Specialization</label>
                                            <input type="text" x-model="partner.specialization" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-gray-100" placeholder="e.g., Civil Law" readonly>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- SPACER -->
                <div class="h-6 bg-transparent"></div>

                <!-- Warrant to Act Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-blue-600 text-base mr-2">gavel</span>
                        Warrant to Act Configuration
                    </h3>
                    <p class="text-xs text-gray-600 ml-6 mb-4">Configure automatic Warrant to Act generation</p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Generate Warrant to Act -->
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Generate Warrant to Act</label>
                            <select name="generate_wta" id="generate-wta" x-model="generateWta" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="1">Yes, Generate Automatically</option>
                                <option value="0">No, Skip Generation</option>
                            </select>
                        </div>

                        <!-- Select Party for WTA -->
                        <div id="wta-party-selection" x-show="generateWta === '1'">
                            <label class="block text-xs font-medium text-gray-700 mb-2">Select Party for Warrant to Act</label>
                            <select name="wta_party_type" id="wta-party-type" x-model="wtaPartyType" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="our_client">Our client (first client added)</option>
                                <option value="applicant" x-text="'First ' + sides.applicant.label">First Applicant/Plaintiff</option>
                                <option value="respondent" x-text="'First ' + sides.respondent.label">First Respondent/Defendant</option>
                                <option value="custom">Select Specific Party</option>
                            </select>
                        </div>
                    </div>

                    <!-- Custom Party Selection -->
                    <div id="custom-party-selection" class="mt-4" x-show="generateWta === '1' && wtaPartyType === 'custom'" x-cloak>
                        <label class="block text-xs font-medium text-gray-700 mb-2">Select Specific Party</label>
                        <select name="wta_specific_party" id="wta-specific-party" x-model="wtaSpecificParty" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Select a party...</option>
                            <template x-for="(p, i) in plaintiffs" :key="'a' + i">
                                <option :value="'applicant_' + i" x-text="sides.applicant.label + ': ' + (p.name || '(no name)')" :selected="wtaSpecificParty === 'applicant_' + i"></option>
                            </template>
                            <template x-for="(p, i) in defendants" :key="'r' + i">
                                <option :value="'respondent_' + i" x-text="sides.respondent.label + ': ' + (p.name || '(no name)')" :selected="wtaSpecificParty === 'respondent_' + i"></option>
                            </template>
                        </select>
                        <p class="text-xs text-gray-500 mt-1">Add parties above first, then select specific party here</p>
                    </div>

                    <!-- WTA Preview Info -->
                    <div id="wta-preview" class="mt-4 p-3 bg-white rounded border border-blue-200">
                        <div class="flex items-center mb-2">
                            <span class="material-icons text-blue-600 text-sm mr-2">info</span>
                            <span class="text-xs font-medium text-gray-700">Warrant to Act Preview</span>
                        </div>
                        <div id="wta-preview-content" class="text-xs text-gray-600">
                            <p><strong>Party:</strong> <span x-text="wtaPartyLabel"></span></p>
                            <p><strong>Status:</strong> <span :class="generateWta === '1' ? 'text-green-600' : 'text-red-600'" x-text="generateWta === '1' ? 'Will be generated automatically' : 'Generation disabled'"></span></p>
                        </div>
                    </div>
                </div>

                <!-- SPACER -->
                <div class="h-6 bg-transparent"></div>

                <!-- Documents Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-purple-600 text-base mr-2">folder</span>
                        Documents
                    </h3>
                    <div class="flex items-center justify-between mb-4">
                        <p class="text-xs text-gray-600 ml-6">Upload and manage case documents</p>
                        <button type="button" @click="addDocument()" class="bg-purple-600 hover:bg-purple-700 text-white px-3 py-1.5 rounded-sm text-xs font-medium flex items-center">
                            <span class="material-icons text-xs mr-1">add</span>
                            Add Document
                        </button>
                    </div>

                    <!-- Documents Table -->
                    <div class="bg-white rounded border border-gray-200 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="min-w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-700">File Upload</th>
                                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-700">Type of Documents</th>
                                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-700">File By</th>
                                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-700">Date Filing</th>
                                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-700">Status</th>
                                        <th class="px-3 py-2 text-center text-xs font-medium text-gray-700">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <template x-for="(document, index) in documents" :key="index">
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-3 py-2 align-middle">
                                                <template x-if="document.existing">
                                                    <div class="text-xs text-gray-700">
                                                        <p class="font-medium" x-text="document.file_name"></p>
                                                        <p class="text-gray-500" x-text="document.file_size"></p>
                                                    </div>
                                                </template>
                                                <template x-if="!document.existing">
                                                    <div class="space-y-2">
                                                        <input type="file" @change="handleFileUpload($event, index)" class="w-full px-2 py-1 border border-gray-300 rounded text-xs" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                                        <div x-show="document.file" class="text-xs text-gray-600">
                                                            <p><strong>File:</strong> <span x-text="document.file_name"></span></p>
                                                            <p><strong>Size:</strong> <span x-text="document.file_size"></span></p>
                                                        </div>
                                                    </div>
                                                </template>
                                            </td>
                                            <td class="px-3 py-2 align-middle">
                                                <select x-model="document.type" class="w-full px-2 py-1 border border-gray-300 rounded text-xs">
                                                    <option value="">Select type...</option>
                                                    @foreach($fileTypes as $fileType)
                                                        <option value="{{ $fileType->id }}">{{ $fileType->description }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2 align-middle">
                                                <select x-model="document.filed_by" class="w-full px-2 py-1 border border-gray-300 rounded text-xs">
                                                    <option value="">Select firm...</option>
                                                    @foreach($partners as $p)
                                                        <option value="{{ $p->firm_name }}">{{ $p->firm_name }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2 align-middle">
                                                <input type="date" x-model="document.filing_date" class="w-full px-2 py-1 border border-gray-300 rounded text-xs">
                                            </td>
                                            <td class="px-3 py-2 align-middle">
                                                <select x-model="document.status" class="w-full px-2 py-1 border border-gray-300 rounded text-xs">
                                                    <option value="">Select status...</option>
                                                    @foreach($categoryStatuses as $st)
                                                        <option value="{{ strtolower($st->name) }}">{{ $st->name }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2 text-center align-middle">
                                                <template x-if="document.existing">
                                                    <div class="inline-flex items-center justify-center gap-2" style="align-items: center !important;">
                                                        <a :href="'/file-management/download/'+document.id" class="flex items-center justify-center w-6 h-6 text-blue-600 hover:text-blue-800" title="Download" style="align-items: center !important; display: flex !important;">
                                                            <span class="material-icons text-[18px]" style="vertical-align: middle !important; line-height: 1 !important; display: block !important; margin: auto !important;">download</span>
                                                        </a>
                                                        <button type="button" @click="if(await appConfirm('Delete this file?')) { fetch('/file-management/'+document.id, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': window.document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } }).then(async (res) => { if (res.ok) { location.reload(); } else { const d = await res.json().catch(() => ({})); alert(d.message || 'The file could not be deleted.'); } }) }" class="flex items-center justify-center w-6 h-6 text-red-600 hover:text-red-800" title="Delete" style="align-items: center !important; display: flex !important;">
                                                            <span class="material-icons text-[18px]" style="vertical-align: middle !important; line-height: 1 !important; display: block !important; margin: auto !important;">delete</span>
                                                        </button>
                                                    </div>
                                                </template>
                                                <template x-if="!document.existing">
                                                <button type="button" @click="removeDocument(index)" class="text-red-600 hover:text-red-800 text-xs">
                                                    <span class="material-icons text-base">delete</span>
                                                </button>
                                                </template>
                                            </td>
                                        </tr>
                                    </template>
                                    <tr x-show="documents.length === 0">
                                        <td colspan="6" class="px-3 py-4 text-center text-xs text-gray-500">
                                            No documents added yet. Click "Add Document" to add one.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    
                </div>

                <!-- SPACER -->
                <div class="h-6 bg-transparent"></div>

                <!-- Financial Information Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-green-600 text-base mr-2">attach_money</span>
                        Financial Information
                    </h3>
                    <p class="text-xs text-gray-600 mb-4 ml-6">Summary of invoice and receipt totals</p>
                    @if(isset($case))
                    @php
                        $totalInvoiced = optional($case->taxInvoices)->sum('total') ?? 0;
                        $totalPaid = optional($case->receipts)->sum('amount_paid') ?? 0;
                        $balance = max(0, $totalInvoiced - $totalPaid);
                    @endphp
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-white border border-gray-200 rounded p-3">
                            <div class="text-[10px] text-gray-500">Total Amount Invoice</div>
                            <div class="text-sm font-semibold text-gray-900">RM {{ number_format($totalInvoiced, 2) }}</div>
                        </div>
                        <div class="bg-white border border-gray-200 rounded p-3">
                            <div class="text-[10px] text-gray-500">Amount Paid</div>
                            <div class="text-sm font-semibold text-green-700">RM {{ number_format($totalPaid, 2) }}</div>
                        </div>
                        <div class="bg-white border border-gray-200 rounded p-3">
                            <div class="text-[10px] text-gray-500">Balance</div>
                            <div class="text-sm font-semibold {{ $balance>0 ? 'text-red-700' : 'text-green-700' }}">RM {{ number_format($balance, 2) }}</div>
                        </div>
                    </div>
                    @endif
                </div>

                <!-- SPACER -->
                <div class="h-6 bg-transparent"></div>

                <!-- Additional Information Section -->
                <div class="bg-gray-50 p-4 rounded-sm mb-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center">
                        <span class="material-icons text-blue-600 text-base mr-2">info</span>
                        Additional Information
                    </h3>
                    <p class="text-xs text-gray-600 mb-4 ml-6">Set priority level and case status</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Priority Level</label>
                            <select name="priority_level" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                @php $prio = old('priority_level', $case->priority_level ?? ($caseTemplate->priority_level ?? ($rel['priority_level'] ?? 'medium'))); @endphp
                                <option value="low" {{ $prio=='low' ? 'selected' : '' }}>Low</option>
                                <option value="medium" {{ $prio=='medium' ? 'selected' : '' }}>Medium</option>
                                <option value="high" {{ $prio=='high' ? 'selected' : '' }}>High</option>
                                <option value="urgent" {{ $prio=='urgent' ? 'selected' : '' }}>Urgent</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-2">Status *</label>
                            <select name="case_status_id" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                                <option value="">Select status...</option>
                                @foreach($caseStatuses as $caseStatus)
                                    <option value="{{ $caseStatus->id }}" {{ old('case_status_id', $case->case_status_id ?? null) == $caseStatus->id ? 'selected' : '' }}>{{ $caseStatus->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-col md:flex-row justify-end space-y-2 md:space-y-0 md:space-x-3 pt-4">
                    <a href="{{ route('case.index') }}" class="w-full md:w-auto px-3 py-1.5 text-gray-600 border border-gray-300 rounded-sm text-xs font-medium hover:bg-gray-50 text-center">
                        Cancel
                    </a>

                    <button type="submit" class="w-full md:w-auto px-3 py-1.5 bg-blue-600 text-white rounded-sm text-xs font-medium hover:bg-blue-700">
                        {{ isset($case) ? 'Update Case' : 'Create Case' }}
                    </button>
                </div>

                <!-- Hidden inputs for form data -->
                <!-- Hidden inputs will be generated by JavaScript when form submits -->
                <div id="hidden-inputs-container"></div>
            </form>
        </div>
    </div>
</div>
@endsection 

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const sectionSelect = document.getElementById('section-select');
        const documentsSelect = document.getElementById('documents-select');
        const courtLocationSelect = document.querySelector('select[name="court_name"]');

        
        // Dynamic section types data from backend
        const sectionTypesData = {
            @foreach($sectionTypes as $sectionType)
                {{ $sectionType->id }}: {
                    id: {{ $sectionType->id }},
                    code: '{{ $sectionType->code }}',
                    name: '{{ $sectionType->name }}',
                    form_value: '{{ $sectionType->form_value }}',
                    documents: [
                        @foreach($initiatingDocuments->where('section_type_id', $sectionType->id) as $document)
                            {
                                id: {{ $document->id }},
                                value: '{{ $document->document_code }}',
                                text: {!! json_encode($document->document_name) !!},
                                code: '{{ $document->document_code }}'
                            },
                        @endforeach
                    ],
                    customFields: [
                        @foreach($customFields->where('section_type_id', $sectionType->id) as $customField)
                            {
                                id: {{ $customField->id }},
                                name: '{{ $customField->field_name }}',
                                type: '{{ $customField->field_type }}',
                                placeholder: '{{ $customField->placeholder }}',
                                required: {{ $customField->is_required ? 'true' : 'false' }},
                                options: @json($customField->field_options ?? []),
                                conditional_document_code: '{{ $customField->conditional_document_code ?? '' }}',
                                @if(isset($existingCustomFieldValues) && $existingCustomFieldValues->has($customField->id))
                                    value: '{{ $existingCustomFieldValues[$customField->id]->field_value }}'
                                @else
                                    value: ''
                                @endif
                            },
                        @endforeach
                    ]
                },
            @endforeach
        };

        function populateDocumentsForSection(selectedSectionId, preselectValue) {
            documentsSelect.innerHTML = '<option value="">Select document...</option>';
            if (selectedSectionId && sectionTypesData[selectedSectionId]) {
                const sectionData = sectionTypesData[selectedSectionId];
                documentsSelect.disabled = false;
                documentsSelect.removeAttribute('disabled');

                sectionData.documents.forEach(option => {
                    const optionElement = document.createElement('option');
                    optionElement.value = option.value;
                    optionElement.textContent = option.text;
                    optionElement.setAttribute('data-code', option.code);
                    if (preselectValue && String(preselectValue) === String(option.value)) {
                        optionElement.selected = true;
                    }
                    documentsSelect.appendChild(optionElement);
                });
                if (preselectValue) {
                    documentsSelect.value = preselectValue;
                }
            } else {
                documentsSelect.disabled = true;
                documentsSelect.innerHTML = '<option value="">Please select a section first...</option>';
            }
        }

        function renderCustomFields(selectedSectionId, selectedDocumentCode = null) {
            const customFieldsContainer = document.getElementById('custom-fields-container');
            customFieldsContainer.innerHTML = '';

            if (selectedSectionId && sectionTypesData[selectedSectionId]) {
                const sectionData = sectionTypesData[selectedSectionId];

                // Filter fields based on conditional logic
                const fieldsToShow = sectionData.customFields.filter(field => {
                    // If field has no conditional document code, always show it
                    if (!field.conditional_document_code) {
                        return true;
                    }

                    // If field has conditional document code, only show if it matches selected document
                    return selectedDocumentCode && field.conditional_document_code === selectedDocumentCode;
                });

                fieldsToShow.forEach(field => {
                    const fieldDiv = document.createElement('div');
                    fieldDiv.className = ''; // Will be a grid item automatically due to parent grid
                    fieldDiv.setAttribute('data-field-id', field.id);
                    fieldDiv.setAttribute('data-conditional-code', field.conditional_document_code || '');

                    const label = document.createElement('label');
                    label.className = 'block text-xs font-medium text-gray-700 mb-2';
                    label.textContent = field.name + (field.required ? ' *' : '');
                    fieldDiv.appendChild(label);

                    let input;
                    const fieldName = `custom_field_${field.id}`;

                    switch (field.type) {
                        case 'text':
                            input = document.createElement('input');
                            input.type = 'text';
                            input.name = fieldName;
                            input.value = field.value;
                            input.placeholder = field.placeholder;
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;
                            break;

                        case 'number':
                            input = document.createElement('input');
                            input.type = 'number';
                            input.name = fieldName;
                            input.value = field.value;
                            input.placeholder = field.placeholder;
                            input.step = '0.01';
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;
                            break;

                        case 'dropdown':
                            input = document.createElement('select');
                            input.name = fieldName;
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;

                            const defaultOption = document.createElement('option');
                            defaultOption.value = '';
                            defaultOption.textContent = 'Select option...';
                            input.appendChild(defaultOption);

                            field.options.forEach(option => {
                                const optionElement = document.createElement('option');
                                optionElement.value = option.value;
                                optionElement.textContent = option.label;
                                if (option.value === field.value) optionElement.selected = true;
                                input.appendChild(optionElement);
                            });
                            break;

                        case 'checkbox':
                            input = document.createElement('div');
                            input.className = 'space-y-2';
                            const hiddenInput = document.createElement('input');
                            hiddenInput.type = 'hidden';
                            hiddenInput.name = fieldName;
                            hiddenInput.value = '';
                            input.appendChild(hiddenInput);

                            const selectedValues = field.value ? JSON.parse(field.value) : [];
                            field.options.forEach(option => {
                                const checkboxDiv = document.createElement('div');
                                checkboxDiv.className = 'flex items-center';

                                const checkbox = document.createElement('input');
                                checkbox.type = 'checkbox';
                                checkbox.name = `${fieldName}[]`;
                                checkbox.value = option.value;
                                checkbox.className = 'mr-2';
                                if (selectedValues.includes(option.value)) checkbox.checked = true;

                                const checkboxLabel = document.createElement('label');
                                checkboxLabel.className = 'text-xs text-gray-700';
                                checkboxLabel.textContent = option.label;

                                checkboxDiv.appendChild(checkbox);
                                checkboxDiv.appendChild(checkboxLabel);
                                input.appendChild(checkboxDiv);
                            });
                            break;

                        case 'date':
                            input = document.createElement('input');
                            input.type = 'date';
                            input.name = fieldName;
                            input.value = field.value;
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;
                            break;

                        case 'time':
                            input = document.createElement('input');
                            input.type = 'time';
                            input.name = fieldName;
                            input.value = field.value;
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;
                            break;

                        case 'datetime':
                            input = document.createElement('input');
                            input.type = 'datetime-local';
                            input.name = fieldName;
                            input.value = field.value;
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;
                            break;

                        default:
                            input = document.createElement('input');
                            input.type = 'text';
                            input.name = fieldName;
                            input.value = field.value;
                            input.placeholder = field.placeholder;
                            input.className = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
                            if (field.required) input.required = true;
                    }

                    fieldDiv.appendChild(input);
                    customFieldsContainer.appendChild(fieldDiv);
                });
            }
        }



        sectionSelect.addEventListener('change', function() {
            const selectedSectionId = this.value;

            // Populate documents for chosen section
            const savedDoc = @json($prefillDoc);
            populateDocumentsForSection(selectedSectionId, savedDoc);

            // Render custom fields for chosen section (without document selection initially)
            renderCustomFields(selectedSectionId, null);
        });

        // Add event listener for Case Initiating Documents dropdown
        documentsSelect.addEventListener('change', function() {
            const selectedDocument = this.value;
            const selectedSectionId = sectionSelect.value;

            // Re-render custom fields with conditional logic based on selected document
            renderCustomFields(selectedSectionId, selectedDocument);
        });

        // Prefill for edit mode: court location and section
        try {
            const existing = {!! isset($case)
                ? json_encode([
                    'court_location' => $case->court_location ?? null,
                    'case_type' => optional($case->caseType)->description,
                    'section' => $case->section ?? null,
                    'initiating_document' => $case->initiating_document ?? null,
                ])
                : 'null' !!};

            if (existing) {
                // Court Location
                if (existing.court_location && courtLocationSelect) {
                    courtLocationSelect.value = existing.court_location;
                }

                // Section selection
                if (existing.section && sectionSelect) {
                    // Find section by ID or form_value for backward compatibility
                    let sectionId = existing.section;

                    // If existing.section is a form_value (like 'civil', 'criminal'), find the ID
                    if (isNaN(existing.section)) {
                        for (const [id, data] of Object.entries(sectionTypesData)) {
                            if (data.form_value === existing.section || data.code.toLowerCase() === existing.section.toLowerCase()) {
                                sectionId = id;
                                break;
                            }
                        }
                    }

                    if (sectionId && sectionTypesData[sectionId]) {
                        sectionSelect.value = sectionId;
                        // Immediately populate docs and preselect saved initiating doc
                        populateDocumentsForSection(sectionId, existing.initiating_document);
                        // Render custom fields for edit mode with conditional logic
                        renderCustomFields(sectionId, existing.initiating_document);
                        // Trigger the change event
                        sectionSelect.dispatchEvent(new Event('change'));
                        // Trigger documents change event to show additional fields if needed
                        setTimeout(() => {
                            if (existing.initiating_document) {
                                documentsSelect.value = existing.initiating_document;
                                documentsSelect.dispatchEvent(new Event('change'));
                            }
                        }, 100);
                    }
                }
            }
        } catch (e) {
            // Prefill init failed - silently continue
        }
        // Fallback: ensure documents are populated on load even if no event fired
        const initialSectionId = sectionSelect ? sectionSelect.value : '';
        if (initialSectionId) {
            const savedDocFinal = @json($prefillDoc);
            populateDocumentsForSection(initialSectionId, savedDocFinal);
            // Render custom fields for initial section with conditional logic
            renderCustomFields(initialSectionId, savedDocFinal);
            // Trigger the change event
            sectionSelect.dispatchEvent(new Event('change'));
            // Trigger documents change event to show additional fields if needed
            setTimeout(() => {
                if (savedDocFinal) {
                    documentsSelect.value = savedDocFinal;
                    documentsSelect.dispatchEvent(new Event('change'));
                }
            }, 100);
        }

    });

    // Case form submission function
    window.submitCaseForm = function(formElement) {
        try {
            // Get Alpine.js data
            const alpineData = Alpine.$data(formElement);

            // Check required fields
            const caseRefInput = formElement.querySelector('input[name="case_ref"]');
            const caseRef = caseRefInput ? caseRefInput.value : '';
            const personInCharge = formElement.querySelector('input[name="person_in_charge"]').value;
            const caseTypeId = formElement.querySelector('select[name="case_type_id"]').value;
            const caseStatusId = formElement.querySelector('select[name="case_status_id"]').value;
            const section = formElement.querySelector('select[name="section"]').value;

            // Check if this is edit mode (case_ref is required) or create mode (case_ref is auto-generated)
            const isEditMode = caseRefInput && !caseRefInput.hasAttribute('readonly');

            // Conditional validation based on section
            let nameOfProperty = '';

            if (section === 'conveyancing') {
                nameOfProperty = formElement.querySelector('input[name="name_of_property"]').value;
                if (!nameOfProperty) {
                    alert('Please fill in Name of Property for Conveyancing cases');
                    return;
                }
            }

            // Validate required fields (case_ref only required in edit mode)
            if (isEditMode && !caseRef) {
                alert('Please fill in Case Reference');
                return;
            }

            if (!personInCharge || !caseTypeId || !caseStatusId) {
                alert('Please fill in all required fields');
                return;
            }

            // Parties: the side we act for, at least one of our clients, opposing rows need a name
            const isCreate = !formElement.querySelector('input[name="_method"]');
            if (isCreate && !alpineData.clientSide) {
                alert('Please choose which side the firm acts for ("We act for").');
                return;
            }
            if (isCreate && !alpineData.ourParties.some(p => p.client_id)) {
                alert('Add at least one of our clients from the client list.');
                return;
            }
            if (alpineData.oppParties.some(p => !p.client_id && !(p.name || '').trim())) {
                alert('Each opposing party needs a name (or remove the empty row).');
                return;
            }

            // Generate hidden inputs using DOM manipulation for better performance
            const container = document.getElementById('hidden-inputs-container');

            // Clear existing inputs first
            container.innerHTML = '';

            // Use DocumentFragment for better performance
            const fragment = document.createDocumentFragment();

            // Generate plaintiffs inputs
            if (alpineData.plaintiffs && alpineData.plaintiffs.length > 0) {
                alpineData.plaintiffs.forEach((plaintiff, index) => {
                    const fields = ['name', 'ic', 'phone', 'email', 'gender', 'nationality', 'role', 'client_id'];
                    fields.forEach(field => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = `plaintiffs[${index}][${field}]`;
                        input.value = plaintiff[field] || '';
                        fragment.appendChild(input);
                    });
                });
            }

            // Generate defendants inputs
            if (alpineData.defendants && alpineData.defendants.length > 0) {
                alpineData.defendants.forEach((defendant, index) => {
                    const fields = ['name', 'ic', 'phone', 'email', 'gender', 'nationality', 'role', 'client_id'];
                    fields.forEach(field => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = `defendants[${index}][${field}]`;
                        input.value = defendant[field] || '';
                        fragment.appendChild(input);
                    });
                });
            }

            // Generate partners inputs
            if (alpineData.partners && alpineData.partners.length > 0) {
                alpineData.partners.forEach((partner, index) => {
                    const fields = ['partner_id', 'role'];
                    fields.forEach(field => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = `partners[${index}][${field}]`;
                        input.value = partner[field] || '';
                        fragment.appendChild(input);
                    });
                });
            }

            // Generate documents inputs
            if (alpineData.documents && alpineData.documents.length > 0) {
                alpineData.documents.forEach((docItem, index) => {
                    const fields = ['type', 'filed_by', 'filing_date', 'status'];
                    fields.forEach(field => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = `documents[${index}][${field}]`;
                        input.value = docItem[field] || '';
                        fragment.appendChild(input);
                    });

                    // Handle file uploads by creating file input elements
                    if (docItem.file && !docItem.existing) {
                        const fileInput = document.createElement('input');
                        fileInput.type = 'file';
                        fileInput.name = `documents[${index}]`;
                        fileInput.style.display = 'none';

                        // Create a new FileList with the selected file
                        const dataTransfer = new DataTransfer();
                        dataTransfer.items.add(docItem.file);
                        fileInput.files = dataTransfer.files;

                        fragment.appendChild(fileInput);
                    }
                });
            }

            // Collect custom field values
            const customFieldInputs = formElement.querySelectorAll('[name^="custom_field_"]');

            customFieldInputs.forEach(input => {
                // Create hidden input for custom field
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = input.name;
                hiddenInput.value = input.value;
                fragment.appendChild(hiddenInput);
            });



            // Append all inputs at once for better performance
            container.appendChild(fragment);



            // Check if form is valid
            if (!formElement.checkValidity()) {
                formElement.reportValidity();
                return;
            }

            formElement.submit();

        } catch (error) {
            alert('Error submitting form: ' + error.message);
        }
    };
</script>