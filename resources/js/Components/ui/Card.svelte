<script lang="ts">
  import type { Snippet } from 'svelte';

  let {
    title,
    class: className = '',
    children,
    ...rest
  }: {
    title?: string;
    class?: string;
    children?: Snippet;
  } & Record<string, unknown> = $props();
</script>

<section class={['ppdb-card rounded-2xl p-6', className]} data-check-item {...rest}>
  {#if title}
    <h2 class="mb-3 text-base font-bold">{title}</h2>
  {/if}
  {#if children}
    {@render children()}
  {/if}
</section>

<style>
  .ppdb-card {
    background: var(--color-surface);
    border: 1px solid var(--color-border-dark);
    color: var(--color-text-primary);
  }
</style>
