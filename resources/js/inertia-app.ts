import '../css/app.css';
import { createInertiaApp } from '@inertiajs/svelte';
import { mount } from 'svelte';

createInertiaApp({
  resolve: (name) => {
    const pages = import.meta.glob<{ default: unknown }>('./Pages/**/*.svelte', { eager: true });
    const mod = pages[`./Pages/${name}.svelte`];
    if (!mod) {
      throw new Error(`Inertia page not found: ${name}`);
    }

    return mod.default as never;
  },
  setup({ el, App, props }) {
    if (!el) {
      throw new Error('Inertia root element not found.');
    }
    mount(App as never, { target: el, props });
  },
  progress: { color: '#16a34a' },
});
