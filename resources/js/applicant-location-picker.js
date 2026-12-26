/**
 * Pemilih letak rumah di formulir alamat.
 *
 * Pin diam di tengah dan petanya yang digeser. Titik baru dipakai setelah wali
 * menekan "Pakai titik ini", supaya menggulir halaman tidak mengubahnya.
 * Tidak ada alamat atau titik yang dikirim keluar: browser hanya mengambil
 * gambar peta untuk daerah yang sedang dilihat.
 */

const TILE = 256;
const MIN_ZOOM = 5;
const HOUSE_ZOOM = 17;
const VILLAGE_ZOOM = 15;
// Di bawah tingkat ini satu ketukan jari sudah meleset ratusan meter.
const SAFE_ZOOM = 15;
const FAR_FROM_VILLAGE_KM = 10;
// Batas kolom jarak di database.
const MAX_DISTANCE_KM = 999.99;

const clamp = (value, low, high) => Math.min(high, Math.max(low, value));
const radians = (value) => (value * Math.PI) / 180;

/** Posisi Web Mercator dalam piksel pada tingkat zoom tertentu. */
export function project(lat, lon, zoom) {
    const size = TILE * 2 ** zoom;
    const sin = Math.sin(radians(clamp(lat, -85, 85)));
    return {
        x: ((lon + 180) / 360) * size,
        y: (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * size,
    };
}

export function unproject(x, y, zoom) {
    const size = TILE * 2 ** zoom;
    const n = Math.PI - (2 * Math.PI * y) / size;
    return {
        lat: (180 / Math.PI) * Math.atan(Math.sinh(n)),
        lon: (x / size) * 360 - 180,
    };
}

/** Rumus yang sama dengan SaveApplicantAddressAction di server. */
export function distanceKm(from, to) {
    const a = Math.sin(radians(to.lat - from.lat) / 2) ** 2
        + Math.cos(radians(from.lat)) * Math.cos(radians(to.lat)) * Math.sin(radians(to.lon - from.lon) / 2) ** 2;
    return 6371.0088 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

const kmText = (km) => (km < 1
    ? `${Math.round(km * 1000)} meter`
    : `${km.toLocaleString('id-ID', { maximumFractionDigits: km < 10 ? 1 : 0 })} km`);

function setupPicker(root) {
    const byId = (id) => document.getElementById(id);
    const view = byId('location-map');
    const tiles = view.querySelector('.tiles');
    const spare = byId('offline-campus-map');
    const schoolMark = view.querySelector('.school');
    const feedback = byId('location-feedback');
    const confirmButton = byId('confirm-location');
    const changeButton = byId('change-location');
    const locateButton = byId('use-device-location');
    const latitude = byId('latitude');
    const longitude = byId('longitude');
    const distance = byId('distance_to_school_km');
    const manual = root.querySelector('.manual');
    const form = root.closest('form');
    const region = form.querySelector('[data-region-group="student"]');

    const campus = { lat: Number(root.dataset.campusLat), lon: Number(root.dataset.campusLon) };
    const hasCampus = root.dataset.campusLat !== '' && root.dataset.campusLon !== '';
    const tileUrl = root.dataset.tileUrl;
    const maxZoom = Number(root.dataset.maxZoom) || 19;

    let zoom = 13;
    let center = hasCampus ? { ...campus } : { lat: -7.6295, lon: 111.5273 };
    let village = null;
    // Wali sudah menggeser peta atau mengganti wilayah, tetapi belum menekan "Pakai titik ini".
    let pending = false;

    const isSet = () => root.dataset.mode === 'set';
    const say = (text) => { feedback.textContent = text; };

    // ---- Gambar peta -----------------------------------------------------
    const loaded = new Map();
    let failures = 0;
    let successes = 0;
    let spareData = null;

    function draw() {
        const { clientWidth: width, clientHeight: height } = view;
        if (!width) return;
        const middle = project(center.lat, center.lon, zoom);
        const left = middle.x - width / 2;
        const top = middle.y - height / 2;

        if (tileUrl) drawTiles(left, top, width, height);
        if (!spare.hidden) drawSpare(width, height);

        if (hasCampus) {
            const point = project(campus.lat, campus.lon, zoom);
            schoolMark.hidden = false;
            schoolMark.style.transform = `translate(${Math.round(point.x - left)}px, ${Math.round(point.y - top)}px)`;
        }
    }

    function drawTiles(left, top, width, height) {
        const count = 2 ** zoom;
        const wanted = new Set();

        for (let x = Math.floor(left / TILE); x <= Math.floor((left + width) / TILE); x += 1) {
            for (let y = Math.floor(top / TILE); y <= Math.floor((top + height) / TILE); y += 1) {
                if (y < 0 || y >= count) continue;
                const key = `${zoom}/${x}/${y}`;
                wanted.add(key);
                let image = loaded.get(key);
                if (!image) {
                    image = new Image(TILE, TILE);
                    image.alt = '';
                    image.draggable = false;
                    image.decoding = 'async';
                    // Penyedia peta meminta asal situs; alamat halaman lengkap tidak ikut.
                    image.referrerPolicy = 'strict-origin-when-cross-origin';
                    image.onload = () => { successes += 1; image.classList.add('on'); hideSpare(); };
                    image.onerror = () => { loaded.delete(key); image.remove(); failures += 1; if (failures >= 4 && successes === 0) showSpare(); };
                    image.src = tileUrl.replace('{z}', zoom).replace('{x}', ((x % count) + count) % count).replace('{y}', y);
                    loaded.set(key, image);
                    tiles.append(image);
                }
                image.style.transform = `translate(${Math.round(x * TILE - left)}px, ${Math.round(y * TILE - top)}px)`;
            }
        }

        for (const [key, image] of loaded) {
            if (!wanted.has(key)) {
                image.remove();
                loaded.delete(key);
            }
        }
    }

    // Peta cadangan: jalan dan bangunan sekitar kampus yang disimpan di server sendiri.
    async function showSpare() {
        if (!spare.hidden) return;
        spare.hidden = false;
        root.dataset.spare = '';
        describe();
        try {
            spareData ??= await (await fetch(root.dataset.mapUrl, { credentials: 'same-origin' })).json();
            draw();
        } catch {
            spareData = null;
        }
    }

    function hideSpare() {
        if (spare.hidden) return;
        spare.hidden = true;
        delete root.dataset.spare;
        describe();
    }

    function drawSpare(width, height) {
        const ratio = window.devicePixelRatio || 1;
        spare.width = width * ratio;
        spare.height = height * ratio;
        const pen = spare.getContext('2d');
        pen.scale(ratio, ratio);
        pen.fillStyle = '#e9eee6';
        pen.fillRect(0, 0, width, height);
        if (!spareData) return;

        const middle = project(center.lat, center.lon, zoom);
        const trace = (coordinates) => {
            pen.beginPath();
            coordinates.forEach(([lon, lat], index) => {
                const point = project(lat, lon, zoom);
                pen[index ? 'lineTo' : 'moveTo'](point.x - middle.x + width / 2, point.y - middle.y + height / 2);
            });
        };
        pen.lineJoin = 'round';
        pen.fillStyle = '#d9cfbd';
        for (const feature of spareData.features) {
            if (feature.type !== 'building') continue;
            trace(feature.coordinates);
            pen.fill();
        }
        pen.strokeStyle = '#ffffff';
        for (const feature of spareData.features) {
            if (feature.type !== 'road') continue;
            pen.lineWidth = ['footway', 'path', 'service'].includes(feature.class) ? 2 : 5;
            trace(feature.coordinates);
            pen.stroke();
        }
    }

    // ---- Gerakan ---------------------------------------------------------
    let frame = 0;
    const redraw = () => { frame ||= requestAnimationFrame(() => { frame = 0; draw(); }); };

    function panBy(dx, dy) {
        const point = project(center.lat, center.lon, zoom);
        center = unproject(point.x - dx, point.y - dy, zoom);
        pending = true;
        redraw();
    }

    /** Memperbesar tanpa memindahkan titik di bawah jari atau kursor. */
    function zoomTo(next, anchor = null) {
        const target = clamp(Math.round(next), MIN_ZOOM, maxZoom);
        if (target === zoom) return;
        if (anchor) {
            const point = project(center.lat, center.lon, zoom);
            const offset = { x: anchor.x - view.clientWidth / 2, y: anchor.y - view.clientHeight / 2 };
            const scale = 2 ** (target - zoom);
            center = unproject((point.x + offset.x) * scale - offset.x, (point.y + offset.y) * scale - offset.y, target);
            pending = true;
        }
        zoom = target;
        redraw();
    }

    function jumpTo(point, nextZoom) {
        center = { lat: point.lat, lon: point.lon };
        zoom = clamp(nextZoom, MIN_ZOOM, maxZoom);
        view.classList.remove('jump');
        void view.offsetWidth;
        view.classList.add('jump');
        redraw();
    }

    const pointers = new Map();
    let pinch = null;
    let glide = 0;
    let speed = { x: 0, y: 0, at: 0 };
    const localPoint = (event) => {
        const box = view.getBoundingClientRect();
        return { x: event.clientX - box.left, y: event.clientY - box.top };
    };

    view.addEventListener('pointerdown', (event) => {
        if (isSet() || (event.pointerType === 'mouse' && event.button !== 0)) return;
        cancelAnimationFrame(glide);
        view.setPointerCapture(event.pointerId);
        pointers.set(event.pointerId, localPoint(event));
        speed = { x: 0, y: 0, at: event.timeStamp };
        root.classList.add('moving');
        if (pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            pinch = { span: Math.hypot(a.x - b.x, a.y - b.y), zoom };
        }
    });

    view.addEventListener('pointermove', (event) => {
        const before = pointers.get(event.pointerId);
        if (!before) return;
        const now = localPoint(event);
        pointers.set(event.pointerId, now);

        if (pointers.size === 2 && pinch) {
            const [a, b] = [...pointers.values()];
            const ratio = Math.hypot(a.x - b.x, a.y - b.y) / pinch.span;
            zoomTo(pinch.zoom + Math.log2(ratio) * 1.4, { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 });
            return;
        }
        if (pointers.size > 1) return;

        const time = Math.max(8, event.timeStamp - speed.at);
        speed = { x: (now.x - before.x) / time, y: (now.y - before.y) / time, at: event.timeStamp };
        panBy(now.x - before.x, now.y - before.y);
    });

    const release = (event) => {
        if (!pointers.delete(event.pointerId)) return;
        if (pointers.size < 2) pinch = null;
        if (pointers.size > 0) return;

        const settle = () => { root.classList.remove('moving'); describe(); };
        const isFlick = event.type === 'pointerup' && event.timeStamp - speed.at < 60 && Math.hypot(speed.x, speed.y) > 0.25;
        if (!isFlick || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            settle();
            return;
        }
        // Jentikan paling cepat pun hanya meluncur sekitar setengah layar, supaya rumahnya tidak hilang dari pandangan.
        const limit = Math.min(1, 1.2 / Math.hypot(speed.x, speed.y));
        speed.x *= limit;
        speed.y *= limit;
        let last = performance.now();
        const step = (time) => {
            const passed = time - last;
            last = time;
            panBy(speed.x * passed, speed.y * passed);
            const drag = 0.994 ** passed;
            speed.x *= drag;
            speed.y *= drag;
            if (Math.hypot(speed.x, speed.y) > 0.03) glide = requestAnimationFrame(step);
            else settle();
        };
        glide = requestAnimationFrame(step);
    };
    view.addEventListener('pointerup', release);
    view.addEventListener('pointercancel', release);

    view.addEventListener('dblclick', (event) => {
        if (!isSet()) zoomTo(zoom + 1, localPoint(event));
    });

    // Roda tetikus hanya memperbesar bila peta sudah dipegang; selain itu halaman tetap bergulir.
    let wheel = 0;
    view.addEventListener('wheel', (event) => {
        if (isSet() || (!event.ctrlKey && document.activeElement !== view)) return;
        event.preventDefault();
        wheel += event.deltaY * (event.deltaMode ? 30 : 1);
        if (Math.abs(wheel) < 60) return;
        zoomTo(zoom - Math.sign(wheel), localPoint(event));
        wheel = 0;
    }, { passive: false });

    view.addEventListener('keydown', (event) => {
        if (isSet()) return;
        const step = event.shiftKey ? 80 : 20;
        const moves = { ArrowUp: [0, step], ArrowDown: [0, -step], ArrowLeft: [step, 0], ArrowRight: [-step, 0] };
        if (moves[event.key]) panBy(...moves[event.key]);
        else if (event.key === '+' || event.key === '=') zoomTo(zoom + 1);
        else if (event.key === '-') zoomTo(zoom - 1);
        else return;
        event.preventDefault();
        describe();
    });

    root.querySelectorAll('[data-zoom]').forEach((button) => {
        button.addEventListener('click', () => zoomTo(zoom + Number(button.dataset.zoom)));
    });

    // ---- Titik yang dipakai ----------------------------------------------
    function describe() {
        const km = hasCampus ? distanceKm(center, campus) : null;
        if (isSet()) {
            const away = village ? distanceKm(center, village) : 0;
            root.classList.toggle('doubt', away > FAR_FROM_VILLAGE_KM || km > MAX_DISTANCE_KM);
            if (km > MAX_DISTANCE_KM) {
                say(`Titik ini ${kmText(km)} dari madrasah, terlalu jauh untuk disimpan. Tekan Ubah titik dan periksa letaknya.`);
                return;
            }
            say(away > FAR_FROM_VILLAGE_KM
                ? `Titik ini ${kmText(away)} dari ${village.name}. Kalau keliru, tekan Ubah titik.`
                : `Titik rumah terpasang${km === null ? '' : `, ${kmText(km)} dari madrasah`}.`);
            return;
        }
        root.classList.remove('doubt');
        if (root.dataset.spare !== undefined) say('Gambar peta sedang tidak bisa dimuat. Pakai lokasi HP, atau tulis angka koordinat di bawah.');
        else if (pending) say('Kalau pin sudah tepat di rumah, tekan Pakai titik ini.');
        else if (readInputs()) say('Geser peta sampai pin tepat di rumah, lalu tekan Pakai titik ini.');
        else if (village) say(`Peta ada di ${village.name}. Geser sampai pin tepat di rumah.`);
        else say('Pilih desa atau kelurahan di atas, atau geser peta ke daerah rumah.');
    }

    function setMode(mode) {
        root.dataset.mode = mode;
        cancelAnimationFrame(glide);
        root.classList.remove('moving');
        describe();
    }

    function readInputs() {
        const point = { lat: Number(latitude.value), lon: Number(longitude.value) };
        const isValid = latitude.value !== '' && longitude.value !== ''
            && Math.abs(point.lat) <= 90 && Math.abs(point.lon) <= 180;
        return isValid ? point : null;
    }

    function store(point) {
        latitude.value = point.lat.toFixed(6);
        longitude.value = point.lon.toFixed(6);
        if (hasCampus) distance.value = distanceKm(point, campus).toFixed(2);
        document.getElementById('location-error')?.remove();
        // Draf otomatis membaca perubahan isian dari peristiwa ini.
        latitude.dispatchEvent(new Event('change', { bubbles: true }));
    }

    confirmButton.addEventListener('click', () => {
        if (zoom < SAFE_ZOOM) {
            zoomTo(SAFE_ZOOM + 1);
            say('Petanya sudah didekatkan. Geser lagi sampai pin tepat di rumah, lalu tekan Pakai titik ini.');
            return;
        }
        pending = false;
        store(center);
        setMode('set');
        changeButton.focus({ preventScroll: true });
    });

    changeButton.addEventListener('click', () => {
        if (zoom < SAFE_ZOOM) zoomTo(HOUSE_ZOOM);
        setMode('move');
        view.focus({ preventScroll: true });
    });

    const readManual = () => {
        const point = readInputs();
        if (!point) return;
        pending = false;
        if (hasCampus) distance.value = distanceKm(point, campus).toFixed(2);
        jumpTo(point, HOUSE_ZOOM);
        setMode('set');
    };
    latitude.addEventListener('input', readManual);
    longitude.addEventListener('input', readManual);

    /** Peta hanya dipindahkan; titiknya tetap baru dipakai setelah wali menekan "Pakai titik ini". */
    function locate(isAutomatic = false) {
        if (locateButton.disabled) return;
        if (!navigator.geolocation) {
            say('HP atau browser ini tidak bisa memberi lokasi. Geser petanya saja.');
            return;
        }
        locateButton.disabled = true;
        locateButton.classList.add('wait');
        say('Mencari lokasi HP ini…');
        const done = () => { locateButton.disabled = false; locateButton.classList.remove('wait'); };
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            done();
            // Wali sudah menggeser peta atau memasang titik selagi lokasi dicari.
            if (isAutomatic && (isSet() || pending)) {
                describe();
                return;
            }
            setMode('move');
            pending = true;
            jumpTo({ lat: coords.latitude, lon: coords.longitude }, HOUSE_ZOOM);
            if (coords.accuracy > 200) say('Lokasi HP kurang tepat. Geser peta sampai pin di rumah, lalu tekan Pakai titik ini.');
            else if (isAutomatic) say('Peta dibuka di lokasi HP ini. Kalau Anda tidak sedang di rumah, geser petanya dulu. Lalu tekan Pakai titik ini.');
            else say('Peta sudah di lokasi HP. Rapikan letak pin, lalu tekan Pakai titik ini.');
        }, (error) => {
            done();
            if (isAutomatic) {
                describe();
                return;
            }
            say({
                [error.PERMISSION_DENIED]: 'Izin lokasi ditolak. Tidak apa-apa, geser petanya saja.',
                [error.TIMEOUT]: 'Lokasi terlalu lama dicari. Coba lagi, atau geser petanya saja.',
            }[error.code] ?? 'Lokasi HP tidak ditemukan. Geser petanya saja.');
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    }
    locateButton.addEventListener('click', () => locate());

    // Bila izin lokasi sudah diberikan, atau baru dinyalakan selagi halaman terbuka, peta langsung menuju ke sana.
    async function locateWhenAllowed() {
        try {
            const permission = await navigator.permissions.query({ name: 'geolocation' });
            const start = () => { if (permission.state === 'granted' && !isSet() && !pending) locate(true); };
            permission.addEventListener('change', start);
            start();
        } catch { /* Browser lama tidak bisa ditanya; tombolnya tetap ada. */ }
    }

    // ---- Wilayah yang dipilih --------------------------------------------
    const regionFiles = new Map();
    async function centerOf(code) {
        const regency = code.slice(0, 4);
        if (regency.length < 4) return null;
        if (!regionFiles.has(regency)) {
            regionFiles.set(regency, fetch(`${root.dataset.regionsUrl}/${regency}.json`, { credentials: 'same-origin' })
                .then((response) => (response.ok ? response.json() : Promise.reject(new Error('titik wilayah tidak ada'))))
                .catch(() => { regionFiles.delete(regency); return {}; }));
        }
        const point = (await regionFiles.get(regency))[code];
        return point ? { lat: point[0], lon: point[1] } : null;
    }

    let regionTurn = 0;
    region?.addEventListener('regionchange', async ({ detail }) => {
        const turn = regionTurn += 1;
        village = null;
        const point = detail.code ? await centerOf(detail.code) : null;
        if (!point || turn !== regionTurn) return;
        if (detail.level === 'kelurahan') village = { ...point, name: detail.name };
        const wasSet = isSet();
        pending = wasSet;
        setMode('move');
        jumpTo(point, { city: 12, kecamatan: 13, kelurahan: VILLAGE_ZOOM }[detail.level] ?? 10);
        if (wasSet) say(`Wilayah berubah, jadi peta pindah ke ${detail.name}. Pasang lagi titik rumahnya.`);
        else describe();
    });

    async function openStoredRegion() {
        const stored = ['kelurahan', 'kecamatan', 'city']
            .map((level) => ({ level, select: region?.querySelector(`[data-region-level="${level}"]`) }))
            .map(({ level, select }) => ({ level, code: select?.dataset.initialCode || select?.value, name: select?.dataset.initialName }))
            .find(({ code }) => code);
        const point = stored ? await centerOf(stored.code) : null;
        if (!point) return;
        if (stored.level === 'kelurahan') village = { ...point, name: stored.name };
        if (!isSet() && !pending) jumpTo(point, { city: 12, kecamatan: 13, kelurahan: VILLAGE_ZOOM }[stored.level]);
        describe();
    }

    // Titik yang belum dipasang tidak boleh ikut hilang diam-diam saat disimpan.
    form.addEventListener('submit', (event) => {
        // Data lama yang sudah punya jarak tetap boleh disimpan tanpa memasang titik.
        if (isSet() || (!pending && (readInputs() || distance.value !== ''))) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        root.scrollIntoView({ block: 'center', behavior: 'smooth' });
        root.classList.add('ask');
        setTimeout(() => root.classList.remove('ask'), 1600);
        say('Titik rumah belum dipasang. Tekan Pakai titik ini, lalu simpan lagi.');
        confirmButton.focus({ preventScroll: true });
    }, { capture: true });

    // ---- Mulai -----------------------------------------------------------
    const storedPoint = readInputs();
    if (storedPoint) {
        center = storedPoint;
        zoom = HOUSE_ZOOM;
    } else {
        root.dataset.mode = 'move';
    }
    if (!tileUrl) showSpare();
    new ResizeObserver(redraw).observe(view);
    manual.addEventListener('toggle', redraw);
    draw();
    describe();
    openStoredRegion();
    // Data lama yang hanya punya jarak tetap bisa disimpan tanpa memasang titik.
    if (!storedPoint && distance.value === '') locateWhenAllowed();
}

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('distance-locator');
    if (root) setupPicker(root);
});
