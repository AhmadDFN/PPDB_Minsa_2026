<script lang="ts">
  import type { Snippet } from 'svelte';

  let {
    variant = 'info',
    title,
    class: className = '',
    children,
    ...rest
  }: {
    variant?: 'info' | 'success' | 'warning' | 'error';
    title?: string;
    class?: string;
    children?: Snippet;
  } & Record<string, unknown> = $props();

  const variantClass = {
    info: 'ppdb-alert--info',
    success: 'ppdb-alert--success',
    warning: 'ppdb-alert--warning',
    error: 'ppdb-alert--error',
  };
</script>

<div
  class={['ppdb-alert rounded-xl p-3 text-sm', variantClass[variant], className]}
  role={variant === 'error' || variant === 'warning' ? 'alert' : 'status'}
  aria-live={variant === 'error' || variant === 'warning' ? 'assertive' : 'polite'}
  {...rest}
>
  {#if title}
    <p class="font-bold">{title}</p>
  {/if}
  {#if children}
    {@render children()}
  {/if}
</div>

<style>
  .ppdb-alert {
    border: 1px solid;
  }

  .ppdb-alert--info {
    background: rgba(15, 127, 163, 0.15);
    border-color: var(--color-primary-600);
    color: var(--color-text-primary);
  }

  .ppdb-alert--success {
    background: rgba(11, 110, 63, 0.2);
    border-color: var(--color-secondary-600);
    color: var(--color-text-primary);
  }

  .ppdb-alert--warning {
    background: rgba(242, 201, 76, 0.15);
    border-color: var(--color-accent-600);
    color: var(--color-text-primary);
  }

  .ppdb-alert--error {
    background: rgba(180, 35, 24, 0.2);
    border-color: #B42318;
    color: var(--color-text-primary);
  }
</style>
