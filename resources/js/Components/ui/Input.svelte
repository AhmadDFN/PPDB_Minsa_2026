<script lang="ts">
  import type { HTMLInputAttributes } from 'svelte/elements';
  import { getFieldContext } from './field-context';

  let {
    id,
    value = $bindable(''),
    type = 'text',
    name,
    placeholder,
    autocomplete,
    inputmode,
    invalid,
    describedBy,
    required,
    disabled = false,
    readonly = false,
    class: className = '',
    ...rest
  }: {
    id?: string;
    value?: string;
    type?: string;
    name?: string;
    placeholder?: string;
    autocomplete?: HTMLInputAttributes['autocomplete'];
    inputmode?: HTMLInputAttributes['inputmode'];
    invalid?: boolean;
    describedBy?: string | undefined;
    required?: boolean;
    disabled?: boolean;
    readonly?: boolean;
    class?: string;
  } & Record<string, unknown> = $props();

  const ctx = getFieldContext();
  const fieldId = $derived(id ?? ctx?.id ?? undefined);
  const isInvalid = $derived(invalid ?? ctx?.invalid ?? false);
  const isRequired = $derived(required ?? ctx?.required ?? false);
  const isDisabled = $derived(disabled || (ctx?.disabled ?? false));
  const desc = $derived(describedBy !== undefined ? describedBy : (ctx?.describedBy ?? undefined));
</script>

<input
  id={fieldId}
  {name}
  {type}
  {placeholder}
  {autocomplete}
  {inputmode}
  bind:value
  class={['ppdb-input', className]}
  aria-invalid={isInvalid ? 'true' : 'false'}
  aria-describedby={desc}
  aria-required={isRequired ? 'true' : undefined}
  required={isRequired}
  disabled={isDisabled}
  {readonly}
  {...rest}
/>

<style>
  .ppdb-input {
    min-height: 2.75rem;
    transition-property: border-color, box-shadow, background-color;
  }

  .ppdb-input[aria-invalid='true'] {
    border-color: #FCA5A5;
  }

  .ppdb-input:focus-visible {
    outline: 2px solid var(--color-primary-600);
    outline-offset: 2px;
  }

  .ppdb-input:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }

  .ppdb-input[readonly] {
    cursor: default;
  }

  @media (prefers-reduced-motion: reduce) {
    .ppdb-input {
      transition: none;
    }
  }
</style>
