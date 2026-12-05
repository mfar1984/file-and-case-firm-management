{{-- Optional "charge to case" select. Expects $cases; optional $selected. --}}
@php $selectedCase = old('case_id', $selected ?? request('case_id')); @endphp
<div>
    <label class="block text-xs font-medium text-gray-700 mb-2">Case (optional)</label>
    <select name="case_id" class="w-full px-3 py-2 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
        <option value="">— Not charged to a case —</option>
        @foreach(($cases ?? collect()) as $c)
            <option value="{{ $c->id }}" @selected((string) $selectedCase === (string) $c->id)>{{ $c->case_number }}{{ $c->title ? ' — ' . \Illuminate\Support\Str::limit($c->title, 60) : '' }}</option>
        @endforeach
    </select>
    <p class="text-[11px] text-gray-500 mt-1">Link this expense to a case so it appears under the case's Disbursements.</p>
    @error('case_id')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

