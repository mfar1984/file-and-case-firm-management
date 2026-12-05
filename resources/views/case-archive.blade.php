@extends('layouts.app')

@section('breadcrumb')
    Case > Closed Files
@endsection

@section('content')
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-blue-600">inventory_2</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">Closed Files</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">Retention (Bar Council Rule 18.01): litigation and family 6 years, conveyancing and probate 12 years from closing. Change a case's date on the case page, e.g. 12 years for an unenforced judgment.</p>
                </div>
                <form method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Search case no. or title" class="px-3 py-2 border border-gray-300 rounded-sm text-xs w-56 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium flex items-center"><span class="material-icons text-xs mr-1">search</span>Search</button>
                </form>
            </div>
            <div class="flex gap-2 mt-4 ml-8 text-xs">
                <a href="{{ route('case.archive', ['search' => $search ?: null]) }}" class="px-3 py-1 rounded-full border {{ $filter === 'all' ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">All closed ({{ $totalCount }})</a>
                <a href="{{ route('case.archive', ['filter' => 'due', 'search' => $search ?: null]) }}" class="px-3 py-1 rounded-full border {{ $filter === 'due' ? 'bg-red-600 border-red-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">Retention ended ({{ $dueCount }})</a>
            </div>
        </div>

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left">Case</th>
                        <th class="py-3 px-4 text-left">Section</th>
                        <th class="py-3 px-4 text-left">Status</th>
                        <th class="py-3 px-4 text-left">Closed On</th>
                        <th class="py-3 px-4 text-left">Keep Until</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($cases as $case)
                        @php $ended = $case->retention_until && $case->retention_until->lte(today()); @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 text-xs">
                                <a href="{{ route('case.show', $case->id) }}" class="font-medium text-blue-700 hover:underline">{{ $case->case_number }}</a>
                                <div class="text-[11px] text-gray-500 truncate max-w-xs">{{ $case->title }}</div>
                            </td>
                            <td class="py-3 px-4 text-xs">{{ $case->sectionType->name ?? '-' }}</td>
                            <td class="py-3 px-4 text-xs">{{ $case->caseStatus->name ?? '-' }}</td>
                            <td class="py-3 px-4 text-xs">{{ $case->closed_at->format('d M Y') }}</td>
                            <td class="py-3 px-4 text-xs">
                                @if($case->retention_until)
                                    <span class="{{ $ended ? 'text-red-700 font-medium' : 'text-gray-900' }}">{{ $case->retention_until->format('d M Y') }}</span>
                                    <div class="text-[11px] {{ $ended ? 'text-red-600' : 'text-gray-500' }}">
                                        {{ $ended ? 'Retention ended - can be disposed' : today()->diffForHumans($case->retention_until, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]).' left' }}
                                    </div>
                                @else
                                    <span class="text-gray-400">Not set</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-xs text-gray-500">{{ $filter === 'due' ? 'No files have reached the end of their retention period.' : 'No closed files yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $cases->links() }}</div>
        </div>
    </div>
</div>
@endsection
