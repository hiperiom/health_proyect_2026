<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import PageTransition from '@/components/PageTransition.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const navItems: NavItem[] = [
    {
        title: 'Perfil',
        href: editProfile().url,
    },
    {
        title: 'Seguridad',
        href: editSecurity().url,
    },
    {
        title: 'Apariencia',
        href: editAppearance().url,
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="settings-layout-page px-3 px-sm-4 py-4">
        <Heading
            variant="page"
            title="Configuración"
            description="Administra tu perfil y la configuración de tu cuenta"
            class="mb-4"
        />

        <div class="d-flex flex-column gap-4">
            <nav
                class="settings-horizontal-nav"
                aria-label="Configuración"
            >
                <Link
                    v-for="item in navItems"
                    :key="toUrl(item.href)"
                    :href="item.href"
                    class="settings-horizontal-link"
                    :class="{ 'is-active': isCurrentOrParentUrl(item.href) }"
                    :aria-current="isCurrentOrParentUrl(item.href) ? 'page' : undefined"
                >
                    <component
                        :is="item.icon"
                        v-if="item.icon"
                        :size="16"
                        aria-hidden="true"
                    />
                    <span>{{ item.title }}</span>
                </Link>
            </nav>

            <div class="settings-layout-content">
                <PageTransition :fill="false">
                    <section class="settings-layout-section d-flex flex-column gap-4">
                        <slot />
                    </section>
                </PageTransition>
            </div>
        </div>
    </div>
</template>

<style scoped>
.settings-horizontal-nav {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 0.375rem;
    padding-bottom: 0.625rem;
    border-bottom: 1px solid var(--bs-border-color);
    overflow-x: auto;
    overscroll-behavior-x: contain;
    scrollbar-width: none;
}

.settings-horizontal-nav::-webkit-scrollbar {
    display: none;
}

.settings-horizontal-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    gap: 0.45rem;
    min-height: 2.5rem;
    padding: 0.45rem 1rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid transparent;
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    line-height: 1.25;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.settings-horizontal-link:hover {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

.settings-horizontal-link:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.settings-horizontal-link.is-active {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.settings-layout-content {
    width: 100%;
    max-width: 42rem;
}

.settings-layout-section {
    width: 100%;
}

@media (prefers-reduced-motion: reduce) {
    .settings-horizontal-link {
        transition: none;
    }
}
</style>
