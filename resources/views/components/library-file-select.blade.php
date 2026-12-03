@props(['name', 'files', 'value' => null, 'id' => null, 'required' => false, 'placeholder' => null])
@php
    $inputId = $id ?? $name;
    $listId = $inputId.'-list';
    // The folder path is part of the searchable label (not just the file
    // name) so typing "Compta" or "AG 2027" filters down to that part of
    // the library without needing a separate folder picker.
    $labelFor = fn ($f) => $f->folder && $f->folder !== '/' ? "{$f->original_name} — {$f->folder}" : $f->original_name;
    $selected = $value ? collect($files)->firstWhere('id', $value) : null;
@endphp
<input type="hidden" name="{{ $name }}" id="{{ $inputId }}" value="{{ $value }}">
<input type="text"
       list="{{ $listId }}"
       value="{{ $selected ? $labelFor($selected) : '' }}"
       autocomplete="off"
       placeholder="{{ $placeholder ?? __('Type to search by name or folder…') }}"
       @if($required) required @endif
       data-datalist-select-input="{{ $inputId }}"
       {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>
<datalist id="{{ $listId }}">
    @foreach($files as $f)
        <option value="{{ $labelFor($f) }}" data-id="{{ $f->id }}"></option>
    @endforeach
</datalist>
@error($name) <div class="invalid-feedback">{{ $message }}</div> @enderror
