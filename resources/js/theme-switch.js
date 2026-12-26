/** Pilihan Ikuti sistem / Terang / Gelap. Warnanya sendiri diatur di resources/css/theme.css. */
const KEY = 'ppdbm-theme';
const root = document.documentElement;

function apply(theme) {
    if (theme === 'light' || theme === 'dark') root.dataset.theme = theme;
    else delete root.dataset.theme;
    document.querySelectorAll('[data-theme-switch]').forEach((select) => {
        select.value = root.dataset.theme ?? 'system';
    });
}

document.addEventListener('change', (event) => {
    if (!event.target.matches?.('[data-theme-switch]')) return;
    const theme = event.target.value;
    apply(theme);
    try {
        if (theme === 'system') localStorage.removeItem(KEY);
        else localStorage.setItem(KEY, theme);
    } catch { /* Penyimpanan browser dimatikan: pilihan berlaku di halaman ini saja. */ }
});

// Tab lain ikut berganti.
window.addEventListener('storage', (event) => {
    if (event.key === KEY) apply(event.newValue);
});

document.addEventListener('DOMContentLoaded', () => apply(root.dataset.theme));
// Browser bisa mengembalikan nilai <select> lama saat tombol Kembali ditekan.
window.addEventListener('pageshow', () => apply(root.dataset.theme));
