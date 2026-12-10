<script setup lang="ts">
withDefaults(
    defineProps<{
        variant?: 'default' | 'inline' | 'sidebar';
    }>(),
    {
        variant: 'default',
    },
);
</script>

<template>
    <div
        class="cc-credit"
        :class="`cc-credit--${variant}`"
        aria-label="Designed and built with care by ClinicConnect"
    >
        <span class="cc-credit__icon" aria-hidden="true">
            <svg
                viewBox="0 0 24 24"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <path
                    d="M19.5 12.572 12 20l-7.5-7.428A5 5 0 1 1 12 6.006a5 5 0 1 1 7.5 6.572"
                    stroke="currentColor"
                    stroke-width="1.9"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M7.5 12h2.2l1.3-2.5 2 5 1.3-2.5h2.2"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </svg>
        </span>
        <span class="cc-credit__text">
            Designed &amp; built with care by
            <a
                href="https://prashanttanwar.com"
                target="_blank"
                rel="noopener noreferrer"
                class="cc-credit__brand"
            >
                Clinic<span>Connect</span>
            </a>
        </span>
    </div>
</template>

<style scoped>
.cc-credit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.42rem;
    font-size: 0.78rem;
    line-height: 1.4;
    color: #5b7069;
    user-select: none;
}

.cc-credit--default {
    width: 100%;
    padding: 0.25rem 0;
}

.cc-credit--inline {
    width: auto;
}

.cc-credit--sidebar {
    width: 100%;
    justify-content: flex-start;
    padding: 0.72rem 0.85rem;
    border-top: 1px solid var(--surface-border);
    font-size: 0.73rem;
    color: var(--text-secondary-color);
    flex-shrink: 0;
}

.cc-credit__icon {
    width: 1.4rem;
    height: 1.4rem;
    border-radius: 7px;
    background: linear-gradient(
        135deg,
        rgba(15, 118, 110, 0.14) 0%,
        rgba(20, 184, 166, 0.16) 100%
    );
    color: #0f766e;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.cc-credit__icon svg {
    width: 0.92rem;
    height: 0.92rem;
    display: block;
}

.cc-credit__text {
    font-weight: 500;
    letter-spacing: 0.005em;
}

.cc-credit__brand {
    font-weight: 800;
    letter-spacing: -0.015em;
    color: #13221e;
    text-decoration: none;
    transition: opacity 0.15s ease;
}

.cc-credit__brand:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
    opacity: 0.9;
}

.cc-credit--sidebar .cc-credit__brand {
    color: var(--text-color);
}

.cc-credit__brand span {
    color: #0f766e;
}

:global(.app-dark) .cc-credit {
    color: #94a3b8;
}

:global(.app-dark) .cc-credit__icon {
    background: rgba(20, 184, 166, 0.16);
    color: #2dd4bf;
}

:global(.app-dark) .cc-credit__brand {
    color: #f1f5f9;
}

:global(.app-dark) .cc-credit__brand span {
    color: #2dd4bf;
}
</style>
