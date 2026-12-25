@props([
    'name',
    'label' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'required' => false,
    'disabled' => false,
    'help' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);
    $selectedValue = old($name, $selected);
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

    <select
        name="{{ $name }}"
        id="{{ $id }}"
        {{ $required ? 'required' : '' }}
        {{ $disabled ? 'disabled' : '' }}
        {{ $attributes->merge([
            'class' => 'w-full rounded-lg px-4 py-2.5 text-sm transition focus:outline-none ' .
                ($hasError
                    ? 'border-red-500/60 text-red-300 focus:border-red-500 focus:ring-2 focus:ring-red-500/20 bg-red-500/10'
                    : 'border-white/10 text-[#F0F4F8] focus:border-[#0F7FA3] focus:ring-2 focus:ring-[#0F7FA3]/30 bg-[#131829]')
        ]) }}
    >
        @if ($placeholder)
            <option value="" disabled {{ $selectedValue === null || $selectedValue === '' ? 'selected' : '' }}>
                {{ $placeholder }}
            </option>
        @endif

        @if (!empty($options))
            @foreach ($options as $val => $text)
                <option value="{{ $val }}" {{ (string)$selectedValue === (string)$val ? 'selected' : '' }}>
                    {{ $text }}
                </option>
            @endforeach
        @else
            {{ $slot }}
        @endif
    </select>

    @if ($help && !$hasError)
        <p class="mt-1 text-xs text-[#8892A8]">{{ $help }}</p>
    @endif

    <x-forms.error :name="$name" />
</div>

