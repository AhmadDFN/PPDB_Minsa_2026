import '../css/app.css';
import { createInertiaApp, router } from '@inertiajs/svelte';
import { mount } from 'svelte';

// P01 is a single private page surrounded by full-document Blade navigation.
// Never hydrate old history across a document boundary: the server's current
// authenticated props are authoritative, even after switching accounts.
router.clearHistory();
window.history.replaceState(null, '', window.location.href);

// A browser may restore the entire document from its back-forward cache.
// Hide the previous document before leaving and revalidate on restoration.
window.addEventListener('pagehide', () => {
  document.documentElement.style.visibility = 'hidden';
  router.clearHistory();
});
window.addEventListener('pageshow', (event) => {
  if (event.persisted) {
    window.location.reload();
  }
});

createInertiaApp({
  resolve: (name) => {
    const pages = import.meta.glob<{ default: unknown }>('./Pages/**/*.svelte', { eager: true });
    const mod = pages[`./Pages/${name}.svelte`];
    if (!mod) {
      throw new Error(`Inertia page not found: ${name}`);
    }

    // Return the module ({ default: Component, layout? }); the Inertia Svelte
    // adapter reads `component.default` and `component.layout` from this.
    return mod as never;
  },
  setup({ el, App, props }) {
    if (!el) {
      throw new Error('Inertia root element not found.');
    }
    mount(App as never, { target: el, props });
  },
  progress: { color: '#16a34a' },
});
