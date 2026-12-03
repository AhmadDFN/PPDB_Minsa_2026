# Warm Storybook · Buku keluarga Minsatama

Sampul krem berbintik, jilid hijau dan ilustrasi potong-kertas mengantar keluarga dari rumah menuju kelas. Piko adalah burung hantu berpeci pembawa buku, digambar khusus dalam SVG inline. Ilustrasi madrasah bukan foto atau denah faktual.

## Sepuluh momen yang tersedia
1. Basmalah saat sampul dibuka (1 detik; sekali per sesi, tidak menangkap input).
2. Hero 100svh, tiga baris judul muncul bertahap, Piko bergerak di sampul.
3. Lima tahap alur menempel; jalur tergambar dan Piko berjalan mengikuti gulir. Mode pengurangan gerak menampilkan daftar biasa.
4. Pita salam bergerak tanpa ujung.
5. Daftar isi layar penuh bernomor, dibuka dengan sapuan lingkaran.
6. Pertanyaan bernomor disorot saat diarahkan; ketuk untuk membuka jawaban.
7. Galeri koleksi digital bergeser dengan scroll snap, nomor koleksi, dan ilustrasi cadangan.
8. Penghitung pengabdian, judul muncul per baris, tombol magnetik pada pointer presisi dan umpan balik tekan.
9. Tiket program berubah sisi; stiker bergoyang; doa belajar; Piko memberi progres berkas dengan konfeti ketika empat berkas wajib lengkap.
10. Bar Daftar dan WhatsApp menyelinap saat gulir turun dan kembali ketika gulir berhenti atau naik.

## Data untuk panitia
Objek `CONFIG` di akhir HTML memuat jam, hari, libur PTSP, batas pendaftaran, serta `[ISI]`: tahun berdiri resmi, SK, tanggal verifikasi/tes/pengumuman, kuota tiap program, kebijakan akhir periode, kepala madrasah, foto, testimoni, prestasi, luas, dan jumlah kelas. `tampilkanKlaimBelumVerifikasi` default `false`. Konfirmasi data sebelum terbit. Letakkan foto asli di `media/{kelas,moodle,pustaka,raport}.webp`. Logo tersedia melalui `/images/logo-minsatama.png`, dengan monogram M1 sebagai cadangan.

## QA dan selector
Chrome headless via file lokal tanpa server, dengan font eksternal diblokir: menu dan Esc, gerbang dan pilihan Reguler, jumlah dokumen Reguler, persistensi centang setelah muat ulang, serta perubahan tahap 01/03/05 lulus. Lebar dokumen sama dengan viewport pada 360×740, 390×844, 430×932, dan 1280×820. Tidak ada exception JavaScript pada rangkaian tersebut. Screenshot dan HTTP ditangani induk.

- Menu: `#menu`, panel `dialog.menuMode[open]`
- Gerbang: `.intro [data-gate]`, panel `dialog[open] #gateway`, tutup `#close`
- Alur: `#pin`, halaman menempel `#pin .page`, tahap `#pageNo`; gulir sekitar 0%, 50%, 100% dari jarak pin efektif.
- Lokasi: `#lokasi`, badge `#lokasi .live`
- Cek cepat di konsol sesudah membuka halaman: `console.assert(document.querySelectorAll('.flow li').length === 5 && document.documentElement.scrollWidth === innerWidth)`.


## Acuan isi dan alur

- Mengikuti `docs/tasks/01-prd-dan-alur-terbaru.md`: sistem pendaftaran tidak menetapkan seleksi, ranking, kelulusan/penolakan, atau kuota pendaftaran.
- Alur membedakan submit dengan bukti QR tanpa nomor, pengesahan panitia dan nomor `YYNNNN`, pemetaan serta pengiriman jadwal oleh panitia, pemeriksaan dokumen asli sebelum wawancara, dan wawancara tanpa keputusan kelulusan.
- Detail program, periode, SLA, biaya, dan jadwal yang tidak didukung sumber ditampilkan sebagai `[ISI: ...]`. PRD adalah rancangan, bukan bukti implementasi.
- Desain, komposisi visual, dan ilustrasi varian dipertahankan.

## Pembaruan audit & pratinjau statis

- Target countdown yang diminta: `2027-07-01T00:00:01+07:00` (WIB). Ini target hitung mundur, bukan tanggal resmi pembukaan/penutupan PMBM. Jangan gunakan timer untuk menyembunyikan CTA atau menandai pendaftaran tutup.
- Subdomain memuat landing statis dengan login visual calon murid/admin. Semua input dan tombol login sengaja disabled; tidak mengirim data dan tidak mengautentikasi. Jangan tampilkan sebagai layanan login aktif.
- Foto `.webp` tidak tersedia di worktree. Static export mengandalkan ilustrasi SVG orisinal yang sudah ada, dengan label ilustrasi; jangan menyebutnya foto madrasah. Logo resmi disalin ke `deploy/static/images/logo-minsatama.png`.
- Export statis tidak memuat route Laravel atau backend.
- Uji browser lokal pada 360, 390, 430, 768, 1440 px: countdown berubah per detik, dialog/tab berfungsi, Escape menutup dialog, tidak ada horizontal overflow atau JS error.
- Hostinger auto-deploy diikat ke branch `publish/desainN`. Desain3 terverifikasi HTTP 200; desain1/2 menampilkan challenge WAF 403 di browser otomatis dan perlu pemeriksaan manual tanpa menurunkan perlindungan.
- Sumber resmi yang ditemukan hanya menyajikan jadwal PMBM 2026/2027 yang telah lewat; jadwal 2027/2028 belum ditemukan.
