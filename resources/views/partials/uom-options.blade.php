{{--
    <option>s for a document line's UOM dropdown: the firm's active units (Settings > Category > UOM)
    plus $keep (the document's saved units and the form's default), so an old unit is never lost on edit.
    $selected marks one option as selected for rows built without Alpine.
--}}
@foreach(\App\Models\UnitOfMeasure::optionsFor($keep ?? []) as $uomCode)
<option value="{{ $uomCode }}" @selected(isset($selected) && $uomCode === $selected)>{{ $uomCode }}</option>
@endforeach
