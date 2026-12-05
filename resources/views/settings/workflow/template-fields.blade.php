<div class="space-y-3">
    <div>
        <label class="block text-xs font-medium text-gray-700 mb-1">Name *</label>
        <input type="text" name="name" value="{{ old('name', $template->name ?? '') }}" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
    </div>
    <div class="grid grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">Suggest for section</label>
            <select name="section_code" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Any section</option>
                @foreach($sections as $code => $name)
                    <option value="{{ $code }}" @selected(old('section_code', $template->section_code ?? '') === $code)>{{ $name }} ({{ $code }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">We act for</label>
            <select name="client_side" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                @php $side = old('client_side', $template->client_side ?? ''); @endphp
                <option value="" @selected($side === '' || $side === null)>Either side</option>
                <option value="applicant" @selected($side === 'applicant')>Applicant side (Plaintiff / Petitioner / Purchaser)</option>
                <option value="respondent" @selected($side === 'respondent')>Respondent side (Defendant / Vendor)</option>
            </select>
        </div>
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-700 mb-1">Client's role</label>
            <input type="text" name="client_role" value="{{ old('client_role', $template->client_role ?? '') }}" maxlength="100" placeholder="e.g. Plaintiff, Purchaser" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
    </div>
    <p class="text-[11px] text-gray-500">A new case starts this workflow on its own when its section and the side we act for match, or when its case template points to this workflow.</p>
    <div>
        <label class="block text-xs font-medium text-gray-700 mb-1">Description</label>
        <textarea name="description" rows="2" maxlength="2000" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description', $template->description ?? '') }}</textarea>
    </div>
</div>
