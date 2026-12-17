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
                        :stroke-width="2"
                        :absolute-stroke-width="true"
                    />
                </span>
                <span>{{ item.title }}</span>
            </Link>
        </nav>

        <div class="account-settings-body">
            <slot />
        </div>
    </div>
</template>

<style scoped>
.account-settings-shell {
    display: flex;
    flex-direction: column;
    gap: 1.2rem;
}

.account-settings-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.3rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    align-self: flex-start;
    flex-wrap: wrap;
}

.account-settings-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    height: 2.25rem;
    padding: 0 0.95rem;
    border-radius: 9px;
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-secondary-color);
    text-decoration: none;
    border: 1px solid transparent;
    transition:
        background-color 0.16s ease,
        color 0.16s ease,
        border-color 0.16s ease;
}

.account-settings-tab:hover {
    color: var(--text-color);
    background: var(--surface-ground);
}

.account-settings-tab.is-active {
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 28%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.account-settings-tab__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    flex-shrink: 0;
}

.account-settings-body {
    width: 100%;
}

@media (max-width: 640px) {
    .account-settings-tabs {
        width: 100%;
    }

    .account-settings-tab {
        flex: 1 1 auto;
        justify-content: center;
    }
}
</style>
