<script lang="ts">
  import type { Snippet } from 'svelte';
  import { setFieldContext } from './field-context';

  let {
    id,
    label,
    help,
    error,
    required = false,
    disabled = false,
    class: className = '',
    children,
    ...rest
  }: {
    id?: string;
    label: string;
    help?: string;
    error?: string | null;
    required?: boolean;
    disabled?: boolean;
    class?: string;
    children: Snippet;
  } & Record<string, unknown> = $props();

  const uid = $props.id();
  const fieldId = $derived(id ?? `ppdb-field-${uid}`);
  const helpId = $derived(`${fieldId}-help`);
  const errorId = $derived(`${fieldId}-error`);
  const describedBy = $derived(
    [help ? helpId : null, error ? errorId : null].filter((value): value is string => value !== null).join(' ') || undefined,
  );

  setFieldContext({
    get id() {
      return fieldId;
    },
    get describedBy() {
      return describedBy;
    },
    get invalid() {
      return Boolean(error);
    },
    get required() {
      return required;
    },
    get disabled() {
      return disabled;
    },
  });
</script>

<div class={['ppdb-field space-y-2', className]} {...rest}>
  <label for={fieldId} class="ppdb-field__label block text-sm font-semibold" style="color: var(--color-text-secondary);">
    {label}{#if required}<span aria-hidden="true"> *</span>{/if}
  </label>
  {@render children()}
  {#if help}
    <p id={helpId} class="ppdb-field__help text-sm" style="color: var(--color-text-secondary);">{help}</p>
  {/if}
  {#if error}
    <p id={errorId} class="ppdb-field__error text-sm font-semibold" role="alert" style="color: #FCA5A5;">{error}</p>
  {/if}
</div>

<style>
  .ppdb-field :global(input),
  .ppdb-field :global(select) {
    min-height: 2.75rem;
  }
</style>
