/**
 * PPDB Minsatama — Landing Page JavaScript
 * GSAP ScrollTrigger + Lenis Smooth Scroll
 * Powered by modern-web-guidance best practices
 */

import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';

gsap.registerPlugin(ScrollTrigger);

// Tahun (data-count-plain) ditulis tanpa pemisah ribuan.
const formatCount = (el, value) => ('countPlain' in el.dataset ? String(value) : value.toLocaleString('id-ID'));

document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // =========================================================
    // 1. Lenis Smooth Scroll (skipped if reduced-motion)
    // =========================================================
    let lenis = null;

    if (!prefersReducedMotion) {
        lenis = new Lenis({
            duration: 1.2,
            easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
            smoothWheel: true,
            touchMultiplier: 1.5,
        });

        // Sync Lenis with GSAP ScrollTrigger
        lenis.on('scroll', ScrollTrigger.update);

        gsap.ticker.add((time) => {
            lenis.raf(time * 1000);
        });

        gsap.ticker.lagSmoothing(0);

        // Anchor link smooth scroll via Lenis
        document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
            anchor.addEventListener('click', (e) => {
                const targetId = anchor.getAttribute('href');
                if (targetId && targetId.length > 1) {
                    const target = document.querySelector(targetId);
                    if (target) {
                        e.preventDefault();
                        lenis.scrollTo(target, { offset: -80, duration: 1.5 });
                    }
                }
            });
        });
    }

    // =========================================================
    // 2. Scroll Progress Bar (CSS-native with JS fallback)
    // =========================================================
    const progressBar = document.getElementById('scrollProgress');
    if (progressBar && !prefersReducedMotion) {
        if (!CSS.supports('animation-timeline', 'scroll()')) {
            // JS fallback for browsers without scroll-driven animations
            window.addEventListener('scroll', () => {
                const scrollable = document.documentElement.scrollHeight - window.innerHeight;
                const scrolled = window.scrollY;
                if (scrollable > 0) {
                    progressBar.style.width = (scrolled / scrollable * 100) + '%';
                }
            }, { passive: true });
        }
    }

    // =========================================================
    // 3. GSAP ScrollTrigger Animations
    // =========================================================
    if (!prefersReducedMotion) {
        // Hero entrance timeline
        const heroTl = gsap.timeline({ defaults: { ease: 'power3.out' } });
        const heroElements = document.querySelectorAll('[data-hero-anim]');
        if (heroElements.length > 0) {
            heroTl.from(heroElements, {
                y: 40,
                opacity: 0,
                duration: 0.8,
                stagger: 0.15,
            });
        }
        const heroVisual = document.querySelector('[data-hero-visual]');
        if (heroVisual) {
            heroTl.from(heroVisual, { y: 60, opacity: 0, duration: 1, ease: 'power3.out' }, 0.35);
        }

        // Hero console: progress count-up + rotating active step
        const consoleEl = document.querySelector('[data-console-progress]');
        if (consoleEl) {
            const progressProxy = { val: 50 };
            gsap.to(progressProxy, {
                val: 92,
                duration: 2.4,
                delay: 1,
                ease: 'power2.out',
                onUpdate: () => { consoleEl.textContent = Math.round(progressProxy.val); },
            });
            const steps = document.querySelectorAll('[data-console-steps] .step-dot');
            if (steps.length > 1) {
                let idx = 1;
                setInterval(() => {
                    steps.forEach((d, k) => {
                        d.classList.toggle('step-dot--active', k === idx);
                        d.classList.toggle('step-dot--idle', k !== idx);
                    });
                    idx = (idx + 1) % steps.length;
                }, 2600);
            }
        }

        // Section reveals (replaces vanilla IntersectionObserver)
        gsap.utils.toArray('[data-reveal]').forEach((el) => {
            gsap.from(el, {
                y: 50,
                opacity: 0,
                duration: 0.8,
                ease: 'power3.out',
                scrollTrigger: {
                    trigger: el,
                    start: 'top 85%',
                    toggleActions: 'play none none none',
                    once: true,
                },
            });
        });

        // Staggered reveals for grids/lists
        gsap.utils.toArray('[data-reveal-stagger]').forEach((container) => {
            const children = container.children;
            if (children.length > 0) {
                gsap.from(children, {
                    y: 40,
                    opacity: 0,
                    duration: 0.6,
                    ease: 'power2.out',
                    stagger: 0.1,
                    scrollTrigger: {
                        trigger: container,
                        start: 'top 85%',
                        toggleActions: 'play none none none',
                        once: true,
                    },
                });
            }
        });

        // Parallax orbs
        gsap.utils.toArray('[data-parallax]').forEach((el) => {
            const speed = parseFloat(el.dataset.parallax) || 0.3;
            gsap.to(el, {
                y: () => -window.innerHeight * speed,
                ease: 'none',
                scrollTrigger: {
                    trigger: el,
                    start: 'top bottom',
                    end: 'bottom top',
                    scrub: 1,
                },
            });
        });

        // Counter animations
        gsap.utils.toArray('[data-count]').forEach((el) => {
            const target = parseInt(el.dataset.count);
            if (isNaN(target)) return;

            const obj = { val: 0 };
            gsap.to(obj, {
                val: target,
                duration: 2,
                ease: 'power2.out',
                scrollTrigger: {
                    trigger: el,
                    start: 'top 80%',
                    toggleActions: 'play none none none',
                    once: true,
                },
                onUpdate: () => {
                    el.textContent = formatCount(el, Math.floor(obj.val));
                },
            });
        });

        // Navbar shrink on scroll
        const navbar = document.querySelector('header');
        if (navbar) {
            ScrollTrigger.create({
                start: 'top -100',
                end: 99999,
                toggleClass: { className: 'nav-scrolled', targets: navbar },
            });
        }

        // Section background parallax
        gsap.utils.toArray('[data-bg-parallax]').forEach((el) => {
            gsap.fromTo(el,
                { backgroundPositionY: '0%' },
                {
                    backgroundPositionY: '20%',
                    ease: 'none',
                    scrollTrigger: {
                        trigger: el,
                        start: 'top bottom',
                        end: 'bottom top',
                        scrub: 1,
                    },
                }
            );
        });

        // Refresh ScrollTrigger after Lenis is ready
        ScrollTrigger.refresh();
    } else {
        // Reduced motion: show everything immediately
        document.querySelectorAll('[data-reveal], [data-reveal-stagger]').forEach((el) => {
            el.style.opacity = '1';
            el.style.transform = 'none';
        });
        document.querySelectorAll('[data-count]').forEach((el) => {
            const t = parseInt(el.dataset.count);
            if (!isNaN(t)) el.textContent = formatCount(el, t);
        });
    }

    // =========================================================
    // 4. Landing-specific UI functions
    // (These run regardless of motion preference)
    // =========================================================

    // Mobile nav toggle
    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const mobileMenu = document.getElementById('mobileMenu');
    if (mobileMenuBtn && mobileMenu) {
        mobileMenuBtn.addEventListener('click', () => {
            mobileMenu.classList.toggle('hidden');
            mobileMenuBtn.setAttribute('aria-expanded', String(!mobileMenu.classList.contains('hidden')));
        });
    }

    // Countdown timer
    function updateCountdown() {
        const targetEl = document.querySelector('[data-countdown-target]');
        if (!targetEl) return;
        const target = targetEl.getAttribute('data-countdown-target');
        if (!target) return;
        const targetDate = new Date(target).getTime();
        const distance = Math.max(0, targetDate - Date.now());
        const days = Math.floor(distance / 86400000);
        const hours = Math.floor((distance % 86400000) / 3600000);
        const minutes = Math.floor((distance % 3600000) / 60000);
        const seconds = Math.floor((distance % 60000) / 1000);
        const set = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = String(v).padStart(2, '0'); };
        set('cd-days', days); set('cd-hours', hours); set('cd-minutes', minutes); set('cd-seconds', seconds);
    }
    updateCountdown();
    setInterval(updateCountdown, 1000);

    // Tab switcher
    const tabBtnU = document.getElementById('tabBtnUnggulan');
    const tabBtnR = document.getElementById('tabBtnReguler');
    const pU = document.getElementById('alurPanelUnggulan');
    const pR = document.getElementById('alurPanelReguler');
    if (tabBtnU && tabBtnR && pU && pR) {
        tabBtnU.addEventListener('click', () => {
            tabBtnU.classList.add('bg-emerald-600', 'text-white');
            tabBtnU.classList.remove('text-text-secondary');
            tabBtnR.classList.remove('bg-teal-600', 'text-white');
            tabBtnR.classList.add('text-text-secondary');
            pU.classList.remove('hidden'); pU.classList.add('grid');
            pR.classList.add('hidden'); pR.classList.remove('grid');
        });
        tabBtnR.addEventListener('click', () => {
            tabBtnR.classList.add('bg-teal-600', 'text-white');
            tabBtnR.classList.remove('text-text-secondary');
            tabBtnU.classList.remove('bg-emerald-600', 'text-white');
            tabBtnU.classList.add('text-text-secondary');
            pR.classList.remove('hidden'); pR.classList.add('grid');
            pU.classList.add('hidden'); pU.classList.remove('grid');
        });
    }

    // FAQ accordion
    document.querySelectorAll('[data-faq-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const idx = btn.dataset.faqToggle;
            const body = document.getElementById(`faq-body-${idx}`);
            const icon = document.getElementById(`faq-icon-${idx}`);
            if (!body || !icon) return;
            body.classList.contains('hidden')
                ? (body.classList.remove('hidden'), icon.classList.add('rotate-180'))
                : (body.classList.add('hidden'), icon.classList.remove('rotate-180'));
        });
    });

    // Modals
    const portalModal = document.getElementById('portalModal');
    const docModal = document.getElementById('docModal');

    window.openPortalModal = (label) => {
        const badge = document.getElementById('modalSelectedProgramBadge');
        if (badge && label) badge.textContent = label;
        if (portalModal) { portalModal.classList.remove('hidden'); portalModal.classList.add('flex'); }
    };
    window.closePortalModal = () => { if (portalModal) { portalModal.classList.add('hidden'); portalModal.classList.remove('flex'); } };
    window.openDocModal = () => { if (docModal) { docModal.classList.remove('hidden'); docModal.classList.add('flex'); } };
    window.closeDocModal = () => { if (docModal) { docModal.classList.add('hidden'); docModal.classList.remove('flex'); } };

    window.addEventListener('click', (e) => {
        if (e.target === portalModal) window.closePortalModal();
        if (e.target === docModal) window.closeDocModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { window.closePortalModal(); window.closeDocModal(); }
    });

    // Mobile menu link close
    if (mobileMenu) {
        mobileMenu.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                mobileMenu.classList.add('hidden');
                mobileMenuBtn?.setAttribute('aria-expanded', 'false');
            });
        });
    }
});
