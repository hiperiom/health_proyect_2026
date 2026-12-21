<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Baby,
    Calendar,
    GitFork,
    HelpCircle,
    IdCard,
    Phone,
    ShieldCheck,
    User,
    UserPlus,
    Users,
} from '@lucide/vue';
import type { Driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { onUnmounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import RelativeFormSheet from '@/components/patient_dashboard/RelativeFormSheet.vue';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { buildPatientFamilyTreeTourSteps } from '@/lib/patientFamilyTreeTour';
import { dashboard } from '@/routes';
import {
    familyTree as familyTreeRoute,
    index as patientDashboardIndexRoute,
} from '@/routes/patient-dashboard';
import { index as relativesIndexRoute } from '@/routes/patient-dashboard/relatives';
import type {
    FamilyRelationshipOption,
    FamilyRelationshipValue,
    FamilyTreePayload,
    GeoMunicipalityOption,
    GeoStateOption,
    SelectOption,
} from '@/types/patient_relatives';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndexRoute().url,
            },
            {
                title: 'Mis Familiares',
                href: relativesIndexRoute().url,
            },
            {
                title: 'Árbol Genealógico',
                href: familyTreeRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    tree: FamilyTreePayload;
    availableRelationships: FamilyRelationshipOption[];
    availableNacionalities: SelectOption[];
    availableGenders: SelectOption[];
    availableDelegationReasons?: SelectOption[];
    availableStates: GeoStateOption[];
    availableMunicipalities: GeoMunicipalityOption[];
    today: string;
}>();

const sheetOpen = ref(false);
const defaultRelationship = ref<FamilyRelationshipValue | null>(null);
let activeTour: Driver | null = null;

function stopFamilyTreeTour(): void {
    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
    }
}

onUnmounted(() => {
    stopFamilyTreeTour();
});

function openRegisterFor(role: FamilyRelationshipValue | null): void {
    stopFamilyTreeTour();
    defaultRelationship.value = role;
    sheetOpen.value = true;
}

async function startFamilyTreeTour(): Promise<void> {
    if (typeof window === 'undefined') {
        return;
    }

    stopFamilyTreeTour();

    const prefersReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    const steps = buildPatientFamilyTreeTourSteps({
        totalRelatives: props.tree.summary.total,
        hasFather: props.tree.summary.hasFather,
        hasMother: props.tree.summary.hasMother,
        childrenCount: props.tree.summary.childrenCount,
    });

    try {
        const { driver } = await import('driver.js');

        activeTour = driver({
            showProgress: true,
            progressText: '{{current}} de {{total}}',
            animate: !prefersReducedMotion,
            smoothScroll: !prefersReducedMotion,
            allowClose: true,
            allowKeyboardControl: true,
            skipMissingElement: true,
            overlayOpacity: 0.52,
            stagePadding: 8,
            stageRadius: 14,
            popoverClass: 'clinic-driver-popover',
            nextBtnText: 'Siguiente →',
            prevBtnText: '← Anterior',
            doneBtnText: 'Finalizar',
            steps,
            onDestroyed: () => {
                activeTour = null;
            },
        });

        activeTour.drive();
    } catch {
        toast.error('No se pudo iniciar el recorrido guiado', {
            description: 'Recarga la página e inténtalo nuevamente.',
        });
    }
}
</script>

<template>
    <Head title="Árbol Genealógico Familiar" />

    <div class="container-fluid px-3 px-md-4 px-xl-5 py-4">
        <div class="mx-auto d-flex flex-column gap-4" style="max-width: 82rem">
            <!-- Cabecera -->
            <div
                class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-lg-between gap-3"
            >
                <div class="d-flex flex-column gap-2">
                    <Heading
                        variant="page"
                        title="Árbol Genealógico Familiar"
                        description="Visualización por generaciones de tu núcleo familiar registrado: padres, titular e hijos."
                    />
                </div>

                <div class="family-tree-header-actions">
                    <Link
                        id="tree-manage-list-btn"
                        :href="relativesIndexRoute()"
                        class="btn btn-outline-secondary family-tree-action-btn"
                    >
                        <Users :size="16" class="flex-shrink-0" aria-hidden="true" />
                        <span class="d-none d-sm-inline">
                            Gestionar lista ({{ tree.summary.total }})
                        </span>
                        <span class="d-sm-none">
                            Lista ({{ tree.summary.total }})
                        </span>
                    </Link>
                    <Button
                        id="tree-register-relative-btn"
                        type="button"
                        class="family-tree-action-btn"
                        aria-label="Registrar familiar"
                        @click="openRegisterFor(null)"
                    >
                        <UserPlus :size="16" class="flex-shrink-0" aria-hidden="true" />
                        <span class="d-none d-sm-inline">Registrar familiar</span>
                        <span class="d-sm-none">Registrar</span>
                    </Button>
                    <TooltipProvider :delay-duration="150">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <button
                                    id="tour-family-tree-help-btn"
                                    type="button"
                                    class="family-tree-tour-btn flex-shrink-0"
                                    aria-label="¿Cómo funciona el Árbol Genealógico?"
                                    @click="startFamilyTreeTour"
                                >
                                    <HelpCircle
                                        :size="16"
                                        class="family-tree-tour-icon"
                                        aria-hidden="true"
                                    />
                                </button>
                            </TooltipTrigger>
                            <TooltipContent side="bottom">
                                ¿Cómo funciona el Árbol Genealógico?
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </div>
            </div>

            <!-- Lienzo genealógico -->
            <section
                aria-label="Diagrama genealógico familiar"
                class="card clinic-glass-surface border-1 rounded-4 p-3 p-md-4 p-lg-5"
            >
                <div
                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-4 border-bottom border-secondary-subtle"
                >
                    <div class="d-flex align-items-center gap-2">
                        <span
                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs d-inline-flex align-items-center gap-1"
                        >
                            <GitFork :size="13" aria-hidden="true" />
                            <span>3 Generaciones</span>
                        </span>
                        <span class="clinic-text-sm text-body-secondary">
                            Haz clic en cualquier espacio pendiente para
                            registrar un familiar directamente.
                        </span>
                    </div>
                </div>

                <div class="family-tree-canvas d-flex flex-column align-items-center">
                    <!-- GENERACIÓN 1: PADRES -->
                    <div id="tour-family-tree-parents" class="w-100">
                        <div class="text-center mb-3">
                            <span
                                class="badge rounded-pill bg-secondary-subtle text-body-emphasis clinic-text-xs text-uppercase"
                            >
                                Generación I · Progenitores
                            </span>
                        </div>

                        <div
                            class="row g-3 justify-content-center mx-auto"
                            style="max-width: 48rem"
                        >
                            <!-- Padre -->
                            <div class="col-12 col-md-6">
                                <article
                                    v-if="tree.parents.father"
                                    class="tree-node-card tree-node-card--parent card rounded-4 h-100"
                                >
                                    <div class="card-body p-3 d-flex gap-3">
                                        <span
                                            class="tree-avatar bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                                            aria-hidden="true"
                                        >
                                            {{ tree.parents.father.initials }}
                                        </span>
                                        <div class="min-w-0 flex-grow-1">
                                            <span
                                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis clinic-text-xs mb-1"
                                            >
                                                Padre
                                            </span>
                                            <h3
                                                class="clinic-text-base fw-semibold text-body mb-1 text-truncate"
                                            >
                                                {{
                                                    tree.parents.father.fullName
                                                }}
                                            </h3>
                                            <div
                                                class="d-flex flex-column gap-1 clinic-text-xs text-body-secondary"
                                            >
                                                <span
                                                    v-if="
                                                        tree.parents.father
                                                            .formattedDni
                                                    "
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <IdCard
                                                        :size="13"
                                                        aria-hidden="true"
                                                    />
                                                    {{
                                                        tree.parents.father
                                                            .formattedDni
                                                    }}
                                                </span>
                                                <span
                                                    v-if="
                                                        tree.parents.father
                                                            .age !== null
                                                    "
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <Calendar
                                                        :size="13"
                                                        aria-hidden="true"
                                                    />
                                                    {{ tree.parents.father.age }}
                                                    años
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </article>

                                <button
                                    v-else
                                    type="button"
                                    class="tree-empty-slot w-100 h-100 rounded-4 p-3 d-flex flex-column align-items-center justify-content-center gap-2 text-center"
                                    @click="openRegisterFor('padre')"
                                >
                                    <span
                                        class="tree-avatar tree-avatar--muted"
                                        aria-hidden="true"
                                    >
                                        <UserPlus :size="18" />
                                    </span>
                                    <span
                                        class="clinic-text-sm fw-semibold text-body"
                                    >
                                        Registrar Padre
                                    </span>
                                    <span
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        Pendiente por vincular
                                    </span>
                                </button>
                            </div>

                            <!-- Madre -->
                            <div class="col-12 col-md-6">
                                <article
                                    v-if="tree.parents.mother"
                                    class="tree-node-card tree-node-card--parent card rounded-4 h-100"
                                >
                                    <div class="card-body p-3 d-flex gap-3">
                                        <span
                                            class="tree-avatar bg-info-subtle text-info-emphasis border border-info-subtle"
                                            aria-hidden="true"
                                        >
                                            {{ tree.parents.mother.initials }}
                                        </span>
                                        <div class="min-w-0 flex-grow-1">
                                            <span
                                                class="badge rounded-pill bg-info-subtle text-info-emphasis clinic-text-xs mb-1"
                                            >
                                                Madre
                                            </span>
                                            <h3
                                                class="clinic-text-base fw-semibold text-body mb-1 text-truncate"
                                            >
                                                {{
                                                    tree.parents.mother.fullName
                                                }}
                                            </h3>
                                            <div
                                                class="d-flex flex-column gap-1 clinic-text-xs text-body-secondary"
                                            >
                                                <span
                                                    v-if="
                                                        tree.parents.mother
                                                            .formattedDni
                                                    "
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <IdCard
                                                        :size="13"
                                                        aria-hidden="true"
                                                    />
                                                    {{
                                                        tree.parents.mother
                                                            .formattedDni
                                                    }}
                                                </span>
                                                <span
                                                    v-if="
                                                        tree.parents.mother
                                                            .age !== null
                                                    "
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <Calendar
                                                        :size="13"
                                                        aria-hidden="true"
                                                    />
                                                    {{ tree.parents.mother.age }}
                                                    años
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </article>

                                <button
                                    v-else
                                    type="button"
                                    class="tree-empty-slot w-100 h-100 rounded-4 p-3 d-flex flex-column align-items-center justify-content-center gap-2 text-center"
                                    @click="openRegisterFor('madre')"
                                >
                                    <span
                                        class="tree-avatar tree-avatar--muted"
                                        aria-hidden="true"
                                    >
                                        <UserPlus :size="18" />
                                    </span>
                                    <span
                                        class="clinic-text-sm fw-semibold text-body"
                                    >
                                        Registrar Madre
                                    </span>
                                    <span
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        Pendiente por vincular
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Conector vertical Padres -> Titular -->
                    <div class="tree-connector-stem" aria-hidden="true">
                        <span class="tree-connector-dot" />
                    </div>

                    <!-- GENERACIÓN 2: TITULAR (TÚ) -->
                    <div
                        id="tour-family-tree-self"
                        class="w-100 d-flex flex-column align-items-center"
                    >
                        <div class="text-center mb-2">
                            <span
                                class="badge rounded-pill bg-primary text-white clinic-text-xs text-uppercase"
                            >
                                Generación II · Titular de la cuenta
                            </span>
                        </div>

                        <article
                            class="tree-node-card tree-node-card--self card rounded-4 w-100"
                            style="max-width: 26rem"
                        >
                            <div class="card-body p-4 d-flex align-items-center gap-3">
                                <span
                                    class="tree-avatar tree-avatar--self"
                                    aria-hidden="true"
                                >
                                    {{ tree.self.initials }}
                                </span>

                                <div class="min-w-0 flex-grow-1">
                                    <div
                                        class="d-flex align-items-center gap-2 mb-1"
                                    >
                                        <span
                                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis clinic-text-xs d-inline-flex align-items-center gap-1"
                                        >
                                            <ShieldCheck
                                                :size="12"
                                                aria-hidden="true"
                                            />
                                            <span>{{ tree.self.roleLabel }}</span>
                                        </span>
                                    </div>
                                    <h3
                                        class="clinic-text-title fw-bold text-body mb-1 text-truncate"
                                    >
                                        {{ tree.self.fullName }}
                                    </h3>
                                    <div
                                        class="d-flex flex-wrap gap-3 clinic-text-xs text-body-secondary"
                                    >
                                        <span
                                            v-if="tree.self.formattedDni"
                                            class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                        >
                                            <IdCard
                                                :size="13"
                                                aria-hidden="true"
                                            />
                                            {{ tree.self.formattedDni }}
                                        </span>
                                        <span
                                            v-if="tree.self.age !== null"
                                            class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                        >
                                            <Calendar
                                                :size="13"
                                                aria-hidden="true"
                                            />
                                            {{ tree.self.age }} años
                                        </span>
                                        <span
                                            v-if="tree.self.phoneMobile"
                                            class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                        >
                                            <Phone
                                                :size="13"
                                                aria-hidden="true"
                                            />
                                            {{ tree.self.phoneMobile }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>

                    <!-- Conector vertical Titular -> Hijos -->
                    <div class="tree-connector-stem" aria-hidden="true">
                        <span class="tree-connector-dot" />
                    </div>

                    <!-- GENERACIÓN 3: HIJOS -->
                    <div id="tour-family-tree-children" class="w-100">
                        <div class="text-center mb-3">
                            <span
                                class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle clinic-text-xs text-uppercase"
                            >
                                Generación III · Descendientes ({{
                                    tree.children.length
                                }})
                            </span>
                        </div>

                        <div
                            class="row g-3 justify-content-center mx-auto"
                            style="max-width: 68rem"
                        >
                            <div
                                v-for="child in tree.children"
                                :key="child.userId"
                                class="col-12 col-sm-6 col-lg-4"
                            >
                                <article
                                    class="tree-node-card tree-node-card--child card rounded-4 h-100"
                                >
                                    <div class="card-body p-3 d-flex gap-3">
                                        <span
                                            class="tree-avatar bg-success-subtle text-success-emphasis border border-success-subtle"
                                            aria-hidden="true"
                                        >
                                            {{ child.initials }}
                                        </span>
                                        <div class="min-w-0 flex-grow-1">
                                            <span
                                                class="badge rounded-pill bg-success-subtle text-success-emphasis clinic-text-xs d-inline-flex align-items-center gap-1 mb-1"
                                            >
                                                <Baby
                                                    :size="12"
                                                    aria-hidden="true"
                                                />
                                                <span>Hijo</span>
                                            </span>
                                            <h3
                                                class="clinic-text-base fw-semibold text-body mb-1 text-truncate"
                                            >
                                                {{ child.fullName }}
                                            </h3>
                                            <div
                                                class="d-flex flex-column gap-1 clinic-text-xs text-body-secondary"
                                            >
                                                <span
                                                    v-if="child.formattedDni"
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <IdCard
                                                        :size="13"
                                                        aria-hidden="true"
                                                    />
                                                    {{ child.formattedDni }}
                                                </span>
                                                <span
                                                    v-if="child.age !== null"
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <Calendar
                                                        :size="13"
                                                        aria-hidden="true"
                                                    />
                                                    {{ child.age }} años
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            </div>

                            <!-- Tarjeta de acción rápida para agregar hijo -->
                            <div class="col-12 col-sm-6 col-lg-4">
                                <button
                                    type="button"
                                    class="tree-empty-slot w-100 h-100 rounded-4 p-3 d-flex flex-column align-items-center justify-content-center gap-2 text-center"
                                    @click="openRegisterFor('hijo')"
                                >
                                    <span
                                        class="tree-avatar tree-avatar--muted"
                                        aria-hidden="true"
                                    >
                                        <User :size="18" />
                                    </span>
                                    <span
                                        class="clinic-text-sm fw-semibold text-body"
                                    >
                                        Agregar hijo / hija
                                    </span>
                                    <span
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        Registrar un nuevo descendiente
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <RelativeFormSheet
        v-model:open="sheetOpen"
        :default-relationship="defaultRelationship"
        :summary="tree.summary"
        :available-relationships="availableRelationships"
        :available-nacionalities="availableNacionalities"
        :available-genders="availableGenders"
        :available-delegation-reasons="availableDelegationReasons ?? []"
        :available-states="availableStates"
        :available-municipalities="availableMunicipalities"
        :today="today"
    />
</template>

<style scoped>
.family-tree-header-actions {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: flex-end;
    align-self: flex-end;
    gap: 0.5rem;
    flex-shrink: 0;
    max-width: 100%;
}

@media (min-width: 992px) {
    .family-tree-header-actions {
        align-self: center;
    }
}

.family-tree-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    height: 2.75rem;
    min-height: 2.75rem;
    padding-inline: 0.85rem;
    white-space: nowrap;
    flex-shrink: 0;
}

@media (min-width: 576px) {
    .family-tree-action-btn {
        gap: 0.5rem;
        padding-inline: 1rem;
    }
}

.family-tree-tour-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    min-width: 2.75rem;
    min-height: 2.75rem;
    flex-shrink: 0;
    padding: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 120ms
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.family-tree-tour-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.family-tree-tour-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.family-tree-tour-btn:active {
    transform: scale(0.98);
}

.family-tree-tour-icon {
    flex-shrink: 0;
}

.tree-connector-stem {
    position: relative;
    width: 2px;
    height: 2.5rem;
    background-color: var(--bs-border-color);
    margin: 0.75rem 0;
}

.tree-connector-dot {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 0.625rem;
    height: 0.625rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    border: 2px solid var(--bs-body-bg);
}

.tree-node-card {
    background-color: var(--clinic-surface);
    border: 1px solid var(--clinic-glass-surface-border);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.tree-node-card--self {
    border: 2px solid var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    box-shadow: var(--clinic-shadow-card);
}

.tree-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 9999px;
    font-weight: 700;
    flex-shrink: 0;
}

.tree-avatar--self {
    width: 3.25rem;
    height: 3.25rem;
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.tree-avatar--muted {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.tree-empty-slot {
    min-height: 7rem;
    border: 2px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.tree-empty-slot:hover {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.tree-empty-slot:active {
    transform: scale(0.99);
}

.tree-empty-slot:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

@media (prefers-reduced-motion: reduce) {
    .tree-node-card,
    .tree-empty-slot,
    .family-tree-tour-btn {
        transition: none;
    }

    .tree-empty-slot:active,
    .family-tree-tour-btn:active {
        transform: none;
    }
}
</style>
