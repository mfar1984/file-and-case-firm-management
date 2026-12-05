@extends('layouts.app')

@section('breadcrumb')
    Settings > <a href="{{ route('settings.workflow.index') }}" class="hover:underline">Workflow Templates</a> > {{ $template->name }}
@endsection

@section('content')
@php
    $steps = $template->steps;
    $stepPayload = fn ($s) => [
        'id' => $s->id,
        'stage' => $s->stage,
        'title' => $s->title,
        'description' => $s->description,
        'sla_days' => $s->sla_days,
        'sla_base_step_id' => $s->sla_base_step_id,
        'is_optional' => $s->is_optional,
        'requires_attachment' => $s->requires_attachment,
        'attachment_hint' => $s->attachment_hint,
        'attachment_file_type' => $s->attachment_file_type,
        'sla_working_days' => $s->sla_working_days,
        'url' => route('settings.workflow.steps.update', [$template, $s]),
    ];
@endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full"
     x-data="{ modal: null, step: {}, open(mode, step = {}) { this.step = step; this.modal = mode; } }"
     @keydown.escape.window="modal = null">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200 flex flex-col md:flex-row md:justify-between md:items-start gap-4">
            <div>
                <div class="flex items-center">
                    <span class="material-icons mr-2 text-blue-600">checklist</span>
                    <h1 class="text-lg md:text-xl font-bold text-gray-800">{{ $template->name }}</h1>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-8">Changes apply to cases that start this workflow from now on.</p>
            </div>
            <a href="{{ route('settings.workflow.index') }}" class="border border-gray-300 bg-white text-gray-700 px-4 py-2 rounded-sm text-xs font-medium flex items-center hover:bg-gray-50">
                <span class="material-icons text-xs mr-1">arrow_back</span>Back
            </a>
        </div>

        {{-- Template details --}}
        <form method="POST" action="{{ route('settings.workflow.update', $template) }}" class="p-4 md:p-6 border-b border-gray-200">
            @csrf @method('PUT')
            <div class="max-w-2xl">
                @include('settings.workflow.template-fields', ['template' => $template])
                <div class="flex items-center justify-between mt-4">
                    <label class="inline-flex items-center text-xs text-gray-700">
                        <input type="checkbox" name="is_active" value="1" @checked($template->is_active) class="rounded-sm border-gray-300 text-blue-600 mr-2">
                        Active (can be chosen on cases)
                    </label>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium">Save details</button>
                </div>
            </div>
        </form>

        {{-- Steps --}}
        <div id="steps" class="p-4 md:p-6 scroll-mt-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold text-gray-800">Steps ({{ $steps->count() }})</h2>
                <button type="button" @click="open('add', { sla_base_step_id: '', is_optional: false, requires_attachment: false, attachment_file_type: '' })" class="bg-blue-600 hover:bg-blue-700 text-white px-3 py-1 rounded-sm text-xs font-medium flex items-center">
                    <span class="material-icons text-xs mr-1">add</span>Add Step
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full border border-gray-200">
                    <thead>
                        <tr class="bg-primary-light text-white uppercase text-xs">
                            <th class="py-2 px-3 text-left w-10">#</th>
                            <th class="py-2 px-3 text-left">Stage</th>
                            <th class="py-2 px-3 text-left">Step</th>
                            <th class="py-2 px-3 text-left">SLA</th>
                            <th class="py-2 px-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($steps as $i => $s)
                            <tr class="hover:bg-gray-50 align-top">
                                <td class="py-2 px-3 text-xs text-gray-500">{{ $i + 1 }}</td>
                                <td class="py-2 px-3 text-xs text-gray-700 whitespace-nowrap">{{ $s->stage ?: '-' }}</td>
                                <td class="py-2 px-3 text-xs">
                                    <span class="font-medium text-gray-900">{{ $s->title }}</span>
                                    @if($s->is_optional)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded-sm bg-gray-100 text-gray-600">Optional</span>@endif
                                    @if($s->requires_attachment)<span class="ml-1 inline-flex items-center text-[10px] px-1.5 py-0.5 rounded-sm bg-amber-100 text-amber-800" title="A document must be attached to mark this step done"><span class="material-icons" style="font-size:11px">attach_file</span>Attachment required</span>@endif
                                    @if($s->description)<div class="text-[11px] text-gray-500">{{ $s->description }}</div>@endif
                                    @if($s->requires_attachment && $s->attachment_hint)<div class="text-[11px] text-amber-700">Attach: {{ $s->attachment_hint }}@if($s->attachment_file_type) ({{ $fileTypes[$s->attachment_file_type] ?? $s->attachment_file_type }})@endif</div>@endif
                                </td>
                                <td class="py-2 px-3 text-xs text-gray-700">
                                    @if($s->sla_days !== null)
                                        <span class="font-medium">{{ $s->sla_days }} {{ $s->sla_working_days ? 'working days' : 'days' }}</span>
                                        <div class="text-[11px] text-gray-500">after {{ $s->baseStep->title ?? 'workflow start' }}</div>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-xs">
                                    <div class="flex justify-end gap-1.5">
                                        <form method="POST" action="{{ route('settings.workflow.steps.move', [$template, $s]) }}">
                                            @csrf <input type="hidden" name="direction" value="up">
                                            <button type="submit" @disabled($loop->first) class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50 disabled:opacity-40" title="Move up"><span class="material-icons text-xs">arrow_upward</span></button>
                                        </form>
                                        <form method="POST" action="{{ route('settings.workflow.steps.move', [$template, $s]) }}">
                                            @csrf <input type="hidden" name="direction" value="down">
                                            <button type="submit" @disabled($loop->last) class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50 disabled:opacity-40" title="Move down"><span class="material-icons text-xs">arrow_downward</span></button>
                                        </form>
                                        <button type="button" @click='open("edit", @json($stepPayload($s)))' class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Edit"><span class="material-icons text-xs">edit</span></button>
                                        <form method="POST" action="{{ route('settings.workflow.steps.destroy', [$template, $s]) }}" data-confirm="Delete the step &quot;{{ $s->title }}&quot;?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="border border-red-200 bg-white text-red-600 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-red-50" title="Delete"><span class="material-icons text-xs">delete</span></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-xs text-gray-500">No steps yet. Add the first one.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Add / edit step (one form, action switches) --}}
    <div class="modal-overlay" x-show="modal === 'add' || modal === 'edit'" x-cloak @click.self="modal = null">
        <form method="POST" :action="modal === 'edit' ? step.url : @js(route('settings.workflow.steps.store', $template))" class="modal-panel max-w-lg">
            @csrf
            <template x-if="modal === 'edit'"><input type="hidden" name="_method" value="PUT"></template>
            <div class="modal-header">
                <h3 class="modal-title"><span class="material-icons">add_task</span><span x-text="modal === 'edit' ? 'Edit step' : 'Add step'"></span></h3>
                <button type="button" class="modal-close" @click="modal = null" aria-label="Close"><span class="material-icons">close</span></button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Stage</label>
                    <input type="text" name="stage" :value="step.stage || ''" list="template-stages" maxlength="150" placeholder="e.g. Pra-Tindakan" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <datalist id="template-stages">
                        @foreach($steps->pluck('stage')->filter()->unique() as $stage)<option value="{{ $stage }}">@endforeach
                    </datalist>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Step *</label>
                    <input type="text" name="title" :value="step.title || ''" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Guidance</label>
                    <textarea name="description" rows="2" :value="step.description || ''" maxlength="2000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">SLA (days)</label>
                        <input type="number" name="sla_days" min="0" max="3650" :value="step.sla_days ?? ''" placeholder="None" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Counted from</label>
                        <select name="sla_base_step_id" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="" :selected="!step.sla_base_step_id">Workflow start date</option>
                            @foreach($steps as $s)
                                <option value="{{ $s->id }}" :selected="step.sla_base_step_id == {{ $s->id }}" x-show="step.id != {{ $s->id }}">Completion of: {{ \Illuminate\Support\Str::limit($s->title, 60) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label class="inline-flex items-center text-xs text-gray-700">
                    <input type="checkbox" name="sla_working_days" value="1" :checked="step.sla_working_days" class="rounded-sm border-gray-300 text-blue-600 mr-2">
                    Count working days only (skip weekends and public holidays)
                </label>
                <p class="text-[11px] text-gray-500">Due date = start date, or the date the chosen step is marked done, plus the SLA days. A due date on a weekend or public holiday moves to the next working day (set them in <a href="{{ route('settings.global') }}#working-days" target="_blank" class="text-blue-600 hover:underline">Global Config</a>). Leave SLA empty for steps without a deadline.</p>
                <label class="inline-flex items-center text-xs text-gray-700">
                    <input type="checkbox" name="is_optional" value="1" :checked="step.is_optional" class="rounded-sm border-gray-300 text-blue-600 mr-2">
                    Optional (only applies to some cases)
                </label>
                <div class="border border-gray-200 rounded-sm p-3 bg-gray-50" x-data="{ get req() { return !!step.requires_attachment } }">
                    <label class="inline-flex items-center text-xs text-gray-700 font-medium">
                        <input type="checkbox" name="requires_attachment" value="1" :checked="step.requires_attachment" @change="step.requires_attachment = $event.target.checked" class="rounded-sm border-gray-300 text-blue-600 mr-2">
                        Requires attachment (a document must be uploaded to mark this step done)
                    </label>
                    <div class="grid grid-cols-3 gap-3 mt-2" x-show="req" x-cloak>
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-700 mb-1">What to attach</label>
                            <input type="text" name="attachment_hint" :disabled="!req" :value="step.attachment_hint || ''" maxlength="255" placeholder="e.g. Copy of the LOD sent + proof of delivery" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">File type</label>
                            <select name="attachment_file_type" :disabled="!req" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="" :selected="!step.attachment_file_type">Choose when uploading</option>
                                @foreach($fileTypes as $code => $label)
                                    <option value="{{ $code }}" :selected="step.attachment_file_type === @js($code)">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <p class="text-[11px] text-gray-500 mt-1">The file is saved with the case files (File Management) and linked to this step. Any step can still take attachments when this is off.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" @click="modal = null">Cancel</button>
                <button type="submit" class="btn btn-primary" x-text="modal === 'edit' ? 'Save' : 'Add step'"></button>
            </div>
        </form>
    </div>
</div>
@endsection
