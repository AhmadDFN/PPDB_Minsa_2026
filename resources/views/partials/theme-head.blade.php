{{-- Tanpa pilihan tersimpan, tampilan mengikuti sistem. Dijalankan sebelum halaman digambar supaya tidak berkedip. --}}
<meta name="color-scheme" content="light dark">
<script>
    try {
        const theme = localStorage.getItem('ppdbm-theme');
        if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme;
    } catch {}
</script>
