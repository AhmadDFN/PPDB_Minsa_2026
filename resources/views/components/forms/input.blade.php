@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'placeholder' => null,
    'required' => false,
    'disabled' => false,
    'help' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);
    $inputValue = old($name, $value);
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-[#F0F4F8] mb-1.5">
            {{ $label }}
            @if ($required)
                <span class="text-red-500 font-bold" title="Wajib diisi">*</span>
            @endif
        </label>
    @endif

    <input
        type="{{ $type }}"
        name="{{ $name }}"
        id="{{ $id }}"
        value="{{ $inputValue }}"
        placeholder="{{ $placeholder }}"
        {{ $required ? 'required' : '' }}
        {{ $disabled ? 'disabled' : '' }}
        {{ $attributes->merge([
            'class' => 'w-full rounded-lg px-4 py-2.5 text-sm transition focus:outline-none ' .
                ($hasError
                    ? 'border-red-500/60 text-red-300 placeholder-red-400/70 focus:border-red-500 focus:ring-2 focus:ring-red-500/20 bg-red-500/10'
                    : 'border-white/10 text-[#F0F4F8] placeholder-[#4A5378] focus:border-[#0F7FA3] focus:ring-2 focus:ring-[#0F7FA3]/30 bg-[#131829]')
        ]) }}
    />

    @if ($help && !$hasError)
        <p class="mt-1 text-xs text-[#4A5378]">{{ $help }}</p>
    @endif

    <x-forms.error :name="$name" />
</div>

