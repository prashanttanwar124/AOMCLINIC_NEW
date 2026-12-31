<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CircleUserRound, Palette, ShieldCheck } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

const { isCurrentOrParentUrl } = useCurrentUrl();

type SettingsNavItem = {
    title: string;
    href: ReturnType<typeof editProfile>;
    icon: LucideIcon;
};

const navItems: SettingsNavItem[] = [
    { title: 'Profile', href: editProfile(), icon: CircleUserRound },
    { title: 'Security', href: editSecurity(), icon: ShieldCheck },
    { title: 'Appearance', href: editAppearance(), icon: Palette },
];
</script>

<template>
    <div class="account-settings-shell">
        <nav
            class="account-settings-tabs"
            aria-label="Account settings sections"
        >
            <Link
                v-for="item in navItems"
                :key="item.title"
                :href="item.href"
                class="account-settings-tab"
                :class="{ 'is-active': isCurrentOrParentUrl(item.href) }"
            >
                <span class="account-settings-tab__icon" aria-hidden="true">
                    <component
                        :is="item.icon"
                        :size="16"
                        :stroke-width="1.65"
                    />
                </span>
                <span>{{ item.title }}</span>
            </Link>
        </nav>

        <div class="account-settings-card">
            <slot />
        </div>
    </div>
</template>

<style scoped>
.account-settings-shell {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
    max-width: 100%;
}

.account-settings-tabs {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.86));
    background-image: var(
        --mc-glass-sheen,
        linear-gradient(
            140deg,
            rgba(255, 255, 255, 0.44) 0%,
            rgba(255, 255, 255, 0.06) 52%,
            rgba(255, 255, 255, 0.24) 100%
        )
    );
    box-shadow: var(
        --mc-glass-shadow,
        0 10px 36px -12px rgba(15, 23, 26, 0.09),
        inset 0 1px 0 rgba(255, 255, 255, 0.96)
    );
    align-self: flex-start;
    flex-wrap: wrap;
}

.account-settings-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 36px;
    padding: 0 16px;
    border-radius: 999px;
    font-size: 0.84rem;
    font-weight: 500;
    color: var(--mc-ink-2, #4c5b61);
    text-decoration: none;
    border: 1px solid transparent;
    transition:
        background-color 0.16s ease,
        color 0.16s ease,
        box-shadow 0.16s ease;
}

.account-settings-tab:hover {
    color: var(--mc-ink, #11181c);
    background: rgba(15, 23, 26, 0.04);
}

:global(html.app-dark .account-settings-tab:hover) {
    background: rgba(237, 244, 242, 0.08);
}

.account-settings-tab.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    font-weight: 600;
    box-shadow: 0 6px 14px -8px rgba(15, 23, 26, 0.35);
}

.account-settings-tab__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    flex-shrink: 0;
}

.account-settings-card {
    width: 100%;
    min-width: 0;
    max-width: 100%;
    overflow-x: clip;
    padding: 24px;
    border-radius: var(--mc-radius-card, 20px);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.86));
    background-image: var(
        --mc-glass-sheen,
        linear-gradient(
            140deg,
            rgba(255, 255, 255, 0.44) 0%,
            rgba(255, 255, 255, 0.06) 52%,
            rgba(255, 255, 255, 0.24) 100%
        )
    );
    box-shadow: var(
        --mc-glass-shadow,
        0 10px 36px -12px rgba(15, 23, 26, 0.09),
        0 2px 10px -4px rgba(15, 23, 26, 0.05),
        inset 0 1px 0 rgba(255, 255, 255, 0.96),
        inset 0 0 0 1px rgba(255, 255, 255, 0.38)
    );
}

@media (max-width: 640px) {
    .account-settings-tabs {
        width: 100%;
        justify-content: space-between;
    }

    .account-settings-tab {
        flex: 1 1 auto;
        justify-content: center;
        padding: 0 10px;
    }

    .account-settings-card {
        padding: 18px;
        border-radius: 18px;
    }
}
</style>
