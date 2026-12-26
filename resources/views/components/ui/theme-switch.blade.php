{{-- Pilihan disimpan di perangkat ini; pemrosesnya ada di resources/js/theme-switch.js. --}}
<select data-theme-switch aria-label="Tampilan terang atau gelap" title="Tampilan terang atau gelap" {{ $attributes->class(['theme-switch']) }}>
    <option value="system">Ikuti sistem</option>
    <option value="light">Terang</option>
    <option value="dark">Gelap</option>
</select>
