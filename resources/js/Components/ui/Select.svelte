<script lang="ts">
  import { getFieldContext } from './field-context';

  export interface SelectOption {
    value: string;
    label: string;
  }

  let {
    id,
    value = $bindable(''),
    name,
    options = [],
    placeholder,
    invalid,
    describedBy,
    required,
    disabled = false,
    class: className = '',
    ...rest
  }: {
    id?: string;
    value?: string;
    name?: string;
    options?: SelectOption[];
    placeholder?: string;
    invalid?: boolean;
    describedBy?: string | undefined;
    required?: boolean;
    disabled?: boolean;
    class?: string;
  } & Record<string, unknown> = $props();

  const ctx = getFieldContext();
  const fieldId = $derived(id ?? ctx?.id ?? undefined);
  const isInvalid = $derived(invalid ?? ctx?.invalid ?? false);
  const isRequired = $derived(required ?? ctx?.required ?? false);
  const isDisabled = $derived(disabled || (ctx?.disabled ?? false));
  const desc = $derived(describedBy !== undefined ? describedBy : (ctx?.describedBy ?? undefined));
</script>

<select
  id={fieldId}
  {name}
  bind:value
  class={['ppdb-select', className]}
  aria-invalid={isInvalid ? 'true' : 'false'}
  aria-describedby={desc}
  aria-required={isRequired ? 'true' : undefined}
  required={isRequired}
  disabled={isDisabled}
  {...rest}
>
  {#if placeholder !== undefined}
    <option value="" disabled={isRequired}>{placeholder}</option>
  {/if}
  {#each options as option (option.value)}
    <option value={option.value}>{option.label}</option>
  {/each}
</select>

<style>
  .ppdb-select {
    min-height: 2.75rem;
    transition-property: border-color, box-shadow, background-color;
  }

  .ppdb-select[aria-invalid='true'] {
    border-color: #FCA5A5;
  }

  .ppdb-select:focus-visible {
    outline: 2px solid var(--color-primary-600);
    outline-offset: 2px;
  }

  .ppdb-select:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }

  @media (prefers-reduced-motion: reduce) {
    .ppdb-select {
      transition: none;
    }
  }
</style>
