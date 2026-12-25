/// <reference types="svelte" />
/// <reference types="vite/client" />

import type { PageProps } from './Pages/Applicant/Address';

declare global {
  interface Window {
    Axios?: unknown;
  }
}

declare module '@inertiajs/svelte' {
  // Types ship with the package; no augmentation needed. Kept for clarity.
}

export interface SharedProps {
  auth: { user: { id: number; name: string } | null };
}

export type Page = import('@inertiajs/core').Page<SharedProps & PageProps>;
