# UI System

## Verified source tokens
| Token | Value | Use |
| --- | --- | --- |
| Primary teal | `#0F7FA3` (`primary-600`) | Brand/action/focus. |
| Secondary green | `#0B6E3F` (`secondary-600`) | Supporting brand/action. |
| Academic gold | `#F2C94C` (`accent-500`) | Highlight; dark text for contrast. |
| Canvas | `#0A0E1A` | Dark landing canvas. |
| Surface / elevated | `#131829` / `#1A1F35` | Panels / raised surfaces. |
| Text primary / secondary / muted | `#F0F4F8` / `#8892A8` / `#4A5378` | Check contrast per actual background. |
| Border | white at 8% / 15% | Subtle / strong separation. |
| Sans / mono | Plus Jakarta Sans / Space Mono | `--font-sans` / `--font-mono`. |

Source: `resources/css/app.css:14-74`. Tailwind v4 `@theme` defines scales; reuse semantic tokens, not arbitrary color literals. Dark landing palette is not automatically a portal-wide theme mandate.

## Layout & responsive
- Mobile-first utilities; verify at narrow phone, tablet, desktop; avoid fixed widths causing clipping.
- Keep content hierarchy, readable line lengths, accessible focus/labels, and touch controls.
- Tables: allow horizontal scrolling inside the table wrapper; check wrapper overflow, not only document width.
- Respect separate landing, applicant, admin and superadmin layouts. Do not transplant page-only effects into other surfaces without review.
- Current responsive findings are partial; see `docs/PROJECT_STATUS.md` for audit scope and known accessibility gaps.

## Motion
- Landing uses Lenis smooth scroll and GSAP ScrollTrigger reveals/parallax/counters (`resources/js/landing.js`).
- Respect `prefers-reduced-motion: reduce`: skip smooth-scroll/timeline effects; CSS disables animation in `resources/css/app.css:658-670`.
- Use motion to communicate state, not block interaction. Keep functional content visible if JS/animation fails.
- No unverified claim that every route supports reduced motion or animation behavior.

## Accessibility gate
- Preserve semantic HTML, keyboard access, visible focus, labels, contrast and reduced-motion support.
- Report page and tool scope; landing viewport checks are not a full accessibility audit.
- Axe/Pa11y automation and complete keyboard/screen-reader audit remain pending per status docs.

## Project UI references
- For PPDBM UI/UX work only: read `.agents/skills/design-taste-frontend/SKILL.md` and `.agents/skills/design-taste-frontend/references/ppdbm-design-language.md`.
- Keep landing, applicant, admin, and superadmin layouts isolated. Reuse existing layout/navigation components; applicant pages use `<x-layouts.applicant>` and `<x-navigation.applicant-navbar>` where applicable.
- GSAP/Lenis are landing-only; never add them to applicant or staff portals. Preserve FAQ and landing content unless the Owner explicitly requests a change.
