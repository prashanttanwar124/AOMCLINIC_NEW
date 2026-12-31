<script setup lang="ts">
import { Search, X } from '@lucide/vue';
import { ref } from 'vue';

const model = defineModel<string>({ default: '' });

const props = withDefaults(
    defineProps<{
        id?: string;
        placeholder?: string;
        size?: 'sm' | 'md';
        ariaLabel?: string;
        clearLabel?: string;
        disabled?: boolean;
    }>(),
    {
        id: undefined,
        placeholder: 'Search...',
        size: 'md',
        ariaLabel: undefined,
        clearLabel: 'Clear search',
        disabled: false,
    },
);

const emit = defineEmits<{
    (event: 'submit'): void;
    (event: 'clear'): void;
}>();

const inputRef = ref<HTMLInputElement | null>(null);
const isFocused = ref(false);

function handleClear(): void {
    if (!model.value) {
        return;
    }

    model.value = '';
    emit('clear');
    inputRef.value?.focus();
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter') {
        emit('submit');
    } else if (event.key === 'Escape' && model.value) {
        event.preventDefault();
        handleClear();
    }
}
</script>

<template>
    <div
        class="admin-search-field"
        :class="[
            `admin-search-field--${props.size}`,
            {
                'is-focused': isFocused,
                'has-value': Boolean(model),
                'is-disabled': props.disabled,
            },
        ]"
        @click="inputRef?.focus()"
    >
        <span class="admin-search-field__icon" aria-hidden="true">
            <Search :size="props.size === 'sm' ? 14 : 15" :stroke-width="1.65" />
        </span>

        <input
            :id="props.id"
            ref="inputRef"
            v-model="model"
            type="text"
            class="admin-search-field__input"
            :placeholder="props.placeholder"
            :aria-label="props.ariaLabel || props.placeholder"
            :disabled="props.disabled"
            autocomplete="off"
            autocorrect="off"
            autocapitalize="off"
            spellcheck="false"
            @focus="isFocused = true"
            @blur="isFocused = false"
            @keydown="handleKeydown"
        />

        <Transition name="admin-search-clear">
            <button
                v-if="model && !props.disabled"
                type="button"
                class="admin-search-field__clear"
                :aria-label="props.clearLabel"
                :title="props.clearLabel"
                @click.stop="handleClear"
            >
                <X :size="props.size === 'sm' ? 12 : 13" :stroke-width="1.8" />
            </button>
        </Transition>
    </div>
</template>

<style scoped>
.admin-search-field {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    width: 100%;
    min-width: 0;
    height: 2.45rem;
    padding: 0 0.55rem 0 0.85rem;
    border-radius: var(--mc-radius-pill, 999px);
    border: 1px solid var(--mc-input-border, rgba(15, 23, 26, 0.16));
    background: var(--mc-input-bg, rgba(255, 255, 255, 0.9));
    box-shadow:
        0 1px 2px rgba(15, 23, 26, 0.04),
        inset 0 1px 2px rgba(15, 23, 26, 0.03);
    cursor: text;
    transition:
        border-color 0.16s ease,
        background-color 0.16s ease,
        box-shadow 0.16s ease;
}

.admin-search-field--sm {
    height: 2.15rem;
    padding: 0 0.44rem 0 0.72rem;
    gap: 0.42rem;
    border-radius: var(--mc-radius-pill, 999px);
}

.admin-search-field:hover:not(.is-disabled):not(.is-focused) {
    border-color: var(--mc-input-border-hover, rgba(15, 23, 26, 0.28));
    background: var(--mc-surface);
}

.admin-search-field.is-focused {
    border-color: var(--mc-brand);
    background: var(--mc-surface);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--mc-brand) 16%, transparent);
}

.admin-search-field.is-disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.admin-search-field__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: var(--mc-ink-2);
    pointer-events: none;
    transition: color 0.16s ease;
}

.admin-search-field.is-focused .admin-search-field__icon,
.admin-search-field.has-value .admin-search-field__icon {
    color: var(--mc-brand);
}

.admin-search-field__input {
    flex: 1 1 auto;
    min-width: 0;
    width: 100%;
    height: 100%;
    padding: 0;
    margin: 0;
    border: none;
    outline: none;
    box-shadow: none;
    background: transparent;
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.855rem;
    font-weight: 500;
    line-height: 1.4;
    letter-spacing: -0.005em;
}

.admin-search-field--sm .admin-search-field__input {
    font-size: 0.8rem;
}

.admin-search-field__input::placeholder {
    color: var(--mc-ink-3);
    opacity: 0.92;
    font-weight: 400;
}

.admin-search-field__clear {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.45rem;
    height: 1.45rem;
    padding: 0;
    border: none;
    border-radius: 9999px;
    background: color-mix(in srgb, var(--surface-border) 58%, transparent);
    color: var(--text-secondary-color);
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        transform 0.14s ease;
}

.admin-search-field--sm .admin-search-field__clear {
    width: 1.3rem;
    height: 1.3rem;
}

.admin-search-field__clear:hover {
    background: color-mix(in srgb, var(--primary-color) 16%, transparent);
    color: var(--primary-color);
}

.admin-search-field__clear:active {
    transform: scale(0.9);
}

.admin-search-clear-enter-active,
.admin-search-clear-leave-active {
    transition:
        opacity 0.14s ease,
        transform 0.14s ease;
}

.admin-search-clear-enter-from,
.admin-search-clear-leave-to {
    opacity: 0;
    transform: scale(0.72);
}

:global(html.app-dark .admin-search-field) {
    border-color: var(--mc-input-border, rgba(237, 244, 242, 0.2));
    background: var(--mc-input-bg, rgba(12, 20, 24, 0.8));
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.24);
}

:global(
    html.app-dark .admin-search-field:hover:not(.is-disabled):not(.is-focused)
) {
    border-color: var(--mc-input-border-hover, rgba(237, 244, 242, 0.34));
    background: var(--mc-surface);
}

:global(html.app-dark .admin-search-field.is-focused) {
    border-color: var(--mc-brand);
    background: var(--mc-surface);
}

:global(html.app-dark .admin-search-field__clear) {
    background: var(--mc-line-strong);
}
</style>
