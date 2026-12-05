@extends('layouts.app')

@section('breadcrumb')
    Template > Workflow Templates
@endsection

@section('content')
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full" x-data="{ modal: null }" @keydown.escape.window="modal = null">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-blue-600">checklist</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">Workflow Templates</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">Checklists by case section and client role, with SLA deadlines. Editing a template does not change cases that already started it.</p>
                </div>
                <button type="button" @click="modal = 'create'" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium flex items-center">
                    <span class="material-icons text-xs mr-1">add</span>New Template
                </button>
            </div>
        </div>

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left">Template</th>
                        <th class="py-3 px-4 text-left">Section</th>
                        <th class="py-3 px-4 text-left">Client's Role</th>
                        <th class="py-3 px-4 text-center">Steps</th>
                        <th class="py-3 px-4 text-left">Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($templates as $template)
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 text-xs">
                                <a href="{{ route('settings.workflow.show', $template) }}" class="font-medium text-blue-700 hover:underline">{{ $template->name }}</a>
                                @if($template->description)<div class="text-[11px] text-gray-500">{{ $template->description }}</div>@endif
                            </td>
                            <td class="py-3 px-4 text-xs">{{ $template->section_code ? ($sections[$template->section_code] ?? $template->section_code) : 'Any section' }}</td>
                            <td class="py-3 px-4 text-xs">{{ $template->client_role ?: '-' }}</td>
                            <td class="py-3 px-4 text-xs text-center">{{ $template->steps_count }}</td>
                            <td class="py-3 px-4 text-xs">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-medium {{ $template->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="py-3 px-4 text-xs">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('settings.workflow.show', $template) }}" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Edit steps"><span class="material-icons text-xs">edit</span></a>
                                    <form method="POST" action="{{ route('settings.workflow.duplicate', $template) }}">
                                        @csrf
                                        <button type="submit" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Copy"><span class="material-icons text-xs">content_copy</span></button>
                                    </form>
                                    <form method="POST" action="{{ route('settings.workflow.destroy', $template) }}" data-confirm="Delete the template &quot;{{ $template->name }}&quot;? Cases that already use it keep their checklist.">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="border border-red-200 bg-white text-red-600 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-red-50" title="Delete"><span class="material-icons text-xs">delete</span></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-xs text-gray-500">No workflow templates yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Working days for SLA deadlines --}}
    <div id="calendar" class="bg-white rounded shadow-md border border-gray-300 mt-6 scroll-mt-4">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-blue-600">event_busy</span>
                <h2 class="text-base font-bold text-gray-800">Working Days &amp; Public Holidays</h2>
            </div>
            <p class="text-xs text-gray-500 mt-1 ml-8">Used for SLA deadlines. A deadline that falls on a weekend or public holiday moves to the next working day; steps set to "working days only" skip them when counting.</p>
        </div>
        @if(! $firmId)
            <p class="p-6 text-xs text-gray-600">Switch to a firm to manage its working days.</p>
        @else
        <div class="p-4 md:p-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <form method="POST" action="{{ route('settings.workflow.weekend') }}">
                @csrf @method('PUT')
                <h3 class="text-xs font-semibold text-gray-700 mb-2">Weekend days</h3>
                <div class="flex flex-wrap gap-3 mb-3">
                    @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'] as $num => $day)
                        <label class="inline-flex items-center text-xs text-gray-700">
                            <input type="checkbox" name="weekend[]" value="{{ $num }}" @checked(in_array($num, $weekend, true)) class="rounded-sm border-gray-300 text-blue-600 mr-1.5">{{ $day }}
                        </label>
                    @endforeach
                </div>
                <p class="text-[11px] text-gray-500 mb-3">Most states: Sat &amp; Sun. Kedah, Kelantan, Terengganu: Fri &amp; Sat.</p>
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium">Save weekend</button>
            </form>

            <div>
                <h3 class="text-xs font-semibold text-gray-700 mb-2">Public holidays ({{ $holidays->count() }})</h3>
                <form method="POST" action="{{ route('settings.workflow.holidays.store') }}" class="flex flex-wrap items-end gap-2 mb-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] text-gray-600 mb-1">Date</label>
                        <input type="date" name="holiday_date" required class="px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="flex-1 min-w-[10rem]">
                        <label class="block text-[11px] text-gray-600 mb-1">Holiday</label>
                        <input type="text" name="name" required maxlength="255" placeholder="e.g. Hari Kebangsaan" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium flex items-center"><span class="material-icons text-xs mr-1">add</span>Add</button>
                </form>
                <div class="border border-gray-200 rounded-sm max-h-72 overflow-y-auto divide-y divide-gray-100">
                    @forelse($holidays as $holiday)
                        <div class="flex items-center justify-between px-3 py-2 text-xs {{ $holiday->holiday_date->lt(today()) ? 'text-gray-400' : 'text-gray-800' }}">
                            <span><span class="font-medium">{{ $holiday->holiday_date->format('D, d M Y') }}</span> &middot; {{ $holiday->name }}</span>
                            <form method="POST" action="{{ route('settings.workflow.holidays.destroy', $holiday) }}" data-confirm="Remove the holiday &quot;{{ $holiday->name }}&quot;?">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:text-red-800" title="Remove"><span class="material-icons">delete</span></button>
                            </form>
                        </div>
                    @empty
                        <p class="px-3 py-4 text-xs text-gray-500 text-center">No public holidays added yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
        @endif
    </div>

    {{-- New template --}}
    <div class="modal-overlay" x-show="modal === 'create'" x-cloak @click.self="modal = null">
        <form method="POST" action="{{ route('settings.workflow.store') }}" class="modal-panel">
            @csrf
            <div class="modal-header">
                <h3 class="modal-title"><span class="material-icons">checklist</span>New workflow template</h3>
                <button type="button" class="modal-close" @click="modal = null" aria-label="Close"><span class="material-icons">close</span></button>
            </div>
            @include('settings.workflow.template-fields', ['template' => null])
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" @click="modal = null">Cancel</button>
                <button type="submit" class="btn btn-primary">Create</button>
            </div>
        </form>
    </div>
</div>
@endsection
