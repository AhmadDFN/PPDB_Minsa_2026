<script lang="ts">
  import type { Snippet } from 'svelte';

  let {
    variant = 'primary',
    type = 'button',
    disabled = false,
    loading = false,
    class: className = '',
    onclick,
    children,
    ...rest
  }: {
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
    type?: 'button' | 'submit' | 'reset';
    disabled?: boolean;
    loading?: boolean;
    class?: string;
    onclick?: (event: MouseEvent) => void;
    children: Snippet;
  } & Record<string, unknown> = $props();

  const variantClass = {
    primary: 'ppdb-btn--primary',
    secondary: 'ppdb-btn--secondary',
    ghost: 'ppdb-btn--ghost',
    danger: 'ppdb-btn--danger',
  };
</script>

<button
  {type}
  class={['ppdb-btn', variantClass[variant], className]}
  onclick={onclick}
  disabled={disabled || loading}
  aria-busy={loading ? 'true' : undefined}
  {...rest}
>
  {@render children()}
</button>

<style>
  .ppdb-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    min-height: 2.75rem;
    padding: 0.625rem 1.25rem;
    border-radius: 0.75rem;
    font-weight: 700;
    font-size: 0.9375rem;
    transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
  }

  .ppdb-btn:focus-visible {
    outline: 2px solid var(--color-primary-600);
    outline-offset: 2px;
  }

  .ppdb-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
  }

  .ppdb-btn--primary {
    background: var(--color-primary-600);
    color: #ffffff;
  }

  .ppdb-btn--primary:hover:not(:disabled) {
    background: var(--color-primary-700);
  }

  .ppdb-btn--secondary {
    background: transparent;
    color: var(--color-text-primary);
    border: 1px solid var(--color-border-strong);
  }

  .ppdb-btn--secondary:hover:not(:disabled) {
    background: var(--color-elevated);
  }

  .ppdb-btn--ghost {
    background: transparent;
    color: var(--color-text-secondary);
  }

  .ppdb-btn--ghost:hover:not(:disabled) {
    color: var(--color-text-primary);
  }

  .ppdb-btn--danger {
    background: #B42318;
    color: #ffffff;
  }

  @media (prefers-reduced-motion: reduce) {
    .ppdb-btn {
      transition: none;
    }
  }
</style>
