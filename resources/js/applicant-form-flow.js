/**
 * Alur formulir wali: layar "Menyimpan" saat pindah langkah, tautan dari
 * ringkasan galat, dan isian yang hanya muncul bila diperlukan.
 */
document.addEventListener('DOMContentLoaded', () => {
    const page = document.querySelector('.ap-form');
    if (!page) return;

    // ---- Layar tunggu ----------------------------------------------------
    const busy = document.getElementById('form-busy');
    const title = document.getElementById('form-busy-title');
    const note = document.getElementById('form-busy-note');
    let slowTimer;

    const hide = () => {
        clearTimeout(slowTimer);
        busy.hidden = true;
    };

    // Didengar paling akhir: pemeriksa peta dan draf otomatis bisa membatalkan pengiriman lebih dulu.
    window.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !page.contains(form)) return;
        if (!busy.hidden) {
            event.preventDefault();
            return;
        }
        const goesOn = event.submitter?.value === 'next';
        title.textContent = form.dataset.busy ?? `Menyimpan ${page.dataset.stepName}…`;
        note.textContent = goesOn && page.dataset.nextName ? `Sesudah ini: ${page.dataset.nextName}` : 'Jangan tutup halaman ini.';
        busy.hidden = false;
        slowTimer = setTimeout(() => {
            note.textContent = 'Sambungan sedang lambat. Tunggu sebentar, jangan tutup halaman ini.';
        }, 10000);
    });
    window.addEventListener('pageshow', hide);

    // ---- Ringkasan galat -------------------------------------------------
    const summary = document.getElementById('form-error-summary');
    summary?.focus();
    summary?.addEventListener('click', (event) => {
        const link = event.target.closest('a[href^="#"]');
        if (!link) return;
        const name = decodeURIComponent(link.hash.slice(1));
        const isPin = ['latitude', 'longitude', 'distance_to_school_km'].includes(name);
        const target = isPin
            ? document.getElementById('distance-locator')
            : document.getElementById(name) ?? page.querySelector(`[name="${CSS.escape(name)}"]`);
        if (!target) return;
        event.preventDefault();
        target.scrollIntoView({ block: 'center' });
        (isPin ? document.getElementById('location-map') : target).focus({ preventScroll: true });
    });

    // ---- NISN ------------------------------------------------------------
    const noNisn = document.getElementById('nisn_unavailable');
    const nisn = document.getElementById('nisn');
    if (noNisn && nisn) {
        const box = document.getElementById('nisn-box');
        const nisnNote = document.getElementById('nisn-note');
        const sync = () => {
            nisn.required = !noNisn.checked;
            nisn.disabled = noNisn.checked;
            box.classList.toggle('off', noNisn.checked);
            nisnNote.textContent = noNisn.checked ? nisnNote.dataset.none : nisnNote.dataset.has;
        };
        noNisn.addEventListener('change', sync);
        sync();
    }

    // ---- "Lainnya" -------------------------------------------------------
    page.querySelectorAll('select[data-other]').forEach((select) => {
        const other = document.getElementById(select.dataset.other);
        const sync = () => {
            const isOther = select.value === 'Lainnya';
            other.parentElement.hidden = !isOther;
            other.required = isOther;
        };
        select.addEventListener('change', sync);
        sync();
    });
});
