import { getContext, setContext } from 'svelte';

/**
 * Shared contract between Field and the controls it wraps (Input/Select).
 * Field installs the context with live getters; controls read it and merge
 * with their own explicit props when present.
 */
export interface FieldContext {
    readonly id: string;
    readonly describedBy: string | undefined;
    readonly invalid: boolean;
    readonly required: boolean;
    readonly disabled: boolean;
}

const KEY = Symbol('ppdb-field');

export function setFieldContext(context: FieldContext): void {
    setContext(KEY, context);
}

export function getFieldContext(): FieldContext | undefined {
    return getContext<FieldContext | undefined>(KEY);
}
