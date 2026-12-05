@extends('layouts.app')

@section('breadcrumb')
    Settings > Template > Case Templates
@endsection

@section('content')
@php $roleConfig = config('legal.party_roles'); @endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    <div class="bg-white rounded shadow-md border border-gray-300">
        @include('partials.template-tabs')
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-indigo-600">content_paste_go</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">Case Templates</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">
                        A template fills in the Add Case form for a common matter: section, case type, initiating document, court, the side we act for and the Warrant to Act.
                        Its workflow starts by itself when the case is saved. Press <strong>Use</strong> to open a new case from a template.
                    </p>
                </div>
                <a href="{{ route('case-template.create') }}" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-sm text-xs font-medium flex items-center whitespace-nowrap">
                    <span class="material-icons text-xs mr-1">add</span>New Template
                </a>
            </div>
        </div>

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left min-w-[18rem]">Template</th>
                        <th class="py-3 px-4 text-left">Section</th>
                        <th class="py-3 px-4 text-left">We act for</th>
                        <th class="py-3 px-4 text-left">Workflow</th>
                        <th class="py-3 px-4 text-center">Cases</th>
                        <th class="py-3 px-4 text-left">Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($templates as $template)
                        @php
                            $sides = $roleConfig[strtoupper((string) $template->section_code)] ?? $roleConfig['default'];
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 text-xs">
                                <a href="{{ route('case-template.edit', $template->id) }}" class="font-medium text-blue-700 hover:underline">{{ $template->name }}</a>
                                @if($template->description)<div class="text-[11px] text-gray-500">{{ $template->description }}</div>@endif
                            </td>
                            <td class="py-3 px-4 text-xs">{{ $template->section_code ? ($sections[$template->section_code] ?? $template->section_code) : '-' }}</td>
                            <td class="py-3 px-4 text-xs">
                                @if($template->client_side)
                                    {{ $sides[$template->client_side]['label'] ?? ucfirst($template->client_side) }}
                                    @if($template->client_role)<div class="text-[11px] text-gray-500">{{ $template->client_role }}</div>@endif
                                @else
                                    -
                                @endif
                            </td>
                            <td class="py-3 px-4 text-xs">{{ $template->workflowTemplate->name ?? 'Matched by section and side' }}</td>
                            <td class="py-3 px-4 text-xs text-center">{{ $template->cases_count }}</td>
                            <td class="py-3 px-4 text-xs">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-medium {{ $template->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="py-3 px-4 text-xs">
                                <div class="flex justify-end gap-1.5">
                                    @if($template->is_active)
                                    <a href="{{ route('case.create', ['template' => $template->id]) }}" class="bg-indigo-600 hover:bg-indigo-700 text-white px-2 py-1 rounded-sm text-xs flex items-center" title="Open a new case from this template">
                                        <span class="material-icons text-xs mr-1">play_arrow</span>Use
                                    </a>
                                    @endif
                                    <a href="{{ route('case-template.edit', $template->id) }}" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Edit"><span class="material-icons text-xs">edit</span></a>
                                    <form method="POST" action="{{ route('case-template.duplicate', $template->id) }}">
                                        @csrf
                                        <button type="submit" class="border border-gray-300 bg-white text-gray-700 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-gray-50" title="Copy"><span class="material-icons text-xs">content_copy</span></button>
                                    </form>
                                    <form method="POST" action="{{ route('case-template.destroy', $template->id) }}" data-confirm="Delete the template &quot;{{ $template->name }}&quot;? Cases opened from it are not affected.">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="border border-red-200 bg-white text-red-600 px-2 py-1 rounded-sm text-xs flex items-center hover:bg-red-50" title="Delete"><span class="material-icons text-xs">delete</span></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-xs text-gray-500">No case templates yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
