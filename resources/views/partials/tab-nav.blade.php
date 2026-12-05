{{--
    Tab bar for a page split into sections. $tabs: list of ['id', 'label', 'icon'].
    Hash tabs (inside x-data="hashTabs([...])"): buttons that switch sections on the page.
    Link tabs ($links = true, each tab has 'url' and 'active'): one page per tab.
--}}
<nav class="flex flex-wrap border-b border-gray-200" role="tablist" aria-label="{{ $label ?? 'Sections' }}">
    @foreach($tabs as $t)
        @if(! empty($links))
            <a href="{{ $t['url'] }}" role="tab" aria-selected="{{ $t['active'] ? 'true' : 'false' }}"
               class="flex items-center whitespace-nowrap px-4 py-3 text-xs font-medium border-b-2 -mb-px {{ $t['active'] ? 'border-blue-600 text-blue-700 bg-blue-50/50' : 'border-transparent text-gray-600 hover:text-gray-800 hover:bg-gray-50' }}">
                <span class="material-icons text-sm mr-1.5">{{ $t['icon'] }}</span>{{ $t['label'] }}
            </a>
        @else
            <button type="button" role="tab" class="no-override flex items-center whitespace-nowrap px-4 py-3 text-xs font-medium border-b-2 -mb-px"
                    :class="tab === @js($t['id']) ? 'border-blue-600 text-blue-700 bg-blue-50/50' : 'border-transparent text-gray-600 hover:text-gray-800 hover:bg-gray-50'"
                    :aria-selected="tab === @js($t['id'])" @click="go(@js($t['id']))">
                <span class="material-icons text-sm mr-1.5">{{ $t['icon'] }}</span>{{ $t['label'] }}
            </button>
        @endif
    @endforeach
</nav>
