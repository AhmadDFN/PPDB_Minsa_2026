# Midnight Cinema Editorial

- [x] Pembuka persentase sekali per sesi
- [x] Hero tipografis dengan elemen bergerak
- [x] Alur lima tahap dipin
- [x] Marquee kontinu
- [x] Menu layar penuh bernomor
- [x] Daftar interaktif bernomor
- [x] Galeri snap dan ilustrasi cadangan
- [x] Counter, reveal, magnet desktop dan press
- [x] Peta titik kampus dan label ID/EN
- [x] Bar bawah mengikuti arah scroll

Foto lokal opsional: media/{kelas,tahfidz,sains,digital}.webp. Gambar garis bawaan adalah ilustrasi orisinal.

## CONFIG sebelum publikasi
- `tahunBerdiri`: [ISI: tahun berdiri resmi]
- `sk`: [ISI: nomor SK pendirian]
- `verifikasi`: [ISI: tanggal tahap verifikasi]
- `tes`: [ISI: tanggal tes atau wawancara]
- `pengumuman`: [ISI: tanggal pengumuman]
- `kuotaUnggulan`: [ISI: kuota Unggulan]
- `kuotaReguler`: [ISI: kuota Reguler]
- `kebijakan`: [ISI: kebijakan verifikasi setelah batas pendaftaran]
- `kepala`: [ISI: nama Kepala Madrasah]
- `foto`: [ISI: foto madrasah]
- `testimoni`: [ISI: testimoni dengan izin]
- `prestasi`: [ISI: prestasi terverifikasi]
- `luas`: [ISI: luas tanah]
- `ruang`: [ISI: jumlah ruang kelas]

`tampilkanKlaimBelumVerifikasi`: false. Aktifkan hanya setelah bukti dan persetujuan publikasi tersedia. `ptsp.libur`: 25 Desember 2026; lengkapi hari libur lain sesuai kalender layanan. `batas`: 27 Desember 2026 pukul 23.59 WIB. Kuota dan kebijakan layanan pascapenutupan tidak ditebak.

Tautan daftar/masuk sesuai brief. Repo sebelumnya mencatat domain tersebut sebagai lingkungan uji; konfirmasikan tujuan produksi sebelum publikasi dan jangan gunakan data siswa asli di lingkungan uji.

Cek batas WIB dari konsol browser: `console.assert(service(new Date("2026-12-25T08:00:00+07:00")).includes("Senin"))`.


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
