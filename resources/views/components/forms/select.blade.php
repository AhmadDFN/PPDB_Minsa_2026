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
        <label for="{{ $id }}" class="block text-sm font-medium text-text-primary mb-1.5">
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
                    : 'border-ink/10 text-text-primary focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30 bg-surface')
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
        <p class="mt-1 text-xs text-text-secondary">{{ $help }}</p>
    @endif

    <x-forms.error :name="$name" />
</div>

