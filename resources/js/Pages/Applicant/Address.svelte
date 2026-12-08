<script lang="ts">
  import { useForm } from '@inertiajs/svelte';

  export interface RegionOption {
    code: string;
    name: string;
  }

  export interface AddressProps {
    address: {
      address_line: string | null;
      rt: string | null;
      rw: string | null;
      kelurahan: string | null;
      kecamatan: string | null;
      city: string | null;
      province: string | null;
      postal_code: string | null;
      distance_to_school_km: string | number | null;
      province_code: string | null;
      city_code: string | null;
      district_code: string | null;
      village_code: string | null;
    };
    currentStep: number;
    regionEndpoint: string;
    campus: { latitude: number | string | null; longitude: number | string | null };
    success: string | null;
    auth: { user: { id: number; name: string } | null };
  }

  let { address, regionEndpoint, success, auth }: AddressProps = $props();

  type AddressFormData = {
    address_line: string;
    rt: string;
    rw: string;
    kelurahan: string;
    kecamatan: string;
    city: string;
    province: string;
    postal_code: string;
    distance_to_school_km: string;
    province_code: string;
    city_code: string;
    district_code: string;
    village_code: string;
  };

  const form = useForm<AddressFormData>({
    address_line: address?.address_line ?? '',
    rt: address?.rt ?? '',
    rw: address?.rw ?? '',
    kelurahan: address?.kelurahan ?? '',
    kecamatan: address?.kecamatan ?? '',
    city: address?.city ?? '',
    province: address?.province ?? 'Jawa Timur',
    postal_code: address?.postal_code ?? '',
    distance_to_school_km:
      address?.distance_to_school_km === null || address?.distance_to_school_km === undefined
        ? ''
        : String(address.distance_to_school_km),
    province_code: address?.province_code ?? '',
    city_code: address?.city_code ?? '',
    district_code: address?.district_code ?? '',
    village_code: address?.village_code ?? '',
  });

  let provinces = $state<RegionOption[]>([]);
  let cities = $state<RegionOption[]>([]);
  let districts = $state<RegionOption[]>([]);
  let villages = $state<RegionOption[]>([]);
  let regionError = $state<string | null>(null);

  async function loadRegions(parent: string | null): Promise<RegionOption[]> {
    const url = new URL(regionEndpoint, window.location.origin);
    if (parent) {
      url.searchParams.set('parent', parent);
    }
    const response = await fetch(url, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    if (!response.ok) {
      throw new Error('Daftar wilayah tidak dapat dimuat.');
    }
    const payload = (await response.json()) as { items: RegionOption[] };

    return payload.items;
  }

  function resetBelow(level: 'province' | 'city' | 'district'): void {
    if (level === 'province') {
      cities = [];
      form.city_code = '';
      form.city = '';
    }
    districts = [];
    form.district_code = '';
    form.kecamatan = '';
    villages = [];
    form.village_code = '';
    form.kelurahan = '';
  }

  async function onProvinceChange(event: Event): Promise<void> {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.province_code = code;
    form.province = provinces.find((p) => p.code === code)?.name ?? '';
    resetBelow('province');
    if (!code) return;
    try {
      regionError = null;
      cities = await loadRegions(code);
    } catch {
      regionError = 'Daftar kabupaten/kota tidak dapat dimuat.';
    }
  }

  async function onCityChange(event: Event): Promise<void> {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.city_code = code;
    form.city = cities.find((c) => c.code === code)?.name ?? '';
    resetBelow('city');
    if (!code) return;
    try {
      regionError = null;
      districts = await loadRegions(code);
    } catch {
      regionError = 'Daftar kecamatan tidak dapat dimuat.';
    }
  }

  async function onDistrictChange(event: Event): Promise<void> {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.district_code = code;
    form.kecamatan = districts.find((d) => d.code === code)?.name ?? '';
    resetBelow('district');
    if (!code) return;
    try {
      regionError = null;
      villages = await loadRegions(code);
    } catch {
      regionError = 'Daftar kelurahan tidak dapat dimuat.';
    }
  }

  function onVillageChange(event: Event): void {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.village_code = code;
    form.kelurahan = villages.find((v) => v.code === code)?.name ?? '';
  }

  $effect(() => {
    // Hydrate the cascading selects from the saved address on first mount.
    void (async () => {
      try {
        provinces = await loadRegions(null);
        if (form.province_code) {
          cities = await loadRegions(form.province_code);
        }
        if (form.city_code) {
          districts = await loadRegions(form.city_code);
        }
        if (form.district_code) {
          villages = await loadRegions(form.district_code);
        }
      } catch {
        regionError = 'Daftar wilayah tidak dapat dimuat. Muat ulang halaman.';
      }
    })();
  });

  function submit(event: SubmitEvent): void {
    event.preventDefault();
    form.post('/pendaftar/alamat-v2', {
      preserveScroll: true,
    });
  }
</script>

<svelte:head>
  <title>Langkah 2: Alamat Domisili — PPDBM MIN 1 Kota Madiun</title>
</svelte:head>

<main class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
  <header class="mb-6">
    <a
      href="/pendaftar/dashboard"
      class="mb-1 inline-flex min-h-11 items-center gap-1.5 text-xs font-semibold text-primary-400 hover:text-primary-300 hover:underline"
    >
      &larr; Kembali ke Dasbor
    </a>
    <h1 class="text-2xl font-extrabold tracking-tight text-neutral-100 sm:text-3xl">
      Alamat Domisili Tempat Tinggal
    </h1>
    <p class="mt-1 text-sm text-neutral-400">
      Isikan alamat domisili calon siswa yang ditempati saat ini sesuai Kartu Keluarga.
    </p>
    <p class="mt-2 text-xs text-neutral-500">
      Halaman POC Inertia + Svelte 5 + TypeScript &middot; pengguna:
      {auth?.user?.name ?? '-'}
    </p>
  </header>

  {#if success}
    <div
      role="status"
      class="mb-6 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200"
    >
      {success}
    </div>
  {/if}

  {#if regionError}
    <div
      role="alert"
      class="mb-6 rounded-lg border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm text-red-200"
    >
      {regionError}
    </div>
  {/if}

  <form
    onsubmit={submit}
    novalidate
    class="space-y-6 rounded-xl border border-white/10 bg-neutral-900/60 p-6 shadow-md sm:p-8"
  >
    <div>
      <label for="address_line" class="mb-1.5 block text-sm font-medium text-neutral-100">
        Alamat Jalan / Dusun / Lingkungan <span class="font-bold text-red-400">*</span>
      </label>
      <textarea
        id="address_line"
        rows="3"
        required
        placeholder="Contoh: Jl. Pahlawan No. 45, Dusun Krajan"
        bind:value={form.address_line}
        aria-invalid={form.errors.address_line ? 'true' : undefined}
        class="w-full rounded-lg border border-white/10 px-4 py-2.5 text-sm text-neutral-100 transition focus:border-primary-600 focus:ring-2 focus:ring-primary-600/20 focus:outline-none"
      ></textarea>
      {#if form.errors.address_line}
        <p class="mt-1 text-xs text-red-400">{form.errors.address_line}</p>
      {/if}
    </div>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
      <div>
        <label for="rt" class="mb-1.5 block text-sm font-medium text-neutral-100">
          RT (Rukun Tetangga) <span class="font-bold text-red-400">*</span>
        </label>
        <input
          id="rt"
          type="text"
          maxlength="5"
          required
          placeholder="Contoh: 002"
          bind:value={form.rt}
          aria-invalid={form.errors.rt ? 'true' : undefined}
          class="min-h-11 w-full rounded-lg border border-white/10 px-4 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/20 focus:outline-none"
        />
        {#if form.errors.rt}
          <p class="mt-1 text-xs text-red-400">{form.errors.rt}</p>
        {/if}
      </div>
      <div>
        <label for="rw" class="mb-1.5 block text-sm font-medium text-neutral-100">
          RW (Rukun Warga) <span class="font-bold text-red-400">*</span>
        </label>
        <input
          id="rw"
          type="text"
          maxlength="5"
          required
          placeholder="Contoh: 005"
          bind:value={form.rw}
          aria-invalid={form.errors.rw ? 'true' : undefined}
          class="min-h-11 w-full rounded-lg border border-white/10 px-4 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/20 focus:outline-none"
        />
        {#if form.errors.rw}
          <p class="mt-1 text-xs text-red-400">{form.errors.rw}</p>
        {/if}
      </div>
    </div>

    <fieldset class="space-y-4">
      <legend class="mb-2 text-sm font-semibold text-neutral-100">Wilayah Domisili</legend>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <label for="province_code" class="mb-1.5 block text-sm font-medium text-neutral-200">
            Provinsi <span class="text-red-400">*</span>
          </label>
          <select
            id="province_code"
            value={form.province_code}
            onchange={onProvinceChange}
            class="min-h-11 w-full rounded-lg border border-white/10 bg-neutral-900 px-3 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:outline-none"
          >
            <option value="">Pilih provinsi</option>
            {#each provinces as province (province.code)}
              <option value={province.code}>{province.name}</option>
            {/each}
          </select>
          {#if form.errors.province_code}
            <p class="mt-1 text-xs text-red-400">{form.errors.province_code}</p>
          {/if}
        </div>

        <div>
          <label for="city_code" class="mb-1.5 block text-sm font-medium text-neutral-200">
            Kabupaten / Kota <span class="text-red-400">*</span>
          </label>
          <select
            id="city_code"
            value={form.city_code}
            onchange={onCityChange}
            class="min-h-11 w-full rounded-lg border border-white/10 bg-neutral-900 px-3 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:outline-none"
          >
            <option value="">Pilih kabupaten/kota</option>
            {#each cities as city (city.code)}
              <option value={city.code}>{city.name}</option>
            {/each}
          </select>
          {#if form.errors.city_code}
            <p class="mt-1 text-xs text-red-400">{form.errors.city_code}</p>
          {/if}
        </div>

        <div>
          <label for="district_code" class="mb-1.5 block text-sm font-medium text-neutral-200">
            Kecamatan <span class="text-red-400">*</span>
          </label>
          <select
            id="district_code"
            value={form.district_code}
            onchange={onDistrictChange}
            class="min-h-11 w-full rounded-lg border border-white/10 bg-neutral-900 px-3 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:outline-none"
          >
            <option value="">Pilih kecamatan</option>
            {#each districts as district (district.code)}
              <option value={district.code}>{district.name}</option>
            {/each}
          </select>
          {#if form.errors.district_code}
            <p class="mt-1 text-xs text-red-400">{form.errors.district_code}</p>
          {/if}
        </div>

        <div>
          <label for="village_code" class="mb-1.5 block text-sm font-medium text-neutral-200">
            Desa / Kelurahan <span class="text-red-400">*</span>
          </label>
          <select
            id="village_code"
            value={form.village_code}
            onchange={onVillageChange}
            class="min-h-11 w-full rounded-lg border border-white/10 bg-neutral-900 px-3 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:outline-none"
          >
            <option value="">Pilih desa/kelurahan</option>
            {#each villages as village (village.code)}
              <option value={village.code}>{village.name}</option>
            {/each}
          </select>
          {#if form.errors.village_code}
            <p class="mt-1 text-xs text-red-400">{form.errors.village_code}</p>
          {/if}
        </div>
      </div>
    </fieldset>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
      <div>
        <label for="postal_code" class="mb-1.5 block text-sm font-medium text-neutral-100">
          Kode Pos <span class="font-bold text-red-400">*</span>
        </label>
        <input
          id="postal_code"
          type="text"
          inputmode="numeric"
          maxlength="5"
          required
          placeholder="Contoh: 63117"
          bind:value={form.postal_code}
          aria-invalid={form.errors.postal_code ? 'true' : undefined}
          class="min-h-11 w-full rounded-lg border border-white/10 px-4 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/20 focus:outline-none"
        />
        {#if form.errors.postal_code}
          <p class="mt-1 text-xs text-red-400">{form.errors.postal_code}</p>
        {/if}
      </div>

      <div>
        <label
          for="distance_to_school_km"
          class="mb-1.5 block text-sm font-medium text-neutral-100"
        >
          Jarak ke Madrasah (km) <span class="font-bold text-red-400">*</span>
        </label>
        <input
          id="distance_to_school_km"
          type="number"
          step="0.01"
          min="0"
          required
          placeholder="Contoh: 1.5"
          bind:value={form.distance_to_school_km}
          aria-invalid={form.errors.distance_to_school_km ? 'true' : undefined}
          class="min-h-11 w-full rounded-lg border border-white/10 px-4 py-2.5 text-sm text-neutral-100 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/20 focus:outline-none"
        />
        {#if form.errors.distance_to_school_km}
          <p class="mt-1 text-xs text-red-400">{form.errors.distance_to_school_km}</p>
        {/if}
      </div>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
      <button
        type="submit"
        disabled={form.processing}
        class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-500 disabled:opacity-60"
      >
        {form.processing ? 'Menyimpan…' : 'Simpan Alamat'}
      </button>
      <a
        href="/pendaftar/alamat"
        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-white/15 px-5 py-2.5 text-sm font-semibold text-neutral-200 hover:bg-white/5"
      >
        Kembali ke versi Blade
      </a>
    </div>

    {#if form.recentlySuccessful}
      <p class="text-xs text-emerald-300">Perubahan tersimpan.</p>
    {/if}
  </form>
</main>
