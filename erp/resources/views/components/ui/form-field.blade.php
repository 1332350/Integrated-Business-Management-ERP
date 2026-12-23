@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null, 'required' => false])

@php($fieldValue = $type === 'password' ? null : old($name, $value))

<div {{ $attributes->only('class') }}>
    <label for="{{ $name }}" class="form-label">{{ $label }} @if ($required)<span class="text-danger">*</span>@endif</label>
    <input
        {{ $attributes->except('class')->class(['form-control', 'is-invalid' => $errors->has($name)]) }}
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($type !== 'password') value="{{ $fieldValue }}" @endif
        @required($required)
    >
    @if ($help)
        <div class="form-text">{{ $help }}</div>
    @endif
    @error($name)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>
