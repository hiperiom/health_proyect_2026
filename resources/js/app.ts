import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createSSRApp, h } from 'vue';
import type { DefineComponent } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import { bootstrapAppBrandingFromInertia } from '@/composables/useAppBranding';
import {
    bootstrapAppNameFromInertia,
    getCurrentAppName,
    setInitialAppName,
} from '@/composables/useAppName';
import { bootstrapClinicalThemeFromInertia } from '@/composables/useClinicalTheme';
import { bootstrapI18nFromInertia } from '@/composables/useI18n';
import {
    bootstrapRoleUrlDefaults,
    resolveActiveRouteRoleSlug,
    syncWayfinderRoleDefault,
} from '@/composables/useRoleRouting';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthSplitLayout from '@/layouts/auth/AuthSplitLayout.vue';
import RoleSelectLayout from '@/layouts/auth/RoleSelectLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

createInertiaApp({
    title: (title) => {
        const appName = getCurrentAppName();

        return title ? `${title} - ${appName}` : appName;
    },
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name === 'telemedicine/Index':
            case name === 'telemedicine/GuestJoin':
            case name === 'errors/ErrorPage':
            case name === 'auth/Login':
            case name === 'auth/Register':
            case name === 'auth/ForgotPassword':
            case name === 'auth/RegisterWelcome':
            case name === 'auth/CompletePatientProfile':
                return null;
            case name === 'Dashboard':
            case name === 'superusuario/Dashboard':
            case name === 'administrador/Dashboard':
            case name === 'doctor/Dashboard':
            case name === 'enfermeria/Dashboard':
            case name === 'asistencial/Dashboard':
            case name === 'paciente/Dashboard':
            case name === 'dashboards/RoleDashboard':
                return DashboardLayout;
            case name === 'auth/RoleSelect':
            case name === 'auth/FacilitySelect':
            case name === 'auth/BranchSelect':
                return RoleSelectLayout;
            case name === 'auth/ResetPassword':
                return AuthSplitLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
    resolve: (name) =>
        resolvePageComponent<DefineComponent>(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),
    setup: ({ el, App, props, plugin }) => {
        setInitialAppName(props.initialPage.props.name);
        syncWayfinderRoleDefault(
            resolveActiveRouteRoleSlug(
                props.initialPage.props.auth as Record<string, unknown> | null,
                props.initialPage.url,
            ),
        );

        const app = createSSRApp({
            render: () => h(App, props),
        });

        app.use(plugin);

        if (import.meta.env.SSR || typeof window === 'undefined' || !el) {
            return;
        }

        app.mount(el);

        // Wire the i18n and runtime app name composables to Inertia page props.
        // Must run after `app.mount(el)` so `usePage()` resolves against
        // the mounted Vue app.
        bootstrapAppNameFromInertia();
        bootstrapAppBrandingFromInertia();
        bootstrapI18nFromInertia();
        bootstrapClinicalThemeFromInertia();
        bootstrapRoleUrlDefaults();
    },
}).then(() => {
    if (import.meta.env.SSR || typeof window === 'undefined') {
        return;
    }

    initializeTheme();
    initializeFlashToast();

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            void navigator.serviceWorker
                .register('/sw.js', { scope: '/' })
                .catch(() => {});
        });
    }
});
