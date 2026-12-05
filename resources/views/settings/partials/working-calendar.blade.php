{{-- Settings > Global Config: working days for workflow SLA deadlines (WorkingCalendarController) --}}
<div id="working-days" class="bg-white rounded shadow-md border border-gray-300 scroll-mt-4">
    <div class="p-4 md:p-6 border-b border-gray-200">
        <div class="flex items-center">
            <span class="material-icons mr-2 text-blue-600">event_busy</span>
            <h2 class="text-lg font-semibold text-gray-800 text-[14px]">Working Days &amp; Public Holidays</h2>
        </div>
        <p class="text-xs text-gray-500 mt-1 ml-8 text-[11px]">Used for workflow SLA deadlines. A deadline that falls on a weekend or public holiday moves to the next working day; steps set to "working days only" skip them when counting. Saving recalculates open deadlines.</p>
    </div>
    @if(! $calendarFirmId)
        <p class="p-6 text-xs text-gray-600">Switch to a firm to manage its working days.</p>
    @else
    <div class="p-4 md:p-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
        <form method="POST" action="{{ route('settings.calendar.weekend') }}">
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
            <form method="POST" action="{{ route('settings.calendar.holidays.store') }}" class="flex flex-wrap items-end gap-2 mb-3">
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
                        <form method="POST" action="{{ route('settings.calendar.holidays.destroy', $holiday) }}" data-confirm="Remove the holiday &quot;{{ $holiday->name }}&quot;?">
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
