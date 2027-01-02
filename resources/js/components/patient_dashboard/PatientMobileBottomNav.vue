<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { FileText, Home, Menu, Tag, Users } from '@lucide/vue';
import { computed } from 'vue';
import { useSidebar } from '@/components/ui/sidebar/utils';
import { usePatientDashboardState } from '@/composables/usePatientDashboard';
import { index as patientDocumentsIndex } from '@/routes/patient-dashboard/documents';
import { index as patientRelativesIndex } from '@/routes/patient-dashboard/relatives';

const page = usePage();
const sidebarContext = useSidebar(null);
const {
    mobileSection,
    hasPromotions,
    selectMobileHome,
    selectMobilePromotions,
} = usePatientDashboardState();

const isPatientPromotionsEnabled = computed<boolean>(() => {
    const pageFeatures = (
        page.props as {
            features?: { patientPromotionsEnabled?: boolean };
        }
    ).features;

    return pageFeatures?.patientPromotionsEnabled !== false;
});

const isPatientDashboard = computed(
    () =>
        page.component === 'patient_dashboard/Index' ||
        page.component === 'paciente/Dashboard',
);

const currentPath = computed(
    () => ((page.url as string | undefined) ?? '').split('?')[0] ?? '',
);

const isRelativesActive = computed(
    () =>
        currentPath.value.includes('/patient-dashboard/relatives') ||
        currentPath.value.includes('/patient-dashboard/family-tree'),
);

const isDocumentsActive = computed(() =>
    currentPath.value.includes('/patient-dashboard/documents'),
);

function handleHomeClick(): void {
    selectMobileHome(isPatientDashboard.value);
}

function handlePromotionsClick(): void {
    selectMobilePromotions(isPatientDashboard.value);
}

function openMobileSidebar(): void {
    sidebarContext?.toggleSidebar();
}
</script>

<template>
    <nav
        class="patient-mobile-bottom-nav clinic-glass-shell d-md-none"
        :class="{ 'is-four-cols': !isPatientPromotionsEnabled }"
        aria-label="Navegación rápida de paciente"
    >
        <button
            type="button"
            class="patient-bottom-nav-item"
            :class="{
                'is-active': isPatientDashboard && mobileSection === 'home',
            }"
            @click="handleHomeClick"
        >
            <Home :size="19" aria-hidden="true" />
            <span>Inicio</span>
        </button>

        <Link
            :href="patientRelativesIndex()"
            class="patient-bottom-nav-item"
            :class="{ 'is-active': isRelativesActive }"
            :aria-current="isRelativesActive ? 'page' : undefined"
        >
            <Users :size="19" aria-hidden="true" />
            <span>Familiares</span>
        </Link>

        <Link
            :href="patientDocumentsIndex()"
            class="patient-bottom-nav-item"
            :class="{ 'is-active': isDocumentsActive }"
            :aria-current="isDocumentsActive ? 'page' : undefined"
        >
            <FileText :size="19" aria-hidden="true" />
            <span>Documentos</span>
        </Link>

        <button
            v-if="isPatientPromotionsEnabled"
            type="button"
            class="patient-bottom-nav-item position-relative"
            :class="{
                'is-active':
                    isPatientDashboard && mobileSection === 'promotions',
            }"
            @click="handlePromotionsClick"
        >
            <Tag :size="19" aria-hidden="true" />
            <span>Promociones</span>
            <span
                v-if="hasPromotions"
                class="patient-bottom-nav-dot"
                aria-hidden="true"
            />
        </button>

        <button
            type="button"
            class="patient-bottom-nav-item"
            @click="openMobileSidebar"
        >
            <Menu :size="19" aria-hidden="true" />
            <span>Menú</span>
        </button>
    </nav>
</template>

<style scoped>
.patient-mobile-bottom-nav {
    position: fixed;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 1030;
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    align-items: stretch;
    justify-items: stretch;
    gap: 0;
    padding: 0.45rem 0.25rem max(0.55rem, env(safe-area-inset-bottom));
    border-top: 1px solid var(--clinic-glass-shell-border);
    background-color: var(--clinic-glass-overlay-bg);
    backdrop-filter: blur(18px) saturate(140%);
    -webkit-backdrop-filter: blur(18px) saturate(140%);
}

.patient-mobile-bottom-nav.is-four-cols {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

.patient-bottom-nav-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    justify-self: stretch;
    gap: 0.2rem;
    box-sizing: border-box;
    width: 100%;
    min-width: 0;
    min-height: 2.75rem;
    margin: 0;
    padding: 0.35rem 0.125rem;
    border: 0;
    border-radius: var(--bs-border-radius);
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: clamp(0.65rem, 2.7vw, 0.74rem);
    font-weight: 500;
    line-height: 1.15;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-bottom-nav-item > svg {
    display: block;
    flex-shrink: 0;
    width: 19px;
    height: 19px;
}

.patient-bottom-nav-item > span:not(.patient-bottom-nav-dot) {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.patient-bottom-nav-item:hover {
    color: var(--bs-body-color);
}

.patient-bottom-nav-item:active {
    transform: scale(0.96);
}

.patient-bottom-nav-item:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-bottom-nav-item.is-active {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.patient-bottom-nav-dot {
    position: absolute;
    top: 0.3rem;
    right: calc(50% - 0.85rem);
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
}

@media (prefers-reduced-transparency: reduce) {
    .patient-mobile-bottom-nav {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .patient-bottom-nav-item {
        transition: none;
    }
}
</style>
