@props([
    'prefix' => '',
    'label' => 'Alamat',
    'codes' => [],
    'names' => [],
    'student' => false,
    'required' => true,
])

@php
    $levels = [
        ['suffix' => 'province', 'code_suffix' => 'province_code', 'label' => 'Provinsi'],
        ['suffix' => 'city', 'code_suffix' => 'city_code', 'label' => 'Kabupaten / Kota'],
        ['suffix' => 'kecamatan', 'code_suffix' => 'district_code', 'label' => 'Kecamatan'],
        ['suffix' => 'kelurahan', 'code_suffix' => 'village_code', 'label' => 'Desa / Kelurahan'],
    ];
    $group = $prefix === '' ? 'student' : trim($prefix, '_');
@endphp

<fieldset class="ap-region" data-region-group="{{ $group }}" data-region-endpoint="{{ route('applicant.regions.index') }}">
    <legend>{{ $label }}</legend>
    <div class="ap-grid">
        @foreach ($levels as $level)
            @php
                $field = $prefix.$level['suffix'];
                $codeField = $prefix.$level['code_suffix'];
                $selectedCode = old($codeField, $codes[$level['suffix']] ?? null);
                $initialName = old($field, $names[$level['suffix']] ?? '');
            @endphp
            <div>
                <label for="{{ $codeField }}" class="mb-1.5 block text-sm font-medium text-text-primary">{{ $level['label'] }} @if ($required)<span class="text-red-500 font-bold">*</span>@endif</label>
                <select id="{{ $codeField }}" name="{{ $codeField }}" data-region-level="{{ $level['suffix'] }}" data-initial-code="{{ $selectedCode }}" data-initial-name="{{ $initialName }}" @if ($required) required @endif class="min-h-11 w-full rounded-lg border border-ink/10 bg-surface text-sm text-text-primary focus:border-primary-600 focus:outline-none focus:ring-2 focus:ring-primary-600/30">
                    <option value="">Pilih {{ strtolower($level['label']) }}</option>
                </select>
                <input type="hidden" name="{{ $field }}" value="{{ $initialName }}" data-region-name="{{ $level['suffix'] }}">
                <x-forms.error :name="$codeField" />
                @if ($student)
                    <span class="hidden" data-student-region-name="{{ $level['suffix'] }}"></span>
                @endif
            </div>
        @endforeach
    </div>
    <p class="ap-region-error" data-region-error role="alert" hidden>
        <span>Daftar wilayah belum bisa dimuat. Periksa sambungan internet.</span>
        <button type="button" class="btn btn-outline" data-region-retry>Muat lagi</button>
    </p>
</fieldset>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const groups = [...document.querySelectorAll('[data-region-group]')];
            const groupReady = new Map();
            const labels = ['province', 'city', 'kecamatan', 'kelurahan'];
            const levelNames = { province: 'provinsi', city: 'kabupaten/kota', kecamatan: 'kecamatan', kelurahan: 'desa/kelurahan' };
            // Pilihan yang masih terkunci menyebut apa yang harus dipilih lebih dulu.
            const waitingText = (index) => `Pilih ${levelNames[labels[index - 1]]} dulu`;

            const selectOf = (group, level) => group.querySelector(`[data-region-level="${level}"]`);
            const nameOf = (group, level) => group.querySelector(`[data-region-name="${level}"]`);

            async function getChildren(group, parentCode) {
                const url = new URL(group.dataset.regionEndpoint, window.location.origin);
                if (parentCode) url.searchParams.set('parent', parentCode);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error('Daftar wilayah tidak dapat dimuat.');
                return (await response.json()).items;
            }

            function setOptions(select, items, placeholder) {
                select.replaceChildren(new Option(placeholder, ''));
                items.forEach((item) => select.add(new Option(item.name, item.code)));
                select.disabled = false;
            }

            async function populate(group, startIndex, parentCode, selectStored, run) {
                const select = selectOf(group, labels[startIndex]);
                select.replaceChildren(new Option('Memuat…', ''));
                let items;
                try {
                    items = await getChildren(group, parentCode);
                } catch (error) {
                    throw Object.assign(error, { index: startIndex, parentCode });
                }
                // Wali sudah mengganti pilihan sebelum jawaban ini datang.
                if (run !== group.regionRun) return;
                const placeholder = `Pilih ${levelNames[labels[startIndex]]}`;
                setOptions(select, items, placeholder);
                const hidden = nameOf(group, labels[startIndex]);
                const initialCode = select.dataset.initialCode;
                const initialName = select.dataset.initialName || hidden.value;
                const selected = items.find((item) => (initialCode && item.code === initialCode)
                    || (selectStored && initialName && item.name.toLocaleLowerCase('id') === initialName.toLocaleLowerCase('id')));

                if (selected) {
                    select.value = selected.code;
                    hidden.value = selected.name;
                    const studentCopy = group.querySelector(`[data-student-region-name="${labels[startIndex]}"]`);
                    if (studentCopy) studentCopy.textContent = selected.name;
                    if (startIndex < labels.length - 1) await populate(group, startIndex + 1, selected.code, selectStored, run);
                } else {
                    for (let i = startIndex + 1; i < labels.length; i++) {
                        const child = selectOf(group, labels[i]);
                        setOptions(child, [], waitingText(i));
                        child.disabled = true;
                        nameOf(group, labels[i]).value = '';
                    }
                }
                if (startIndex === 0 && selectStored) {
                    group.querySelectorAll('[data-region-level]').forEach((element) => {
                        element.dataset.initialCode = '';
                        element.dataset.initialName = '';
                    });
                }
            }

            async function loadLevel(group, index, parentCode, selectStored) {
                const errorBox = group.querySelector('[data-region-error]');
                const run = group.regionRun = (group.regionRun ?? 0) + 1;
                errorBox.hidden = true;
                try {
                    await populate(group, index, parentCode, selectStored, run);
                } catch (error) {
                    if (run !== group.regionRun) return;
                    const failed = error.index ?? index;
                    selectOf(group, labels[failed]).replaceChildren(new Option('Belum bisa dimuat', ''));
                    errorBox.hidden = false;
                    errorBox.querySelector('[data-region-retry]').onclick = () => loadLevel(group, failed, error.parentCode ?? parentCode, selectStored);
                }
            }

            groups.forEach((group) => {
                group.querySelectorAll('[data-region-level]').forEach((select, index) => {
                    select.disabled = index > 0;
                    select.addEventListener('change', async () => {
                        const hidden = nameOf(group, labels[index]);
                        hidden.value = select.selectedOptions[0]?.textContent ?? '';
                        const studentCopy = group.querySelector(`[data-student-region-name="${labels[index]}"]`);
                        if (studentCopy) studentCopy.textContent = hidden.value;
                        for (let i = index + 1; i < labels.length; i++) {
                            const child = selectOf(group, labels[i]);
                            child.replaceChildren(new Option(waitingText(i), ''));
                            child.disabled = true;
                            nameOf(group, labels[i]).value = '';
                        }
                        // Peta di halaman alamat ikut berpindah ke wilayah yang dipilih.
                        group.dispatchEvent(new CustomEvent('regionchange', { bubbles: true, detail: { level: labels[index], code: select.value, name: hidden.value } }));
                        if (select.value && index < labels.length - 1) {
                            await loadLevel(group, index + 1, select.value, false);
                        }
                    });
                });
                groupReady.set(group, loadLevel(group, 0, null, true));
            });

            window.copyStudentRegionToParent = async (targetName, storedCodes = {}, storedNames = {}) => {
                const target = groups.find((group) => group.dataset.regionGroup === targetName);
                const source = groups.find((group) => group.dataset.regionGroup === 'student');
                if (!target) return;
                await groupReady.get(target);
                let parentCode = null;
                for (let i = 0; i < labels.length; i++) {
                    const sourceSelect = source ? selectOf(source, labels[i]) : null;
                    const targetSelect = selectOf(target, labels[i]);
                    const items = await getChildren(target, parentCode);
                    setOptions(targetSelect, items, `Pilih ${levelNames[labels[i]]}`);
                    const code = sourceSelect?.value || storedCodes[labels[i]];
                    const name = storedNames[labels[i]];
                    const match = items.find((item) => code ? item.code === code : name && item.name.toLocaleLowerCase('id') === name.toLocaleLowerCase('id'));
                    targetSelect.value = match?.code || '';
                    nameOf(target, labels[i]).value = targetSelect.selectedOptions[0]?.textContent ?? '';
                    parentCode = targetSelect.value || null;
                    if (!parentCode) break;
                }
            };
        });
    </script>
@endonce
