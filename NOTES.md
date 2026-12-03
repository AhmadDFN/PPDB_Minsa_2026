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
