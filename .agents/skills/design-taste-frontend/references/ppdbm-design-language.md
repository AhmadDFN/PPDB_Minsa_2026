# PPDBM MIN 1 Kota Madiun — Visual Language

Project-specific reference for this repository. It documents the public landing page observed in `resources/views/welcome.blade.php`, `resources/css/app.css`, and `resources/js/landing.js`, plus rendered/source observations of applicant and admin layouts. It is not a universal preference or a mandate to copy every landing-page effect into internal screens.

## Evidence labels

- **Rendered observation:** inspected in the local browser at 762×428; landing page and FAQ area were viewed. Not a full viewport sweep.
- **Source finding:** read from the named Blade, CSS, JS or shared layout files. Presence in source does not establish runtime quality or accessibility.
- **Cross-page source finding:** applicant pages use the dark PPDBM canvas and shared tokens; admin pages currently use a light gray/white layout. The project is therefore brand-related but not visually identical across every application layout.
- **Recommendation:** guidance for future consistency, not a claim about current behavior or an owner-wide taste rule.

## Source map

- Landing: `resources/views/welcome.blade.php`
- Shared palette, typography, components and motion: `resources/css/app.css`
- Landing motion: `resources/js/landing.js`
- Applicant/app shells: `resources/views/components/layouts/applicant.blade.php`, `resources/views/components/layouts/app.blade.php`
- Admin shell: `resources/views/components/layouts/admin.blade.php`.

Treat the exact token values below as source findings, the qualitative look as an interpretation of the rendered page, and future-facing advice as recommendations.

## Character and feel

- **Institutional, contemporary, and human.** The site presents a public madrasah and a practical admissions service. School identity and useful facts lead; digital polish supports them rather than replacing them.
- **Cinematic contrast, not a generic white SaaS dashboard.** The public landing page uses a deep near-black green canvas, luminous green/teal accents, warm academic gold, soft ambient glows, and high-contrast white typography.
- **Confident but approachable.** Large bold headlines and clear section labels establish hierarchy. Rounded surfaces, familiar language, and direct actions keep the experience parent-friendly.
- **Content-first.** Explain programs, process, schedule, location, and contact plainly. Avoid visual decoration that competes with a task or makes factual content harder to scan.

## Design tokens, palette, and typography

Observed page values and theme tokens:

- Landing canvas: `#060E0C`; supporting global canvas token: `#0A0E1A`.
- Raised surface: `#131829`; elevated surface token: `#1A1F35`.
- Main text: `#F0F4F8`; supporting text: `#8892A8`; muted text: `#4A5378` (use cautiously for small text; verify contrast).
- Green is the primary visual signal: emerald/Islamic green for positive status, progress, active navigation, and primary actions.
- Teal is the brand-primary family (`--color-primary-600: #0F7FA3`); use as a supporting brand accent rather than introducing unrelated hues.
- Warm academic gold (`--color-accent-500: #F2C94C`, rendered with amber utility shades) highlights important actions, timing, or key facts.
- Typography tokens specify Plus Jakarta Sans for interface/body and Space Mono for compact numeric/status details; actual font loading is provided by shared `@fonts` layout components rather than this standalone landing Blade. Source defines bold weights for headings and mono figures. Browser font rendering/loaded network state was not audited.
- The landing page's body explicitly uses Plus Jakarta Sans and white/near-black-green text. Main headline is extra-bold with tight tracking; supporting text is muted and smaller; status/date/count labels use compact uppercase or monospaced styles.

Treat these values as source-grounded references, not permission to add raw one-off colors everywhere. Prefer existing Tailwind utilities and tokens. Do not change or invent a new palette for a page that is meant to feel part of PPDBM.

## Layout, hierarchy, and spacing

- **Source finding:** the landing section content uses `max-w-7xl`, responsive side padding (`px-4 sm:px-6 lg:px-8`), responsive grids, and wider vertical spacing at larger breakpoints.
- **Rendered observation:** the inspected FAQ area uses stacked, full-width dark panels with readable question labels and clear expand arrows. Only the viewed viewport/area was checked.
- **Source finding:** the hero has centered message/CTA content at narrower widths and a text-plus-process-console split at large widths; the console stacks under the message at mobile breakpoints. The header changes navigation modes at `lg` and becomes a mobile menu.
- **Source finding:** mobile menu, FAQ details, tab buttons, and primary CTAs use touch-friendly minimum heights around 44px; several buttons become full width on mobile.
- **Visual hierarchy:** school identity and admissions action lead the hero; section headings and program/process cards organize supporting information; small monospace labels and muted captions are secondary. This hierarchy is observed in source and partly in the rendered landing view, not tested with users.
- **Recommendation:** preserve content order and task hierarchy on narrow screens; wrap or stack long content before shrinking text or introducing horizontal scrolling.

## Background, surfaces, card styling, radius, and shadow

- **Source finding:** landing canvas is `#060E0C`, with fixed ambient emerald, amber, and teal blurred orbs; a 1px scroll progress bar blends emerald, teal, and amber.
- **Source finding:** the sticky header uses a translucent dark glass surface (`rgba(19, 24, 41, 0.6)`) with 16px backdrop blur and a faint divider.
- **Source finding:** cards combine `bg-white/5`-like translucent fills, thin white or accent borders at low opacity, and `rounded-2xl` or `rounded-3xl`. Larger hero console surfaces use `#131829`, blur, fine border, and deep shadow. Decorative glows and gradients are used as accents, not all cards.
- **Cross-page source finding:** shared app CSS includes `.interactive-card` hover lift of 4px and a soft shadow; landing cards commonly use that class. This source style is available globally, but applying it to every portal card is not required.
- **Recommendation:** prefer the existing surface/radius vocabulary. Keep high-emphasis shadows for focal panels and small, quiet borders for ordinary cards; do not make dashboard cards glow or float without a useful interaction.

## Buttons and interaction feedback

- **Source finding:** shared button families include primary (teal gradient), secondary (green gradient), accent (gold gradient), outline, ghost, and danger. Disabled controls reduce opacity and use a not-allowed cursor; interactive buttons lift on hover and press with a slight scale.
- **Source finding:** landing CTA links also use explicit emerald or amber fills, rounded-xl corners, bold compact type, hover color changes, soft colored shadow, and a pressed scale on the gold registration action.
- **Recommendation:** make the main action visually singular; secondary actions should have lower emphasis. Keep labels verb-led, focus visible, and interactive states understandable without hover.

## Responsive behavior

- **Source finding:** the landing uses Tailwind responsive breakpoints for header/navigation, content columns, type sizes, spacing, and card layouts. At small widths its navigation is a menu, hero and process cards stack, and several actions/cards adapt to available width.
- **Rendered observation:** page loaded in a 762×428 browser viewport and FAQ was inspected around a scroll position of 8200px. This is not a complete mobile/desktop audit and does not establish behavior at 320/390/1024/1440.
- **Recommendation:** test at 320, 390, 768, 1024, and 1440 before calling responsive behavior verified; inspect nested overflow, sticky/header overlap, touch target size, and focus navigation.

## Background and decorative elements

- **Source finding:** decorative elements include soft ambient green/gold orbs, gradient-highlighted type, a low-speed keyword marquee, and a conic animated border on the hero console. They are landing motifs, not mandatory on other pages.
- **Recommendation:** use genuine school/program assets or actual product UI where useful; do not fabricate facilities, reviews, achievements, numbers, or capabilities to fill visual space. Keep decoration behind content and avoid motion on reading text or controls.

## Motion and transitions

Motion is present but should remain subordinate to clarity and comfort. The current implementation uses GSAP/ScrollTrigger and Lenis on the public landing page only; project rules prohibit using these on applicant/staff portals.

**Source findings** from `resources/js/landing.js` and `resources/css/app.css`:

- Hero elements use a short upward/opacity entrance (0.8s, stagger 0.15s); the hero visual follows over about 1s. The JS checks `prefers-reduced-motion` before initializing Lenis and most GSAP motion.
- Scroll reveals use opacity/translateY transitions around 0.7s; several JS reveals stagger by about 0.1s. The CSS also defines reveal utilities, so verify actual selected markup before assuming every element uses them.
- Lenis config uses 1.2s smooth wheel duration and anchor scroll uses 1.5s. This changes scrolling feel; it is landing-only and should not override keyboard/browser navigation on task-oriented pages.
- Background orbs and selected backgrounds use restrained scroll-linked parallax; counters count up; the hero console demo progress/active step animates; navbar compacts on scroll.
- Decorative motion includes the 42s marquee, slow float/pulse, a CTA sheen, and conic frame rotation. These effects are present in CSS; this guide does not claim frame-rate/performance audit.
- Shared CSS defines a shimmer loading placeholder, 1.5s linear; no landing-page skeleton/loading placeholder was found in the inspected markup. Do not call this a verified landing loading state.
- Shared `.interactive-card` hover transition uses 0.3s with a 4px lift and shadow; button CSS provides hover lift and press feedback.
- Reduced-motion CSS collapses animations/transitions and restores reveal content; the landing JS avoids Lenis/GSAP when reduced motion is requested. Runtime accessibility behavior was not independently tested.

**Recommendations:** prefer short, purposeful feedback; avoid scroll hijacking and repeated attention grabs. Keep parallax on decoration only. Forms, OTP/password screens, and dashboards should prioritize stable layout and direct feedback. Honor reduced motion in any new effect, but do not assume a CSS declaration proves every third-party or browser behavior is accessible.

## Accessibility and loading states

- **Source finding:** shared app CSS defines a visible 2px focus outline using the primary teal token. The public layouts for the applicant and general app include a keyboard skip link to `#main-content`; the admin layout has a labeled mobile menu control and focus ring styling. Landing markup has `aria-label` on navigation, `aria-expanded` on the mobile menu button, `aria-hidden` on decorative elements/icons, and accessible native `<details>/<summary>` FAQ controls.
- **Source finding:** CSS has a shared `.shimmer` loading placeholder and disabled-button state. This is an available component style, not proof that the landing or each portal presents complete loading states.
- **Not audited:** no full keyboard/screen-reader run, WCAG contrast calculation, error announcement check, or reduced-motion runtime test was performed. In particular, `#4A5378` on dark backgrounds merits contrast measurement before small text is reused.
- **Recommendation:** keep labels persistent, expose dynamic status to assistive technology, preserve focus visibility, and ensure loading/disabled states explain what is happening. Test actual keyboard and screen-reader flows before claiming compliance.

## Consistency across landing and application

- **Cross-page source finding:** public landing and applicant/general app shells share the dark `#0A0E1A` token family, Plus Jakarta Sans/Space Mono, and teal/green/gold semantic colors. The landing uses `#060E0C` as a more cinematic green-black canvas, ambient glow, and more prominent motion.
- **Cross-page source finding:** admin shell remains light (`bg-gray-100`, white header, gray text) with teal accent/focus ring. It is not currently a dark landing-page clone. Therefore consistency today is partial: typography/brand/accent can align while the admin surface theme is intentionally distinct in code.
- **Recommendation:** for new or revised pages, reuse the semantic brand family and typography, but select a surface scheme suited to the role and current layout. Do not silently restyle the existing admin panel or claim all application pages already share one theme. A visual convergence task requires explicit scope and a separate rendered review.

## Reuse across pages and dashboards

A page can share PPDBM identity without looking like the landing page copied into a dashboard:

- **Reuse broadly:** Plus Jakarta Sans, the green/teal/gold brand family, high-contrast text, spacing discipline, clear labels, familiar rounded controls, restrained border/surface treatment, accessible focus states, and Indonesian plain-language copy.
- **Use selectively:** translucent/glass surfaces, soft glows, gradients, counters, and accent borders. Dashboard surfaces may be flatter and denser where that improves scanning.
- **Landing-only by default:** Lenis, GSAP/ScrollTrigger, parallax, full-screen hero composition, marquee, conic animated frame, floating badges, and long entrance sequences. Internal portals should remain quick, calm, task-focused, and respect the project's no-GSAP/Lenis rule.
- **Keep task hierarchy:** dashboard status, next action, deadlines, and errors must outrank decoration. Avoid making registration progress look like an actual server status if it is illustrative.
- **Accessibility is part of the visual language:** keyboard-visible focus, semantic headings, labeled controls, contrast, reduced motion, and screen-reader announcements for dynamic status. Check the text-muted token carefully on the dark canvas.

This profile was derived from local browser inspection of the landing page at a 762×428 viewport and source inspection of `welcome.blade.php`, `app.css`, `landing.js`, plus applicant/admin layout files. FAQ rendering was observed at one scroll position; there was no full viewport sweep. It records design presence, not proof of a complete accessibility or performance audit. Recheck the live rendered page after major design changes.
