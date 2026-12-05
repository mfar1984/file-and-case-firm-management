@extends('layouts.app')

@section('breadcrumb')
    Settings > Template > <a href="{{ route('case-template.index') }}" class="hover:underline">Case Templates</a> > {{ $template->exists ? 'Edit' : 'New' }}
@endsection

@section('content')
@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500';
    $label = 'block text-xs font-medium text-gray-700 mb-1';
@endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    <form method="POST" action="{{ $template->exists ? route('case-template.update', $template->id) : route('case-template.store') }}"
          class="bg-white rounded shadow-md border border-gray-300"
          x-data="{
              roleConfig: @js($roleConfig),
              documents: @js($documentsBySection),
              sectionCode: @js(old('section_code', $template->section_code ?? '')),
              clientSide: @js(old('client_side', $template->client_side ?? '')),
              clientRole: @js(old('client_role', $template->client_role ?? '')),
              initiatingDocument: @js(old('initiating_document', $template->initiating_document ?? '')),
              workflowId: @js((string) old('workflow_template_id', $template->workflow_template_id ?? '')),
              workflowInfo: @js($workflowAttachments),
              get wfInfo() { return this.workflowInfo[this.workflowId] || null; },
              get sides() { return this.roleConfig[(this.sectionCode || '').toUpperCase()] || this.roleConfig['default']; },
              get roles() { return this.clientSide ? this.sides[this.clientSide].roles : []; },
              get docs() { return this.documents[this.sectionCode] || {}; },
          }">
        @csrf
        @if($template->exists) @method('PUT') @endif

        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-indigo-600">content_paste_go</span>
                <h1 class="text-lg md:text-xl font-bold text-gray-800">{{ $template->exists ? 'Edit Case Template' : 'New Case Template' }}</h1>
            </div>
            <p class="text-xs text-gray-500 mt-1 ml-8">Everything here is a default: staff can still change any field on the Add Case form.</p>
        </div>

        <div class="p-4 md:p-6 space-y-6">
            <!-- Basics -->
            <div class="bg-gray-50 p-4 rounded-sm">
                <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center"><span class="material-icons text-indigo-600 text-base mr-2">badge</span>Template</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}">Name <span class="text-red-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $template->name) }}" required maxlength="255" class="{{ $input }}" placeholder="e.g. Litigasi Sivil - Plaintif (Tuntutan Hutang)">
                    </div>
                    <div class="flex items-end gap-6">
                        <label class="flex items-center gap-2 text-xs text-gray-700">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template->is_active))> Active (shown in Add Case)
                        </label>
                        <div>
                            <label class="{{ $label }}">Order</label>
                            <input type="number" name="sort_order" min="0" value="{{ old('sort_order', $template->sort_order ?? 0) }}" class="{{ $input }} w-24">
                        </div>
                    </div>
                    <div class="md:col-span-2">
                        <label class="{{ $label }}">Description</label>
                        <input type="text" name="description" value="{{ old('description', $template->description) }}" maxlength="2000" class="{{ $input }}" placeholder="When to use this template">
                    </div>
                </div>
            </div>

            <!-- Case defaults -->
            <div class="bg-gray-50 p-4 rounded-sm">
                <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center"><span class="material-icons text-blue-600 text-base mr-2">gavel</span>Case details</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="{{ $label }}">Section</label>
                        <select name="section_code" x-model="sectionCode" class="{{ $input }}">
                            <option value="">-</option>
                            @foreach($sectionTypes as $s)
                                <option value="{{ $s->code }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Case type</label>
                        @php $ct = old('case_type_code', $template->case_type_code); @endphp
                        <select name="case_type_code" class="{{ $input }}">
                            <option value="">-</option>
                            @foreach($caseTypes as $t)
                                <option value="{{ $t->code }}" @selected($ct === $t->code)>{{ $t->description }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Initiating document</label>
                        <select name="initiating_document" x-model="initiatingDocument" class="{{ $input }}">
                            <option value="">-</option>
                            <template x-for="(name, code) in docs" :key="code">
                                <option :value="code" x-text="name" :selected="code === initiatingDocument"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Court (jurisdiction)</label>
                        @php $jur = old('jurisdiction', $template->jurisdiction); @endphp
                        <select name="jurisdiction" class="{{ $input }}">
                            <option value="">- Not a court matter / choose later -</option>
                            @foreach($jurisdictions as $value => $text)
                                <option value="{{ $value }}" @selected($jur === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Priority</label>
                        @php $prio = old('priority_level', $template->priority_level ?? 'medium'); @endphp
                        <select name="priority_level" class="{{ $input }}">
                            @foreach($priorities as $value => $text)
                                <option value="{{ $value }}" @selected($prio === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Workflow</label>
                        @php $wf = (string) old('workflow_template_id', $template->workflow_template_id); @endphp
                        <select name="workflow_template_id" x-model="workflowId" class="{{ $input }}">
                            <option value="">- Match by section and side -</option>
                            @foreach($workflowTemplates as $w)
                                <option value="{{ $w->id }}" @selected($wf === (string) $w->id)>{{ $w->name }}</option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-gray-500 mt-1">Starts by itself when the case is saved.</p>
                    </div>
                </div>
                <template x-if="wfInfo">
                    <div class="mt-3 border border-gray-200 bg-white rounded-sm p-3">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-medium text-gray-700">
                                <span class="material-icons text-amber-600 align-middle" style="font-size:14px">attach_file</span>
                                <span x-text="wfInfo.attach.length + ' of ' + wfInfo.steps + ' steps need a document attached when marked done'"></span>
                            </p>
                            @if(\App\Helpers\PermissionHelper::hasPermission('manage-firm-settings'))
                                <a :href="wfInfo.url" target="_blank" class="text-[11px] text-blue-600 hover:underline">Edit steps &amp; attachment rules</a>
                            @endif
                        </div>
                        <ul class="mt-2 space-y-0.5" x-show="wfInfo.attach.length">
                            <template x-for="a in wfInfo.attach" :key="a.title">
                                <li class="text-[11px] text-gray-600"><span class="font-medium text-gray-800" x-text="a.title"></span><span x-show="a.hint" x-text="' - ' + a.hint"></span></li>
                            </template>
                        </ul>
                        <p class="text-[11px] text-gray-500 mt-2">Attachment rules belong to the workflow steps (Settings &gt; Template &gt; Workflow Templates), so every case using this workflow follows them.</p>
                    </div>
                </template>
            </div>

            <!-- Side -->
            <div class="bg-gray-50 p-4 rounded-sm">
                <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center"><span class="material-icons text-green-600 text-base mr-2">people</span>Our client</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="md:col-span-2">
                        <label class="{{ $label }}">We act for</label>
                        <div class="flex flex-wrap gap-2">
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-sm text-xs cursor-pointer" :class="clientSide === '' ? 'border-green-600 bg-green-50' : 'border-gray-300 bg-white'">
                                <input type="radio" name="client_side" value="" x-model="clientSide"> Choose on the case
                            </label>
                            <template x-for="side in ['applicant', 'respondent']" :key="side">
                                <label class="flex items-center gap-2 px-3 py-2 border rounded-sm text-xs cursor-pointer" :class="clientSide === side ? 'border-green-600 bg-green-50' : 'border-gray-300 bg-white'">
                                    <input type="radio" name="client_side" :value="side" x-model="clientSide"> <span x-text="sides[side].label"></span>
                                </label>
                            </template>
                        </div>
                    </div>
                    <div>
                        <label class="{{ $label }}">Our client's role</label>
                        <select name="client_role" x-model="clientRole" class="{{ $input }}" :disabled="!clientSide">
                            <option value="">-</option>
                            <template x-for="r in roles" :key="r"><option :value="r" x-text="r" :selected="r === clientRole"></option></template>
                        </select>
                    </div>
                    <div>
                        <label class="flex items-center gap-2 text-xs text-gray-700">
                            <input type="hidden" name="generate_wta" value="0">
                            <input type="checkbox" name="generate_wta" value="1" @checked(old('generate_wta', $template->generate_wta))> Generate Warrant to Act (for our client)
                        </label>
                    </div>
                </div>
            </div>

            <!-- Engagement letter -->
            <div class="bg-gray-50 p-4 rounded-sm">
                <h3 class="text-sm font-semibold text-gray-700 mb-1 flex items-center"><span class="material-icons text-amber-600 text-base mr-2">handshake</span>Engagement letter</h3>
                <p class="text-xs text-gray-500 mb-3 ml-6">Pre-fills the engagement letter on the case page.</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="md:col-span-3">
                        <label class="{{ $label }}">Scope of work</label>
                        <textarea name="engagement_scope" rows="3" maxlength="5000" class="{{ $input }}">{{ old('engagement_scope', $template->engagement_scope) }}</textarea>
                    </div>
                    <div>
                        <label class="{{ $label }}">Fee basis</label>
                        <input type="text" name="fee_basis" value="{{ old('fee_basis', $template->fee_basis) }}" maxlength="255" class="{{ $input }}" placeholder="e.g. Fixed fee / Scale fee">
                    </div>
                    <div>
                        <label class="{{ $label }}">Professional fee (RM)</label>
                        <input type="number" name="professional_fee" step="0.01" min="0" value="{{ old('professional_fee', $template->professional_fee) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Deposit (RM)</label>
                        <input type="number" name="deposit" step="0.01" min="0" value="{{ old('deposit', $template->deposit) }}" class="{{ $input }}">
                    </div>
                </div>
            </div>

            <!-- Checklist -->
            <div class="bg-gray-50 p-4 rounded-sm">
                <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center"><span class="material-icons text-purple-600 text-base mr-2">fact_check</span>Guidance for staff</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}">Documents to collect (one per line)</label>
                        <textarea name="document_checklist" rows="6" maxlength="5000" class="{{ $input }}">{{ old('document_checklist', implode("\n", $template->document_checklist ?? [])) }}</textarea>
                    </div>
                    <div>
                        <label class="{{ $label }}">Notes / instructions</label>
                        <textarea name="instructions" rows="6" maxlength="5000" class="{{ $input }}" placeholder="Deadlines, court to file in, things to check">{{ old('instructions', $template->instructions) }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="px-4 md:px-6 py-4 border-t border-gray-200 flex justify-end gap-2">
            <a href="{{ route('case-template.index') }}" class="px-4 py-2 text-xs text-gray-600 border border-gray-300 rounded-sm hover:bg-gray-50">Cancel</a>
            <button type="submit" class="px-4 py-2 text-xs bg-indigo-600 text-white rounded-sm hover:bg-indigo-700 flex items-center">
                <span class="material-icons text-xs mr-1">save</span>Save template
            </button>
        </div>
    </form>
</div>
@endsection
