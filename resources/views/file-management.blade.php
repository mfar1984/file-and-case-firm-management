@extends('layouts.app')

@section('breadcrumb')
    File Management
@endsection

@section('content')
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    @if(session('success'))
        <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-3 py-2 rounded text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-3 py-2 rounded text-sm">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-3 py-2 rounded text-sm">
            <ul class="list-disc list-inside">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    
    <!-- File List Section -->
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-center">
                <div class="mb-4 md:mb-0">
                    <h2 class="text-lg font-bold text-gray-800 text-[13px]">Case Files</h2>
                    <p class="text-xs text-gray-500 mt-1">Manage and track all case-related files</p>
                </div>
                
                <!-- Upload Files Button -->
                @can('upload-files')
                <button @click="$dispatch('open-modal', 'file-management')" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md text-xs font-medium flex items-center">
                    <span class="material-icons text-xs mr-2">cloud_upload</span>
                    Upload Files
                </button>
                @endcan
            </div>
        </div>
        

        
        <!-- Desktop Table View -->
        <div class="hidden md:block p-6">
            <!-- Controls Above Table -->
            <div class="flex justify-between items-center mb-2">
                <!-- Left: Show Entries -->
                <div class="flex items-center gap-2">
                    <label for="perPage" class="text-xs text-gray-700">Show:</label>
                    <select id="perPage" onchange="changePerPage()" class="custom-select border border-gray-300 rounded pl-4 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="10">10</option>
                        <option value="25" selected>25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                    <span class="text-xs text-gray-700">entries</span>
                </div>

                <!-- Right: Search and Filters -->
                <div class="flex gap-2 items-center">
                    <input type="text" id="searchFilter" placeholder="Search files..."
                           onkeyup="filterFiles()"
                           class="border border-gray-300 rounded px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white w-64">

                    <select id="typeFilter" onchange="filterFiles()" class="custom-select border border-gray-300 rounded pl-4 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">All Types</option>
                        <option value="pdf">PDF</option>
                        <option value="doc">Document</option>
                        <option value="image">Image</option>
                        <option value="excel">Excel</option>
                    </select>

                    <button onclick="filterFiles()" class="px-3 py-2 bg-blue-500 text-white rounded text-xs hover:bg-blue-600 transition-colors">
                        🔍 Search
                    </button>

                    <button onclick="resetFilters()" class="px-3 py-2 bg-gray-500 text-white rounded text-xs hover:bg-gray-600 transition-colors">
                        🔄 Reset
                    </button>
                </div>
            </div>
            <!-- Filter Section - Above table, right aligned -->
            <div class="flex justify-end mb-4">
                <form method="GET" class="flex space-x-2">
                    <select name="case_ref" class="px-3 py-1 border border-gray-300 rounded text-xs">
                        <option value="">All Cases</option>
                        @foreach($cases as $case)
                            <option value="{{ $case }}" {{ request('case_ref') == $case ? 'selected' : '' }}>{{ $case }}</option>
                        @endforeach
                    </select>
                    <select name="file_type" class="px-3 py-1 border border-gray-300 rounded text-xs">
                        <option value="">All Types</option>
                        @foreach($fileTypes as $type)
                            <option value="{{ $type->id }}" {{ request('file_type') == $type->id ? 'selected' : '' }}>{{ $type->description }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-3 py-1 bg-blue-600 text-white rounded text-xs">Filter</button>
                </form>
            </div>
            
            @if($files->count() > 0)
                <div class="overflow-visible border border-gray-200 rounded">
                    <table class="min-w-full border-collapse">
                        <thead>
                            <tr class="bg-primary-light text-white uppercase text-xs">
                                <th class="py-3 px-4 text-left rounded-tl">File Name</th>
                                <th class="py-3 px-4 text-left">Case Ref</th>
                                <th class="py-3 px-4 text-left">File Type</th>
                                <th class="py-3 px-4 text-left">Size</th>
                                <th class="py-3 px-4 text-left">Upload Date</th>
                                <th class="py-3 px-4 text-left">Status</th>
                                <th class="py-3 px-4 text-center rounded-tr">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($files as $file)
                                <tr class="hover:bg-gray-50">
                                    <td class="py-1 px-4 text-[11px] font-medium">
                                        <div class="flex items-center">
                                            <span class="material-icons {{ $file->file_icon_color }} text-sm mr-2">{{ $file->file_icon }}</span>
                                            {{ $file->file_name }}
                                            @if($file->version > 1)<span class="ml-1 inline-block px-1.5 py-0.5 bg-indigo-100 text-indigo-700 text-[10px] font-semibold" style="border-radius: 2px">v{{ $file->version }}</span>@endif
                                            @if($file->shared_with_client && \App\Support\ClientPortal::restrictedCaseIds() === null)<span class="ml-1 inline-block px-1.5 py-0.5 bg-green-100 text-green-700 text-[10px] font-semibold" style="border-radius: 2px">Shared with client</span>@endif
                                        </div>
                                    </td>
                                    <td class="py-1 px-4 text-[11px]">{{ $file->case_ref }}</td>
                                    <td class="py-1 px-4 text-[11px]">
                                        <span class="inline-block {{ $file->file_type_badge_color }} px-1.5 py-0.5 rounded-full text-[10px]">
                                            {{ $file->fileType ? $file->fileType->description : 'Unknown' }}
                                        </span>
                                    </td>
                                    <td class="py-1 px-4 text-[11px]">{{ $file->formatted_size }}</td>
                                    <td class="py-1 px-4 text-[11px]">{{ $file->created_at->format('d/m/Y') }}</td>
                                    <td class="py-1 px-4 text-[11px]">
                                        <span class="inline-block {{ $file->status_badge_color }} px-1.5 py-0.5 rounded-full text-[10px]">
                                            {{ $file->status }}
                                        </span>
                                        @if($file->is_overdue)
                                            <span class="ml-1 text-red-500 text-[10px]">⚠️ Overdue</span>
                                        @endif
                                    </td>
                                    <td class="py-1 px-4">
                                        <div class="flex justify-center space-x-1 items-center">
                                            @can('download-files')
                                            <a href="{{ route('file-management.download', $file->id) }}" class="p-0.5 text-blue-600 hover:text-blue-700" title="Download">
                                                <span class="material-icons text-base">download</span>
                                            </a>
                                            @endcan
                                            <button type="button" x-data @click="$dispatch('file-versions', { mode: 'history', id: {{ $file->id }}, name: @js($file->file_name) })" class="p-0.5 text-indigo-600 hover:text-indigo-700" title="Version history">
                                                <span class="material-icons text-base">history</span>
                                            </button>
                                            @can('upload-files')
                                                <button type="button" x-data @click="$dispatch('file-versions', { mode: 'upload', id: {{ $file->id }}, name: @js($file->file_name) })" class="p-0.5 text-amber-600 hover:text-amber-700" title="Upload new version">
                                                    <span class="material-icons text-base">upload_file</span>
                                                </button>
                                            @endcan
                                            @can('checkout-files')
                                            <button onclick="openStatusModal({{ $file->id }}, @js($file->status), @js($file->taken_by), @js($file->purpose), @js($file->expected_return?->format('Y-m-d')), @js($file->rack_location))" class="p-0.5 text-purple-600 hover:text-purple-700" title="Change Status">
                                                <span class="material-icons text-base">swap_horiz</span>
                                            </button>
                                            @endcan
                                            @can('upload-files')
                                                <form action="{{ route('file-management.share', $file->id) }}" method="POST" class="inline"
                                                      data-confirm="{{ $file->shared_with_client ? 'Stop showing this document to the client in the client portal?' : 'Show this document (all versions) to the client in the client portal?' }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="shared_with_client" value="{{ $file->shared_with_client ? 0 : 1 }}">
                                                    <button type="submit" class="p-0.5 {{ $file->shared_with_client ? 'text-green-600 hover:text-green-700' : 'text-gray-400 hover:text-gray-600' }}" title="{{ $file->shared_with_client ? 'Shared with client: click to stop sharing' : 'Share with client (client portal)' }}">
                                                        <span class="material-icons text-base">{{ $file->shared_with_client ? 'person' : 'person_off' }}</span>
                                                    </button>
                                                </form>
                                            @endcan
                                            <a href="{{ route('file-management.view', hash('sha256', $file->id . '|' . $file->file_path . '|' . config('app.key'))) }}" target="_blank" class="p-0.5 text-blue-600 hover:text-blue-700" title="View">
                                                <span class="material-icons text-base">visibility</span>
                                            </a>
                                            @can('delete-files')
                                            <form action="{{ route('file-management.destroy', $file->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this file?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="p-0.5 text-red-600 hover:text-red-700" title="Delete">
                                                    <span class="material-icons text-base">delete</span>
                                                </button>
                                            </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-center py-8">
                    <span class="material-icons text-gray-400 text-4xl mb-2">folder</span>
                    <p class="text-sm text-gray-500">No files available</p>
                    <p class="text-xs text-gray-400">Upload files to manage case documents</p>
                </div>
            @endif
        </div>

        <!-- Pagination Section -->
        <div class="p-6">
            <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4">
                <!-- Left: Page Info -->
                <div class="text-xs text-gray-600">
                    <span id="pageInfo">Showing 1 to 25 of 100 records</span>
                </div>

                <!-- Right on Desktop, Center on Mobile: Pagination -->
                <div class="flex items-center justify-center md:justify-end gap-1">
                    <button id="prevBtn" onclick="firstPage()"
                            style="border-radius: 50% !important;"
                            class="w-8 h-8 flex items-center justify-center text-xs text-gray-600 hover:text-blue-600 hover:bg-blue-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                        &laquo;
                    </button>

                    <button id="prevSingleBtn" onclick="previousPage()"
                            style="border-radius: 50% !important;"
                            class="w-8 h-8 flex items-center justify-center text-xs text-gray-600 hover:text-blue-600 hover:bg-blue-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                        &lsaquo;
                    </button>

                    <div id="pageNumbers" class="flex items-center gap-1 mx-2">
                        <!-- Page numbers will be populated here -->
                    </div>

                    <button id="nextSingleBtn" onclick="nextPage()"
                            style="border-radius: 50% !important;"
                            class="w-8 h-8 flex items-center justify-center text-xs text-gray-600 hover:text-blue-600 hover:bg-blue-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                        &rsaquo;
                    </button>

                    <button id="nextBtn" onclick="lastPage()"
                            style="border-radius: 50% !important;"
                            class="w-8 h-8 flex items-center justify-center text-xs text-gray-600 hover:text-blue-600 hover:bg-blue-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                        &raquo;
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile Card View -->
        <div class="md:hidden p-4 space-y-4">
            <!-- Filter Section for Mobile - Above cards -->
            <div class="border-b border-gray-200 pb-4">
                <form method="GET" class="flex flex-col space-y-2">
                    <select name="case_ref" class="px-3 py-1 border border-gray-300 rounded text-xs">
                        <option value="">All Cases</option>
                        @foreach($cases as $case)
                            <option value="{{ $case }}" {{ request('case_ref') == $case ? 'selected' : '' }}>{{ $case }}</option>
                        @endforeach
                    </select>
                    <select name="file_type" class="px-3 py-1 border border-gray-300 rounded text-xs">
                        <option value="">All Types</option>
                        @foreach($fileTypes as $type)
                            <option value="{{ $type->id }}" {{ request('file_type') == $type->id ? 'selected' : '' }}>{{ $type->description }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-3 py-1 bg-blue-600 text-white rounded text-xs">Filter</button>
                </form>
            </div>
            
            @if($files->count() > 0)
                @foreach($files as $file)
                    <div class="bg-white border border-gray-200 rounded-lg p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="material-icons {{ $file->file_icon_color }} text-lg">{{ $file->file_icon }}</span>
                                <div>
                                    <span class="text-sm font-medium text-gray-800">{{ $file->file_name }}</span>
                                    @if($file->version > 1)<span class="ml-1 inline-block px-1.5 py-0.5 bg-indigo-100 text-indigo-700 text-[10px] font-semibold" style="border-radius: 2px">v{{ $file->version }}</span>@endif
                                    @if($file->shared_with_client && \App\Support\ClientPortal::restrictedCaseIds() === null)<span class="ml-1 inline-block px-1.5 py-0.5 bg-green-100 text-green-700 text-[10px] font-semibold" style="border-radius: 2px">Shared with client</span>@endif
                                    <div class="flex items-center space-x-2 mt-1">
                                        <span class="inline-block {{ $file->file_type_badge_color }} px-2 py-1 rounded-full text-xs">
                                            {{ $file->fileType ? $file->fileType->description : 'Unknown' }}
                                        </span>
                                        <span class="inline-block {{ $file->status_badge_color }} px-2 py-1 rounded-full text-xs">
                                            {{ $file->status }}
                                        </span>
                                        @if($file->is_overdue)
                                            <span class="text-red-500 text-xs">⚠️ Overdue</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="flex space-x-2">
                                @can('download-files')
                                <a href="{{ route('file-management.download', $file->id) }}" class="p-2 bg-blue-50 rounded hover:bg-blue-100 border border-blue-100">
                                    <span class="material-icons text-blue-600 text-sm">download</span>
                                </a>
                                @endcan
                                @can('checkout-files')
                                <button onclick="openStatusModal({{ $file->id }}, @js($file->status), @js($file->taken_by), @js($file->purpose), @js($file->expected_return?->format('Y-m-d')), @js($file->rack_location))" class="p-2 bg-purple-50 rounded hover:bg-purple-100 border border-purple-100">
                                    <span class="material-icons text-purple-600 text-sm">swap_horiz</span>
                                </button>
                                @endcan
                                <a href="{{ route('file-management.view', hash('sha256', $file->id . '|' . $file->file_path . '|' . config('app.key'))) }}" target="_blank" class="p-2 bg-blue-50 rounded hover:bg-blue-100 border border-blue-100">
                                    <span class="material-icons text-blue-600 text-sm">visibility</span>
                                </a>
                                @can('delete-files')
                                <form action="{{ route('file-management.destroy', $file->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this file?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="p-2 bg-red-50 rounded hover:bg-red-100 border border-red-100">
                                        <span class="material-icons text-red-600 text-sm">delete</span>
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </div>
                        <div class="space-y-2">
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-600">Case Ref:</span>
                                <span class="text-xs text-gray-800">{{ $file->case_ref }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-600">Size:</span>
                                <span class="text-xs text-gray-800">{{ $file->formatted_size }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-600">Upload Date:</span>
                                <span class="text-xs text-gray-800">{{ $file->created_at->format('d/m/Y') }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            @else
                <div class="text-center py-8">
                    <span class="material-icons text-gray-400 text-4xl mb-2">folder</span>
                    <p class="text-sm text-gray-500">No files available</p>
                    <p class="text-xs text-gray-400">Upload files to manage case documents</p>
                </div>
            @endif
        </div>
    </div>
</div>

<style>
.custom-select {
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
    background-position: right 8px center;
    background-repeat: no-repeat;
    background-size: 16px 16px;
    padding-right: 32px;
    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;
}
</style>

<script>
// Pagination variables
let currentPage = 1;
let perPage = 25;
let allFiles = [];
let filteredFiles = [];

// Initialize pagination
function initializePagination() {
    const fileRows = document.querySelectorAll('tbody tr');
    allFiles = Array.from(fileRows).map((row, index) => ({
        id: index,
        element: row,
        searchText: row.textContent.toLowerCase()
    }));

    filteredFiles = [...allFiles];
    displayFiles();
    updatePagination();
}

function displayFiles() {
    const startIndex = (currentPage - 1) * perPage;
    const endIndex = startIndex + perPage;

    allFiles.forEach(file => {
        if (file.element) file.element.style.display = 'none';
    });

    const filesToShow = filteredFiles.slice(startIndex, endIndex);
    filesToShow.forEach(file => {
        if (file.element) file.element.style.display = '';
    });
}

function updatePagination() {
    const totalItems = filteredFiles.length;
    const totalPages = Math.ceil(totalItems / perPage);
    const startItem = totalItems === 0 ? 0 : (currentPage - 1) * perPage + 1;
    const endItem = Math.min(currentPage * perPage, totalItems);

    if (document.getElementById('pageInfo')) {
        document.getElementById('pageInfo').textContent = `Showing ${startItem} to ${endItem} of ${totalItems} records`;
    }

    const prevBtn = document.getElementById('prevBtn');
    const nextBtn = document.getElementById('nextBtn');
    const prevSingleBtn = document.getElementById('prevSingleBtn');
    const nextSingleBtn = document.getElementById('nextSingleBtn');

    if (prevBtn) prevBtn.disabled = currentPage === 1;
    if (prevSingleBtn) prevSingleBtn.disabled = currentPage === 1;
    if (nextBtn) nextBtn.disabled = currentPage === totalPages || totalPages === 0;
    if (nextSingleBtn) nextSingleBtn.disabled = currentPage === totalPages || totalPages === 0;

    updatePageNumbers(totalPages);
}

function updatePageNumbers(totalPages) {
    const pageNumbersContainer = document.getElementById('pageNumbers');
    if (!pageNumbersContainer) return;
    pageNumbersContainer.innerHTML = '';

    if (totalPages <= 1) return;

    let pageHtml = '';
    
    if (totalPages <= 7) {
        for (let i = 1; i <= totalPages; i++) {
            const isActive = i === currentPage;
            pageHtml += `
                <button onclick="goToPage(${i})"
                        style="border-radius: 50% !important; width: 32px !important; height: 32px !important; min-width: 32px !important;"
                        class="flex items-center justify-center text-xs transition-colors rounded-full ${isActive ? 'bg-blue-500 text-white' : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50'}">
                    ${i}
                </button>
            `;
        }
    } else {
        for (let i = 1; i <= 2; i++) {
            const isActive = i === currentPage;
            pageHtml += `
                <button onclick="goToPage(${i})"
                        style="border-radius: 50% !important; width: 32px !important; height: 32px !important; min-width: 32px !important;"
                        class="flex items-center justify-center text-xs transition-colors rounded-full ${isActive ? 'bg-blue-500 text-white' : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50'}">
                    ${i}
                </button>
            `;
        }
        
        if (currentPage > 4) {
            pageHtml += '<span style="width: 32px; height: 32px; border-radius: 50%;" class="flex items-center justify-center text-xs text-gray-400">...</span>';
        }
        
        const startMiddle = Math.max(3, currentPage - 1);
        const endMiddle = Math.min(totalPages - 2, currentPage + 1);
        for (let i = startMiddle; i <= endMiddle; i++) {
            if (i > 2 && i < totalPages - 1) {
                const isActive = i === currentPage;
                pageHtml += `
                    <button onclick="goToPage(${i})"
                            style="border-radius: 50% !important; width: 32px !important; height: 32px !important; min-width: 32px !important;"
                            class="flex items-center justify-center text-xs transition-colors rounded-full ${isActive ? 'bg-blue-500 text-white' : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50'}">
                        ${i}
                    </button>
                `;
            }
        }
        
        if (currentPage < totalPages - 3) {
            pageHtml += '<span style="width: 32px; height: 32px; border-radius: 50%;" class="flex items-center justify-center text-xs text-gray-400">...</span>';
        }
        
        for (let i = totalPages - 1; i <= totalPages; i++) {
            const isActive = i === currentPage;
            pageHtml += `
                <button onclick="goToPage(${i})"
                        style="border-radius: 50% !important; width: 32px !important; height: 32px !important; min-width: 32px !important;"
                        class="flex items-center justify-center text-xs transition-colors rounded-full ${isActive ? 'bg-blue-500 text-white' : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50'}">
                    ${i}
                </button>
            `;
        }
    }
    
    pageNumbersContainer.innerHTML = pageHtml;
}

function changePerPage() {
    const newPerPage = parseInt(document.getElementById('perPage')?.value || 25);

    if (document.getElementById('perPage')) document.getElementById('perPage').value = newPerPage;

    perPage = newPerPage;
    currentPage = 1;
    displayFiles();
    updatePagination();
}

function filterFiles() {
    const searchTerm = (document.getElementById('searchFilter')?.value || '').toLowerCase();
    const typeFilter = (document.getElementById('typeFilter')?.value || '');

    filteredFiles = allFiles.filter(file => {
        const matchesSearch = searchTerm === '' || file.searchText.includes(searchTerm);
        const matchesType = typeFilter === '' || file.searchText.includes(typeFilter.toLowerCase());

        return matchesSearch && matchesType;
    });

    currentPage = 1;
    displayFiles();
    updatePagination();
}

function resetFilters() {
    if (document.getElementById('searchFilter')) document.getElementById('searchFilter').value = '';
    if (document.getElementById('typeFilter')) document.getElementById('typeFilter').value = '';

    filteredFiles = [...allFiles];
    currentPage = 1;
    displayFiles();
    updatePagination();
}

function previousPage() {
    if (currentPage > 1) {
        currentPage--;
        displayFiles();
        updatePagination();
    }
}

function nextPage() {
    const totalPages = Math.ceil(filteredFiles.length / perPage);
    if (currentPage < totalPages) {
        currentPage++;
        displayFiles();
        updatePagination();
    }
}

function firstPage() {
    currentPage = 1;
    displayFiles();
    updatePagination();
}

function lastPage() {
    const totalPages = Math.ceil(filteredFiles.length / perPage);
    currentPage = totalPages;
    displayFiles();
    updatePagination();
}

function goToPage(page) {
    currentPage = page;
    displayFiles();
    updatePagination();
}

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    initializePagination();
});
</script>

@include('partials.file-versions-modal')

<!-- File Management Modal -->
<div x-data="{
    open: false,
    searchCase: '',
    selectedCase: '',
    showCaseDropdown: false,
    cases: {{ json_encode($cases) }}
}" 
     @open-modal.window="if ($event.detail === 'file-management') open = true"
     @close-modal.window="open = false"
     x-show="open" 
     x-cloak
     class="modal-overlay" 
     style="display: none;">
    <div class="contents">
        <div class="hidden" aria-hidden="true">
            <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
        </div>
        
        <div class="modal-panel max-w-4xl">
            <div class="">
                <div class="">
                    <div class="hidden">
                        <span class="material-icons text-blue-600 text-xs">folder</span>
                    </div>
                    <div class="">
                        <div class="modal-header"><h3 class="modal-title">Upload New Files</h3><button type="button" class="modal-close" @click="open = false" aria-label="Close"><span class="material-icons">close</span></button></div>
                        
                        <!-- File Upload Form -->
                        <form action="{{ route('file-management.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                            @csrf
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Case Selection with Search -->
                                <div class="relative">
                                    <label class="block text-xs font-medium text-gray-700 mb-2">Select Case</label>
                                    <div class="relative">
                                        <input type="hidden" name="case_ref" x-model="selectedCase" required>
                                        <input type="text" 
                                               x-model="searchCase" 
                                               @click="showCaseDropdown = true"
                                               @click.away="showCaseDropdown = false"
                                               placeholder="Search case number..."
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"
                                               readonly>
                                        <div class="absolute inset-y-0 right-0 flex items-center pr-2">
                                            <span class="material-icons text-gray-400 text-sm">search</span>
                                        </div>
                                        
                                        <!-- Dropdown with Search Results -->
                                        <div x-show="showCaseDropdown" 
                                             x-transition
                                             class="absolute z-50 w-full mt-1 bg-white border border-gray-300 rounded-md shadow-lg max-h-60 overflow-y-auto">
                                            <div class="p-2 border-b border-gray-200">
                                                <input type="text" 
                                                       x-model="searchCase" 
                                                       placeholder="Type to search cases..."
                                                       class="w-full px-2 py-1 text-xs border border-gray-300 rounded focus:outline-none focus:ring-1 focus:ring-blue-500"
                                                       @click.stop>
                                            </div>
                                            <div class="max-h-48 overflow-y-auto">
                                                <template x-for="caseItem in cases.filter(c => c.toLowerCase().includes(searchCase.toLowerCase()))" :key="caseItem">
                                                    <div @click="selectedCase = caseItem; searchCase = caseItem; showCaseDropdown = false" 
                                                         class="px-3 py-2 text-xs hover:bg-blue-50 cursor-pointer border-b border-gray-100 last:border-b-0"
                                                         :class="{ 'bg-blue-100': selectedCase === caseItem }">
                                                        <span x-text="caseItem"></span>
                                                        <span x-show="selectedCase === caseItem" class="float-right text-blue-600">✓</span>
                                                    </div>
                                                </template>
                                                <div x-show="cases.filter(c => c.toLowerCase().includes(searchCase.toLowerCase())).length === 0" 
                                                     class="px-3 py-2 text-xs text-gray-500 text-center">
                                                    No cases found
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- File Type -->
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-2">File Type</label>
                                    <select name="file_type" class="w-full px-3 py-2 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                                        <option value="">Select file type...</option>
                                        @foreach($fileTypes as $type)
                                            <option value="{{ $type->id }}" {{ old('file_type') == $type->id ? 'selected' : '' }}>{{ $type->description }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            
                            <!-- File Upload -->
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-2">Upload Files</label>
                                <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center hover:border-blue-400 transition-colors">
                                    <span class="material-icons text-gray-400 text-3xl mb-2">cloud_upload</span>
                                    <p class="text-xs text-gray-600 mb-2">Drag and drop files here, or click to browse</p>
                                    <p class="text-xs text-gray-500">Supports: PDF, DOC, DOCX, JPG, PNG, ZIP, RAR (Max 10MB each)</p>
                                    <input type="file" name="files[]" multiple class="hidden" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.zip,.rar" id="modalFileInput">
                                    <button type="button" onclick="document.getElementById('modalFileInput').click()" class="mt-3 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md text-xs font-medium">
                                        Choose Files
                                    </button>
                                    <div id="modalSelectedFiles" class="mt-3 text-xs text-gray-600"></div>
                                </div>
                            </div>
                            
                            <!-- Description -->
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-2">Description</label>
                                <textarea name="description" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Enter file description...">{{ old('description') }}</textarea>
                            </div>

                            <label class="flex items-start gap-2 text-xs text-gray-700">
                                <input type="checkbox" name="shared_with_client" value="1" @checked(old('shared_with_client')) class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                <span>Share with client <span class="block text-[11px] text-gray-500">Clients with portal access will see these files on their case. Leave unticked for internal documents.</span></span>
                            </label>
                            
                            <div class="modal-footer">
                                <button @click="open = false" type="button" class="btn btn-secondary">
                                    Cancel
                                </button>
                                <button type="submit" class="btn btn-primary">
                                    Upload Files
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- File Status Modal -->
<div class="hidden modal-overlay" id="statusModal">
    <div class="contents">
        <div class="modal-panel ">
            <div class="modal-header"><h3 class="modal-title">Change File Status</h3><button type="button" class="modal-close" onclick="closeStatusModal()" aria-label="Close"><span class="material-icons">close</span></button></div>
            <form id="statusForm" method="POST">
                @csrf
                @method('PATCH')
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium mb-2">Current Status: <span id="currentStatus" class="text-green-600">IN</span></label>
                        <select name="status" id="statusSelect" class="w-full px-3 py-2 border border-gray-300 rounded" onchange="toggleStatusFields()">
                            <option value="IN">IN (File in office)</option>
                            <option value="OUT">OUT (File taken out)</option>
                        </select>
                    </div>
                    <div id="outFields" class="hidden">
                        <div>
                            <label class="block text-sm font-medium mb-2">Taken by:</label>
                            <input type="text" name="taken_by" id="takenBy" class="w-full px-3 py-2 border border-gray-300 rounded" placeholder="Enter name">
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-2">Purpose:</label>
                            <textarea name="purpose" id="purpose" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded" placeholder="Enter purpose"></textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-2">Expected Return:</label>
                            <input type="date" name="expected_return" id="expectedReturn" class="w-full px-3 py-2 border border-gray-300 rounded">
                        </div>
                    </div>
                    <div id="inFields">
                        <div>
                            <label class="block text-sm font-medium mb-2">Rack Location:</label>
                            <input type="text" name="rack_location" id="rackLocation" class="w-full px-3 py-2 border border-gray-300 rounded" placeholder="Enter rack location">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" onclick="closeStatusModal()" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Alpine.js Store for Cases
document.addEventListener('alpine:init', () => {
    Alpine.store('cases', @json($cases));
});

// File input handling for modal
document.getElementById('modalFileInput').addEventListener('change', function(e) {
    const files = Array.from(e.target.files);
    const fileList = document.getElementById('modalSelectedFiles');
    
    if (files.length > 0) {
        fileList.innerHTML = '<strong>Selected files:</strong><br>' + 
            files.map(file => file.name).join('<br>');
    } else {
        fileList.innerHTML = '';
    }
});

// Status modal functions
function openStatusModal(fileId, status, takenBy, purpose, expectedReturn, rackLocation) {
    document.getElementById('statusForm').action = `/file-management/${fileId}/status`;
    document.getElementById('statusSelect').value = status;
    document.getElementById('currentStatus').textContent = status;
    document.getElementById('takenBy').value = takenBy || '';
    document.getElementById('purpose').value = purpose || '';
    document.getElementById('expectedReturn').value = expectedReturn || '';
    document.getElementById('rackLocation').value = rackLocation || '';
    
    toggleStatusFields();
    document.getElementById('statusModal').classList.remove('hidden');
}

function closeStatusModal() {
    document.getElementById('statusModal').classList.add('hidden');
}

function toggleStatusFields() {
    const status = document.getElementById('statusSelect').value;
    const outFields = document.getElementById('outFields');
    const inFields = document.getElementById('inFields');
    
    if (status === 'OUT') {
        outFields.classList.remove('hidden');
        inFields.classList.add('hidden');
    } else {
        outFields.classList.remove('hidden');
        inFields.classList.remove('hidden');
    }
}
</script>
@endsection 