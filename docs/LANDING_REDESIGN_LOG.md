# Catatan Perubahan Desain Landing Page PPDB MIN 1 Kota Madiun

## Versi 3: GSAP + Lenis + Modern Web Guidance (29 November 2026)

---

## Ringkasan

Upgrade landing page dari vanilla IntersectionObserver ke **GSAP ScrollTrigger + Lenis Smooth Scroll**, dengan best practices dari **modern-web-guidance** (GoogleChrome). Login dan register pages direstyle untuk selaras dengan landing.

---

## Teknologi Baru

### GSAP + ScrollTrigger
- Library: `gsap` npm package
- Skill: `gsap-core`, `gsap-scrolltrigger`
- Digunakan untuk: hero entrance timeline, section reveals, staggered grid animations, parallax orbs, animated counters, navbar shrink on scroll
- Sync dengan Lenis via `gsap.ticker.add()`

### Lenis Smooth Scroll
- Library: `lenis` npm package
- Duration 1.2s, exponential easing
- Anchor link smooth scroll via `lenis.scrollTo()`

### Modern Web Guidance
- Guides: `scroll-entry-exit-effects`, `motion`, `scroll-progress-indicator`, `scrollytelling`
- Key practices: animate only transform/opacity, prefers-reduced-motion opt-in pattern, scroll progress CSS-native with JS fallback, fetchpriority high on hero image

---

## File yang Berubah

| File | Perubahan |
|------|-----------|
| resources/js/landing.js | BARU: GSAP + ScrollTrigger + Lenis |
| vite.config.js | Added landing.js entry point |
| resources/views/welcome.blade.php | Full rewrite: GSAP data-* attributes |
| resources/views/auth/applicant-login.blade.php | Full rewrite: dark canvas theme |
| resources/views/auth/applicant-register.blade.php | Full rewrite: dark canvas theme |
| resources/views/components/layouts/app.blade.php | Favicon PNG logo MIN |
| resources/views/components/layouts/applicant.blade.php | Favicon PNG logo MIN |
| package.json | Added: gsap, lenis |
