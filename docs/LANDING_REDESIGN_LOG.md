# Catatan Perubahan Desain Landing Page PPDB MIN 1 Kota Madiun

## Tanggal: 29 November 2026

---

## Ringkasan

Redesign total landing page (welcome.blade.php) dari tema dark glassmorphism neon menjadi **"Cinematic Madrasah"**, dark canvas emerald dengan konten kaya berbasis riset mendalam tentang MIN 1 Kota Madiun.

---

## Perubahan Utama

### 1. Tema Visual Baru: "Cinematic Madrasah"

- **Canvas**: Deep emerald-black gradient (#060E0C) dengan ambient gradient orbs (emerald, amber, teal) yang subtle
- **Palet**: Emerald #0B6E3F primary, gold #F2C94C accent, teal #0F7FA3 secondary
- **Tipografi**: Plus Jakarta Sans (sudah di vite.config.js), Space Mono untuk countdown/counters
- **Motion**: Scroll-triggered storytelling dengan IntersectionObserver, animated number counters, scroll progress bar, staggered reveal
- **Anti-pattern dihilangkan**: glassmorphism berlebihan, cyber-grid, neon gradient, shimmer, 3D tilt, animate-ping dekoratif

### 2. Section Baru Berdasarkan Riset Mendalam

Riset dilakukan via web search ke sumber resmi: min1kotamadiun.sch.id, Kemendikdasmen, Kemenag Jatim, jurnal akademik, dan dokumen sejarah madrasah.

#### a. Stats Counters (Baru)
Counter animasi yang menghitung naik saat scroll:
- **1948** - Tahun berdiri (MI Tarbiyyatul Islamiyyah)
- **34** - Ruang kelas (ber-AC, LCD proyektor)
- **6021** - m² luas tanah kampus utama
- **A** - Akreditasi BAN-S/M

#### b. Profil & Sejarah (Baru)
Narasi sejarah lengkap berdasarkan sumber:
- Berdiri 1 Januari 1948 sebagai MI Tarbiyyatul Islamiyyah
- SK Menteri Agama No. 202/Kep/1970 (10 Sept 1970) - penegerian
- KMA No. 679/2016 - perubahan nama menjadi MIN 1 Kota Madiun
- NPSN 60720864, Kementerian Agama RI
- Detail dua kampus (Sitinggil + Kapten Tendean)

#### c. Ekosistem Digital (Baru)
Section showcase transformasi digital madrasah:
- **Jari Cerdik** - inovasi konten digital siswa, nominasi WSIS Prizes 2022 (ITU)
- **E-Learning Moodle** - platform pembelajaran daring
- **Perpustakaan Digital** - akses koleksi online
- **Raport Digital Madrasah** - sistem penilaian terintegrasi

#### d. Al-Qur'an Center (Baru)
Program Al-Qur'an berdasarkan berita Kemenag Jatim:
- **Munaqosyah** Tartil & Tahfidz (Juz 1, 28, 29, 30) - 134 siswa per gelombang
- **Imtihan** dengan Ummi Foundation Surabaya
- **Khotmul Qur'an** - khataman bersama

### 3. Section yang Diperbaiki

#### Hero
- Logo MIN ditampilkan prominent (bukan hanya di navbar)
- Headline baru: "Cetak Generasi Qur'ani, Cerdas, & Berakhlak Digital"
- Subjudul menyebut tahun berdiri 1948 dan akreditasi A
- Countdown timer dengan font monospace

#### Program Kelas
- Kartu Unggulan: detail Kurikulum Plus lengkap (Tartil 8 JP, Tahfidz 3 JP, B. Inggris 4 JP, Olimpiade 4 JP, Musical Class, Smart Classroom)
- Kartu Reguler: Kurikulum Merdeka + Kemenag, pembiasaan ibadah, tahfidz Juz 30

#### Alur PPDB & Wawancara
- Tab switcher Unggulan/Reguler tetap
- Step 4 Unggulan sekarang menyebut "Wawancara" explicitly
- Step 4 Reguler menyebut "Observasi & Wawancara"
- Tabel jadwal disederhanakan

#### Lokasi & PTSP
- 3 kartu: Kampus Utama, Kampus 2, Kontak
- Website resmi min1kotamadiun.sch.id ditambahkan

#### FAQ
- Disederhanakan jadi 3 pertanyaan inti (map fisik, dokumen, beda program)
- Dipindah ke section Lokasi (gabung)

### 4. Teknologi & Animasi

- **Scroll Progress Bar**: Bar gradient di top page yang mengikuti scroll position
- **IntersectionObserver**: Reveal animation dengan stagger delay (reveal-delay-1 s/d 5)
- **Animated Counters**: Stats counter yang menghitung dari 0 ke target saat masuk viewport
- **Float Animation**: Subtle float pada ambient orbs (6s ease-in-out infinite)
- **Pulse Glow**: Status dot di badge hero (2s ease-in-out)
- **Interactive Card Hover**: translateY(-4px) + shadow intensify
- **Glass Navbar**: Sticky dengan backdrop-blur (1 elemen saja, dose cap)
- **prefers-reduced-motion**: Semua animasi disabled, counters langsung ke final value

### 5. Favicon dan Logo

- Favicon: logo MIN 1 Kota Madiun (images/logo-minsatama.png)
- Logo ditampilkan di: navbar, hero section (w-20/w-24), footer, kedua modal

### 6. Blade Directive yang Dipertahankan

Semua directive Laravel/Blade tetap utuh:
- @vite, @auth/@else/@endauth, @csrf, @json
- {{ route('login') }}, {{ route('register') }}, {{ route('admin.dashboard') }}, {{ route('applicant.dashboard') }}, {{ route('logout') }}, {{ route('admin.logout') }}
- {{ asset('images/logo-minsatama.png') }}, {{ asset('favicon.svg') }}
- {{ $activePeriod->academic_year }}, {{ $activePeriod?->end_date }}
- {{ csrf_token() }}, {{ date('Y') }}, {{ app()->getLocale() }}
- @if ($activePeriod?->end_date), @if (auth()->user()->isAdmin())

### 7. Section ID

- #beranda (hero)
- #profil (profil & sejarah) - BARU
- #program (program kelas)
- #digital (ekosistem digital) - BARU
- #quran (al-qur'an center) - BARU
- #alur-jadwal (alur & jadwal)
- #lokasi (lokasi & PTSP + FAQ)
- #faq (FAQ, nested di section lokasi)

### 8. JS Functions

- toggleMobileMenu() - mobile nav
- updateCountdown() - countdown timer
- switchAlurTab() - tab switcher Unggulan/Reguler
- toggleFaq() - FAQ accordion
- openPortalModal()/closePortalModal() - modal gerbang
- openDocModal()/closeDocModal() - modal checklist
- IntersectionObserver untuk .reveal
- IntersectionObserver untuk .count-up[data-count]
- Scroll listener untuk #scrollProgress

---

## File yang Berubah

| File | Perubahan |
|------|-----------|
| resources/views/welcome.blade.php | Full rewrite dari nol (64KB, ~900 baris) |

## Sumber Riset

1. min1kotamadiun.sch.id - website resmi madrasah
2. Kemendikdasmen referensi.data - NPSN 60720864, data resmi
3. Kemenag Jatim (jatim.kemenag.go.id) - berita munaqosyah, imtihan, khotmul qur'an
4. SlideShare dokumen sejarah MIN 1 Madiun (1948, SK 1970, KMA 2016)
5. Jurnal akademik IAIN Ponorogo - strategi peningkatan kualitas
6. ITU WSIS Prizes 2022 - Jari Cerdik project
7. Jurnal UIN Sunan Kalijaga - MIN 1 Kota Madiun sebagai madrasah literat

---

## Catatan

- Desain ini fokus pada landing page saja. Portal applicant dan admin sudah di-update ke dark canvas di commit sebelumnya.
- calm-academic.css masih ada di disk tetapi tidak di-import. Dapat dihapus.
- Test LandingPeriodCardTest mungkin perlu update selector jika ada perubahan struktur HTML yang signifikan.
