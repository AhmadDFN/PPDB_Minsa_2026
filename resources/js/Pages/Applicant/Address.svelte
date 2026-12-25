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
      latitude: string | number | null;
      longitude: string | number | null;
      province_code: string | null;
      city_code: string | null;
      district_code: string | null;
      village_code: string | null;
    };
    regionEndpoint: string;
    mapUrl: string;
    campus: { latitude: number | string | null; longitude: number | string | null };
    success: string | null;
    registrationId: number | null;
    expectedDataRevision: number | null;
  }

  let { address, regionEndpoint, mapUrl, campus, success, registrationId, expectedDataRevision }: AddressProps = $props();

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
    latitude: string;
    longitude: string;
    nav_action: string;
    registration_id: string;
    expected_data_revision: string;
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
    latitude: address?.latitude === null || address?.latitude === undefined ? '' : String(address.latitude),
    longitude: address?.longitude === null || address?.longitude === undefined ? '' : String(address.longitude),
    nav_action: '',
    registration_id: registrationId === null ? '' : String(registrationId),
    expected_data_revision: expectedDataRevision === null ? '' : String(expectedDataRevision),
  });

  let provinces = $state<RegionOption[]>([]);
  let cities = $state<RegionOption[]>([]);
  let districts = $state<RegionOption[]>([]);
  let villages = $state<RegionOption[]>([]);
  let regionError = $state<string | null>(null);

  // --- Region cascade (lazy from shared endpoint) ---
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
    if (level === 'province' || level === 'city') {
      districts = [];
      form.district_code = '';
      form.kecamatan = '';
    }
    villages = [];
    form.village_code = '';
    form.kelurahan = '';
  }

  // Race guard: in-flight cascade load must not clobber a newer user change.
  let cascadeSequence = 0;

  async function onProvinceChange(event: Event): Promise<void> {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.province_code = code;
    form.province = provinces.find((p) => p.code === code)?.name ?? '';
    const sequence = ++cascadeSequence;
    resetBelow('province');
    if (!code) return;
    regionError = null;
    try {
      cities = await loadRegions(code);
      if (sequence !== cascadeSequence) return;
    } catch {
      if (sequence !== cascadeSequence) return;
      regionError = 'Daftar kabupaten/kota tidak dapat dimuat.';
    }
  }

  async function onCityChange(event: Event): Promise<void> {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.city_code = code;
    form.city = cities.find((c) => c.code === code)?.name ?? '';
    const sequence = ++cascadeSequence;
    resetBelow('city');
    if (!code) return;
    regionError = null;
    try {
      districts = await loadRegions(code);
      if (sequence !== cascadeSequence) return;
    } catch {
      if (sequence !== cascadeSequence) return;
      regionError = 'Daftar kecamatan tidak dapat dimuat.';
    }
  }

  async function onDistrictChange(event: Event): Promise<void> {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.district_code = code;
    form.kecamatan = districts.find((d) => d.code === code)?.name ?? '';
    const sequence = ++cascadeSequence;
    resetBelow('district');
    if (!code) return;
    regionError = null;
    try {
      villages = await loadRegions(code);
      if (sequence !== cascadeSequence) return;
    } catch {
      if (sequence !== cascadeSequence) return;
      regionError = 'Daftar kelurahan tidak dapat dimuat.';
    }
  }

  function onVillageChange(event: Event): void {
    const code = (event.currentTarget as HTMLSelectElement).value;
    form.village_code = code;
    form.kelurahan = villages.find((v) => v.code === code)?.name ?? '';
  }

  // --- Hydrate cascade from saved address (mount) ---
  $effect(() => {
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

  // --- Offline campus map (reuses Blade asset + haversine algorithm) ---
  const svgNamespace = 'http://www.w3.org/2000/svg';
  const mapWidth = 743;
  const mapHeight = 1000;
  let bounds: { west: number; south: number; east: number; north: number } | null = null;
  let pin: SVGElement | null = null;
  let dragging = false;
  let canvasEl: HTMLCanvasElement | null = null;
  let mapEl: SVGSVGElement | null = null;

  const radians = (value: number) => (value * Math.PI) / 180;

  const calculateDistanceKm = (lat: number, lon: number): number => {
    const campusLatitude = Number(campus.latitude);
    const campusLongitude = Number(campus.longitude);
    const latDelta = radians(campusLatitude - lat);
    const lonDelta = radians(campusLongitude - lon);
    const haversine = Math.min(1, Math.max(0, Math.sin(latDelta / 2) ** 2 + Math.cos(radians(lat)) * Math.cos(radians(campusLatitude)) * Math.sin(lonDelta / 2) ** 2));
    return 6371.0088 * 2 * Math.atan2(Math.sqrt(haversine), Math.sqrt(1 - haversine));
  };

  const mapPoint = (lat: number, lon: number) => ({
    x: ((lon - (bounds?.west ?? 0)) / ((bounds?.east ?? 0) - (bounds?.west ?? 0))) * mapWidth,
    y: (((bounds?.north ?? 0) - lat) / ((bounds?.north ?? 0) - (bounds?.south ?? 0))) * mapHeight,
  });

  const drawMap = async (): Promise<void> => {
    if (!canvasEl || !mapEl) return;
    try {
      const response = await fetch(mapUrl, { credentials: 'same-origin' });
      if (!response.ok) throw new Error('Peta offline tidak dapat dimuat.');
      const data = await response.json();
      bounds = data.bounds as { west: number; south: number; east: number; north: number };
      const context = canvasEl.getContext('2d');
      if (!context) throw new Error('Canvas tidak tersedia.');
      context.fillStyle = '#edf3e8';
      context.fillRect(0, 0, mapWidth, mapHeight);
      context.lineJoin = 'round';
      context.lineCap = 'round';
      for (const feature of (data.features as Array<{ type: string; class?: string; coordinates: [number, number][] }>).filter((item) => item.type === 'building')) {
        context.beginPath();
        feature.coordinates.forEach(([lon, lat], index) => {
          const point = mapPoint(lat, lon);
          if (index === 0) context.moveTo(point.x, point.y);
          else context.lineTo(point.x, point.y);
        });
        context.closePath();
        context.fillStyle = '#e4d9c5';
        context.strokeStyle = '#c9bea9';
        context.lineWidth = 1.1;
        context.fill();
        context.stroke();
      }
      const roadWidth = (roadClass: string) =>
        ({
          motorway: 5,
          trunk: 4.5,
          primary: 4,
          secondary: 3.5,
          tertiary: 3,
          residential: 2.3,
          unclassified: 2,
          service: 1.5,
          footway: 1,
          path: 1,
        } as Record<string, number>)[roadClass] || 2;
      for (const road of (data.features as Array<{ type: string; class?: string; coordinates: [number, number][] }>).filter((item) => item.type === 'road')) {
        context.beginPath();
        road.coordinates.forEach(([lon, lat], index) => {
          const point = mapPoint(lat, lon);
          if (index === 0) context.moveTo(point.x, point.y);
          else context.lineTo(point.x, point.y);
        });
        context.strokeStyle = road.class === 'footway' || road.class === 'path' ? '#c1b8a9' : '#fffdf8';
        context.lineWidth = roadWidth(road.class ?? '');
        context.stroke();
      }
      const campusLatitude = Number(campus.latitude);
      const campusLongitude = Number(campus.longitude);
      const campusPoint = mapPoint(campusLatitude, campusLongitude);
      context.beginPath();
      context.arc(campusPoint.x, campusPoint.y, 13, 0, 2 * Math.PI);
      context.fillStyle = '#047857';
      context.fill();
      context.strokeStyle = '#ffffff';
      context.lineWidth = 4;
      context.stroke();
      context.font = '700 23px system-ui, sans-serif';
      context.lineWidth = 5;
      context.strokeStyle = '#edf3e8';
      context.strokeText('MIN 1 Kampus 1', campusPoint.x + 17, campusPoint.y - 12);
      context.fillStyle = '#064e3b';
      context.fillText('MIN 1 Kampus 1', campusPoint.x + 17, campusPoint.y - 12);

      mapEl.replaceChildren();
      pin = document.createElementNS(svgNamespace, 'g');
      pin.setAttribute('tabindex', '0');
      pin.setAttribute('role', 'button');
      pin.setAttribute('aria-label', 'Pin lokasi');
      pin.setAttribute('cursor', 'grab');
      pin.style.visibility = 'hidden';
      pin.style.touchAction = 'none';
      const outer = document.createElementNS(svgNamespace, 'circle');
      outer.setAttribute('cx', '0');
      outer.setAttribute('cy', '-10');
      outer.setAttribute('r', '23');
      outer.setAttribute('fill', '#dc2626');
      outer.setAttribute('stroke', '#ffffff');
      outer.setAttribute('stroke-width', '6');
      const inner = document.createElementNS(svgNamespace, 'circle');
      inner.setAttribute('cx', '0');
      inner.setAttribute('cy', '-10');
      inner.setAttribute('r', '7');
      inner.setAttribute('fill', '#ffffff');
      pin.append(outer);
      pin.append(inner);
      pin.addEventListener('pointerdown', (event) => {
        dragging = true;
        pin?.setPointerCapture(event.pointerId);
        event.stopPropagation();
      });
      pin.addEventListener('pointermove', (event) => {
        if (dragging) setPointFromMapEvent(event);
      });
      pin.addEventListener('pointerup', () => {
        dragging = false;
      });
      pin.addEventListener('keydown', (event) => {
        const step = event.shiftKey ? 0.0005 : 0.0001;
        const lat = Number(form.latitude);
        const lon = Number(form.longitude);
        const offsets: Record<string, [number, number]> = {
          ArrowUp: [step, 0],
          ArrowDown: [-step, 0],
          ArrowLeft: [0, -step],
          ArrowRight: [0, step],
        };
        if (!offsets[event.key]) return;
        event.preventDefault();
        form.latitude = (lat + offsets[event.key][0]).toFixed(6);
        form.longitude = (lon + offsets[event.key][1]).toFixed(6);
        updatePreview();
      });
      mapEl.append(pin);
      mapEl.addEventListener('pointerdown', chooseMapPoint);
      mapEl.setAttribute('aria-busy', 'false');
      updatePreview();
    } catch {
      mapEl?.setAttribute('aria-busy', 'false');
      regionError = regionError ?? 'Peta offline belum dapat dimuat. Masukkan koordinat secara manual.';
    }
  };

  const updatePin = (lat: number, lon: number): void => {
    if (!bounds || !pin) return;
    const insideMap = lat >= bounds.south && lat <= bounds.north && lon >= bounds.west && lon <= bounds.east;
    pin.style.visibility = insideMap ? 'visible' : 'hidden';
    if (insideMap) {
      const point = mapPoint(lat, lon);
      pin.setAttribute('transform', `translate(${point.x} ${point.y})`);
      pin.setAttribute('aria-label', `Pin lokasi, lintang ${lat.toFixed(6)}, bujur ${lon.toFixed(6)}`);
    }
    mapEl?.setAttribute('aria-busy', 'false');
  };

  const updatePreview = (): void => {
    const preview = document.getElementById('distance-preview');
    const lat = Number(form.latitude);
    const lon = Number(form.longitude);
    if (form.latitude === '' || form.longitude === '' || !Number.isFinite(lat) || !Number.isFinite(lon)) {
      // Coords absent: leave any saved/manual distance untouched (manual entry path).
      preview!.textContent = '';
      updatePin(0, 0);
      return;
    }
    if (lat < -90 || lat > 90 || lon < -180 || lon > 180) {
      preview!.textContent = 'Koordinat belum valid.';
      updatePin(0, 0);
      return;
    }
    const km = calculateDistanceKm(lat, lon);
    const rounded = Math.round(km * 100) / 100;
    form.distance_to_school_km = rounded.toFixed(2);
    preview!.textContent = `Perkiraan jarak garis lurus: ${rounded.toFixed(2)} km. Server menghitung ulang saat disimpan.`;
    updatePin(lat, lon);
    if (bounds && (lat < bounds.south || lat > bounds.north || lon < bounds.west || lon > bounds.east)) {
      const feedback = document.getElementById('location-feedback');
      feedback!.textContent = 'Titik berada di luar cakupan peta offline sekitar Kampus 1. Koordinat tetap dapat digunakan untuk menghitung jarak.';
    }
  };

  const coordinateAt = (event: PointerEvent): { lat: number; lon: number } => {
    const rect = mapEl!.getBoundingClientRect();
    const x = Math.min(mapWidth, Math.max(0, ((event.clientX - rect.left) / rect.width) * mapWidth));
    const y = Math.min(mapHeight, Math.max(0, ((event.clientY - rect.top) / rect.height) * mapHeight));
    return {
      lat: bounds!.north - (y / mapHeight) * (bounds!.north - bounds!.south),
      lon: bounds!.west + (x / mapWidth) * (bounds!.east - bounds!.west),
    };
  };

  const setPointFromMapEvent = (event: PointerEvent): void => {
    if (!bounds) return;
    const point = coordinateAt(event);
    form.latitude = point.lat.toFixed(6);
    form.longitude = point.lon.toFixed(6);
    const feedback = document.getElementById('location-feedback');
    feedback!.textContent = 'Pin lokasi diperbarui. Koordinat hanya dipakai untuk menghitung jarak saat disimpan.';
    updatePreview();
  };

  const chooseMapPoint = (event: PointerEvent): void => {
    if (event.target === pin) return;
    setPointFromMapEvent(event);
  };

  // Mount: draw map when DOM ready.
  $effect(() => {
    void drawMap();
  });

  // --- Device GPS ---
  const locateButton = (): HTMLButtonElement | null =>
    document.getElementById('use-device-location') as HTMLButtonElement | null;

  function useDeviceLocation(): void {
    if (!navigator.geolocation) {
      const feedback = document.getElementById('location-feedback');
      feedback!.textContent = 'Browser ini tidak mendukung lokasi perangkat. Masukkan koordinat secara manual.';
      return;
    }
    const button = locateButton();
    button?.setAttribute('disabled', 'disabled');
    const feedback = document.getElementById('location-feedback');
    feedback!.textContent = 'Meminta izin lokasi perangkat…';
    navigator.geolocation.getCurrentPosition(
      (position) => {
        form.latitude = position.coords.latitude.toFixed(6);
        form.longitude = position.coords.longitude.toFixed(6);
        updatePreview();
        feedback!.textContent = 'Pin dipindahkan ke lokasi perangkat. Koordinat tidak dikirim ke penyedia peta.';
        button?.removeAttribute('disabled');
      },
      (error) => {
        feedback!.textContent =
          error.code === error.PERMISSION_DENIED
            ? 'Izin lokasi ditolak. Pilih titik pada peta, masukkan koordinat.'
            : 'Lokasi tidak tersedia. Pilih titik pada peta, masukkan koordinat.';
        button?.removeAttribute('disabled');
      },
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
    );
  }

  // --- Submit (nav_action -> full-page non-Inertia redirect for parents step) ---
  function submit(navAction: 'save' | 'next'): void {
    if (form.processing) return;
    form.nav_action = navAction;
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
      Halaman POC Inertia + Svelte 5 + TypeScript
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

  <form autocomplete="off" onsubmit={(e) => { e.preventDefault(); submit('save'); }} novalidate class="space-y-6 rounded-xl border border-white/10 bg-neutral-900/60 p-6 shadow-md sm:p-8">
    <div>
      <label for="address_line" class="mb-1.5 block text-sm font-medium text-neutral-100">
        Alamat Jalan / Dusun / Lingkungan <span class="font-bold text-red-400">*</span>
      </label>
      <textarea
        autocomplete="off"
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
          autocomplete="off"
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
          autocomplete="off"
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
            autocomplete="off"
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
            autocomplete="off"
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
            autocomplete="off"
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
            autocomplete="off"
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

    <section id="distance-locator" class="space-y-4 rounded-xl border border-primary-500/30 bg-primary-500/10 p-4 sm:p-5">
      <div>
        <h2 class="text-base font-semibold text-[#F0F4F8]">Tentukan Lokasi Tempat Tinggal</h2>
        <p class="mt-1 text-sm leading-6 text-[#8892A8]">
          Gunakan lokasi perangkat atau masukkan koordinat secara manual. Jarak garis lurus ke MIN 1 Kota Madiun Kampus 1 dihitung di perangkat dan diverifikasi kembali oleh server.
        </p>
      </div>

      <button
        type="button"
        id="use-device-location"
        class="btn btn-secondary min-h-11 w-full justify-center sm:w-auto"
        onclick={useDeviceLocation}
      >
        Gunakan Lokasi Perangkat
      </button>

      <p id="location-feedback" class="min-h-5 text-sm text-[#8892A8]" aria-live="polite" role="status"></p>

      <div class="relative aspect-[743/1000] overflow-hidden rounded-xl border border-primary-500/30 bg-[#edf3e8] shadow-sm">
        <canvas
          id="offline-campus-map-canvas"
          bind:this={canvasEl}
          width="743"
          height="1000"
          class="absolute inset-0 h-full w-full"
          aria-hidden="true"
        ></canvas>
        <svg
          id="offline-campus-map"
          bind:this={mapEl}
          class="absolute inset-0 h-full w-full touch-manipulation"
          viewBox="0 0 743 1000"
          role="application"
          aria-label="Peta offline sekitar Kampus 1. Ketuk atau klik untuk memasang titik lokasi, lalu seret pin untuk menyesuaikan."
          tabindex="0"
          aria-busy="true"
        >
          <text x="371.5" y="500" text-anchor="middle" fill="#4b6351" font-size="23">Memuat peta offline…</text>
        </svg>
      </div>

      <div class="mt-2 flex flex-col gap-1 text-xs text-[#8892A8] sm:flex-row sm:items-center sm:justify-between">
        <span>Ketuk peta untuk meletakkan pin. Seret pin atau gunakan tombol panah setelah memilihnya.</span>
        <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-300 underline underline-offset-2">
          © OpenStreetMap contributors · ODbL
        </a>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <label for="latitude" class="mb-1.5 block text-sm font-medium text-neutral-100">
            Lintang (latitude)
          </label>
          <input
            autocomplete="off"
            id="latitude"
            type="number"
            step="any"
            min="-90"
            max="90"
            placeholder="Contoh: -7.659100"
            bind:value={form.latitude}
          />
        </div>
        <div>
          <label for="longitude" class="mb-1.5 block text-sm font-medium text-neutral-100">
            Bujur (longitude)
          </label>
          <input
            autocomplete="off"
            id="longitude"
            type="number"
            step="any"
            min="-180"
            max="180"
            placeholder="Contoh: 111.514600"
            bind:value={form.longitude}
          />
        </div>
      </div>

      <p id="distance-preview" class="text-sm font-semibold text-primary-300" aria-live="polite"></p>
      <p class="text-xs leading-5 text-[#8892A8]">
        Lokasi tidak diminta sampai tombol ditekan. Koordinat tidak dikirim ke layanan peta atau pihak ketiga. Jika izin lokasi tidak tersedia, kosongkan koordinat dan masukkan perkiraan jarak di bawah.
      </p>
    </section>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
      <div>
        <label for="postal_code" class="mb-1.5 block text-sm font-medium text-neutral-100">
          Kode Pos <span class="font-bold text-red-400">*</span>
        </label>
        <input
          autocomplete="off"
          id="postal_code"
          type="text"
          inputmode="numeric"
          maxlength="10"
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
          Jarak garis lurus (km) <span class="font-bold text-red-400">*</span>
        </label>
        <input
          autocomplete="off"
          id="distance_to_school_km"
          readonly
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
      <button
        type="button"
        disabled={form.processing}
        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-white/15 px-5 py-2.5 text-sm font-semibold text-neutral-200 hover:bg-white/5"
        onclick={(e) => { e.preventDefault(); submit('next'); }}
      >
        Simpan & Lanjut ke Data Orang Tua &rarr;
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
