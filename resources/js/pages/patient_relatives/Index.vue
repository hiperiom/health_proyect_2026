<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Baby,
    Calendar,
    Check,
    Copy,
    Eye,
    FileUp,
    GitFork,
    HelpCircle,
    IdCard,
    Mail,
    MapPin,
    Phone,
    Search,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserPlus,
    Users,
    X,
} from '@lucide/vue';
import type { Driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, onUnmounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import RelativeFormSheet from '@/components/patient_dashboard/RelativeFormSheet.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { buildPatientRelativesTourSteps } from '@/lib/patientRelativesTour';
import { dashboard } from '@/routes';
import {
    familyTree as familyTreeRoute,
    index as patientDashboardIndexRoute,
} from '@/routes/patient-dashboard';
import {
    destroy as destroyRelativeRoute,
    index as relativesIndexRoute,
} from '@/routes/patient-dashboard/relatives';
import type {
    FamilyRelationshipOption,
    FamilyRelationshipValue,
    GeoMunicipalityOption,
    GeoStateOption,
    PatientRelativeItem,
    PatientRelativesSummary,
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
        ],
    }),
});

const props = withDefaults(
    defineProps<{
        relatives: PatientRelativeItem[];
        summary: PatientRelativesSummary;
        availableRelationships: FamilyRelationshipOption[];
        availableNacionalities: SelectOption[];
        availableGenders: SelectOption[];
        availableDelegationReasons?: SelectOption[];
        availableStates: GeoStateOption[];
        availableMunicipalities: GeoMunicipalityOption[];
        today: string;
        titularPhone?: string | null;
    }>(),
    {
        availableDelegationReasons: () => [],
        titularPhone: null,
    },
);

const page = usePage();
const temporaryPassword = ref<string | null>(
    (page.flash as { temporary_password?: string } | undefined)
        ?.temporary_password ?? null,
);
const copiedPassword = ref(false);

const removeFlashListener = router.on('flash', (event) => {
    const flash = (event as CustomEvent).detail?.flash as
        | { temporary_password?: string }
        | undefined;

    if (flash?.temporary_password) {
        temporaryPassword.value = flash.temporary_password;
        copiedPassword.value = false;
    }
});

let activeTour: Driver | null = null;

onUnmounted(() => {
    removeFlashListener();

    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
    }
});

async function copyTemporaryPassword(): Promise<void> {
    if (!temporaryPassword.value) {
        return;
    }

    try {
        await navigator.clipboard.writeText(temporaryPassword.value);
        copiedPassword.value = true;
        toast.success('Contraseña temporal copiada al portapapeles.');
    } catch {
        toast.error('No se pudo copiar automáticamente. Cópiala manualmente.');
    }
}

const sheetOpen = ref(false);
const defaultRelationship = ref<FamilyRelationshipValue | null>(null);
const relationshipFilter = ref<'all' | FamilyRelationshipValue>('all');
const searchQuery = ref('');

function openRegisterSheet(
    preset: FamilyRelationshipValue | null = null,
): void {
    defaultRelationship.value = preset;
    sheetOpen.value = true;
}

const filteredRelatives = computed<PatientRelativeItem[]>(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return props.relatives.filter((item) => {
        if (
            relationshipFilter.value !== 'all' &&
            item.relationshipType !== relationshipFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        return [
            item.fullName,
            item.formattedDni ?? '',
            item.email ?? '',
            item.relationshipLabel,
        ]
            .join(' ')
            .toLowerCase()
            .includes(query);
    });
});

const hasActiveFilter = computed(
    () => relationshipFilter.value !== 'all' || searchQuery.value.trim() !== '',
);

function resetFilters(): void {
    relationshipFilter.value = 'all';
    searchQuery.value = '';
}

const unlinkTarget = ref<PatientRelativeItem | null>(null);
const unlinkProcessing = ref(false);

function confirmUnlink(item: PatientRelativeItem): void {
    unlinkTarget.value = item;
}

function executeUnlink(): void {
    if (!unlinkTarget.value || unlinkProcessing.value) {
        return;
    }

    unlinkProcessing.value = true;

    router.delete(destroyRelativeRoute({ relative: unlinkTarget.value.id }).url, {
        preserveScroll: true,
        onSuccess: () => {
            unlinkTarget.value = null;
            toast.success('Familiar desvinculado de tu grupo familiar.');
        },
        onError: () => {
            toast.error('No se pudo desvincular al familiar.');
        },
        onFinish: () => {
            unlinkProcessing.value = false;
        },
    });
}

function relationshipBadgeClass(type: FamilyRelationshipValue): string {
    if (type === 'padre') {
        return 'bg-primary-subtle text-primary-emphasis border border-primary-subtle';
    }

    if (type === 'madre') {
        return 'bg-info-subtle text-info-emphasis border border-info-subtle';
    }

    return 'bg-success-subtle text-success-emphasis border border-success-subtle';
}

const parentsRegisteredCount = computed(
    () => (props.summary.hasFather ? 1 : 0) + (props.summary.hasMother ? 1 : 0),
);

const delegationTarget = ref<PatientRelativeItem | null>(null);
const delegationForm = useForm({
    enable_delegation: true,
    delegation_reason: '',
    delegation_notes: '',
    sworn_declaration_accepted: false,
    support_document: null as File | null,
});

function openDelegationDialog(item: PatientRelativeItem): void {
    delegationTarget.value = item;
    delegationForm.reset();
    delegationForm.clearErrors();
    delegationForm.enable_delegation = true;
    delegationForm.delegation_reason = item.delegationReason ?? '';
    delegationForm.delegation_notes = item.delegationNotes ?? '';
    delegationForm.sworn_declaration_accepted = false;
    delegationForm.support_document = null;
}

function handleDelegationFileChange(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    delegationForm.support_document = target?.files?.[0] ?? null;
}

function submitDelegationActivation(): void {
    if (!delegationTarget.value || delegationForm.processing) {
        return;
    }

    delegationForm.transform((data) => ({
        ...data,
        _method: 'PATCH',
    })).post(`/patient-dashboard/relatives/${delegationTarget.value.id}/delegation`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            delegationTarget.value = null;
            toast.success('Gestión delegada actualizada correctamente.');
        },
        onError: () => {
            toast.error('Verifica los datos de delegación antes de continuar.');
        },
    });
}

function revokeDelegation(item: PatientRelativeItem): void {
    router.patch(
        `/patient-dashboard/relatives/${item.id}/delegation`,
        { enable_delegation: false },
        {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Gestión delegada revocada.');
            },
        },
    );
}
async function startRelativesTour(): Promise<void> {
    if (typeof window === 'undefined') {
        return;
    }

    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
    }

    const prefersReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    const steps = buildPatientRelativesTourSteps({
        hasRelatives: filteredRelatives.value.length > 0,
        totalRelatives: props.summary.total,
        parentsCount: parentsRegisteredCount.value,
        childrenCount: props.summary.childrenCount,
        hasActiveFilter: hasActiveFilter.value,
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
    <Head title="Mis Familiares" />

    <div class="container-fluid px-3 px-md-4 px-xl-5 py-4">
        <div class="mx-auto d-flex flex-column gap-4" style="max-width: 82rem">
            <!-- Cabecera -->
            <div
                class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-xl-between gap-3"
            >
                <div class="relatives-header-copy d-flex flex-column gap-2">
                    <Heading
                        variant="page"
                        title="Mis Familiares"
                        description="Registra y gestiona a tu padre, madre e hijos dentro de tu grupo familiar."
                    />
                </div>

                <div class="relatives-header-actions">
                    <Link
                        id="go-to-family-tree-btn"
                        :href="familyTreeRoute()"
                        class="btn btn-outline-primary relatives-action-btn"
                        aria-label="Ver árbol genealógico"
                    >
                        <GitFork :size="16" class="flex-shrink-0" aria-hidden="true" />
                        <span class="d-none d-sm-inline">Ver árbol genealógico</span>
                        <span class="d-sm-none">Árbol</span>
                    </Link>

                    <Button
                        id="open-register-relative-btn"
                        type="button"
                        class="relatives-action-btn"
                        aria-label="Registrar familiar"
                        @click="openRegisterSheet(null)"
                    >
                        <UserPlus :size="16" class="flex-shrink-0" aria-hidden="true" />
                        <span class="d-none d-sm-inline">Registrar familiar</span>
                        <span class="d-sm-none">Registrar</span>
                    </Button>

                    <TooltipProvider :delay-duration="150">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <button
                                    id="tour-relatives-help-btn"
                                    type="button"
                                    class="relative-tour-btn flex-shrink-0"
                                    aria-label="¿Cómo funciona Mis Familiares?"
                                    @click="startRelativesTour"
                                >
                                    <HelpCircle
                                        :size="16"
                                        class="relative-tour-icon"
                                        aria-hidden="true"
                                    />
                                </button>
                            </TooltipTrigger>
                            <TooltipContent side="bottom">
                                ¿Cómo funciona Mis Familiares?
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </div>
            </div>

            <!-- Banner de contraseña temporal generada -->
            <div
                v-if="temporaryPassword"
                class="alert alert-success d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-0 rounded-4 clinic-glass-surface border border-success-subtle"
                role="status"
            >
                <div class="d-flex flex-column gap-1">
                    <strong class="clinic-text-sm">
                        Contraseña temporal generada para el familiar
                    </strong>
                    <span class="clinic-text-xs text-body-secondary">
                        Compártela de forma segura para su primer ingreso al
                        sistema.
                    </span>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <code
                        class="px-3 py-1 rounded-3 bg-body-tertiary text-body fw-semibold clinic-tabular"
                    >
                        {{ temporaryPassword }}
                    </code>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1"
                        @click="copyTemporaryPassword"
                    >
                        <Check
                            v-if="copiedPassword"
                            :size="14"
                            aria-hidden="true"
                        />
                        <Copy v-else :size="14" aria-hidden="true" />
                        <span>{{ copiedPassword ? 'Copiada' : 'Copiar' }}</span>
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        aria-label="Cerrar aviso"
                        @click="temporaryPassword = null"
                    >
                        <X :size="14" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <!-- KPIs del grupo familiar -->
            <div id="tour-relatives-kpis" class="relatives-kpi-grid">
                <div
                    class="card clinic-glass-surface border-1 rounded-4 h-100 relative-kpi-card"
                >
                    <div class="card-body relative-kpi-body">
                        <div class="relative-kpi-content">
                            <div
                                class="clinic-text-xs text-body-secondary text-uppercase fw-semibold relative-kpi-label"
                            >
                                <span class="d-none d-sm-inline"
                                    >Familiares vinculados</span
                                >
                                <span class="d-sm-none">Familiares</span>
                            </div>
                            <div
                                class="clinic-text-page fw-bold clinic-tabular text-body relative-kpi-value"
                            >
                                {{ summary.total }}
                            </div>
                        </div>
                        <span
                            class="relative-kpi-icon bg-primary-subtle text-primary-emphasis"
                            aria-hidden="true"
                        >
                            <Users :size="20" />
                        </span>
                    </div>
                </div>

                <div
                    class="card clinic-glass-surface border-1 rounded-4 h-100 relative-kpi-card"
                >
                    <div class="card-body relative-kpi-body">
                        <div class="relative-kpi-content">
                            <div
                                class="clinic-text-xs text-body-secondary text-uppercase fw-semibold relative-kpi-label"
                            >
                                <span class="d-none d-sm-inline"
                                    >Padres registrados</span
                                >
                                <span class="d-sm-none">Padres</span>
                            </div>
                            <div
                                class="clinic-text-page fw-bold clinic-tabular text-body relative-kpi-value"
                            >
                                {{ parentsRegisteredCount }} / 2
                            </div>
                        </div>
                        <span
                            class="relative-kpi-icon bg-info-subtle text-info-emphasis"
                            aria-hidden="true"
                        >
                            <UserCheck :size="20" />
                        </span>
                    </div>
                </div>

                <div
                    class="card clinic-glass-surface border-1 rounded-4 h-100 relative-kpi-card"
                >
                    <div class="card-body relative-kpi-body">
                        <div class="relative-kpi-content">
                            <div
                                class="clinic-text-xs text-body-secondary text-uppercase fw-semibold relative-kpi-label"
                            >
                                <span class="d-none d-sm-inline"
                                    >Hijos registrados</span
                                >
                                <span class="d-sm-none">Hijos</span>
                            </div>
                            <div
                                class="clinic-text-page fw-bold clinic-tabular text-body relative-kpi-value"
                            >
                                {{ summary.childrenCount }}
                            </div>
                        </div>
                        <span
                            class="relative-kpi-icon bg-success-subtle text-success-emphasis"
                            aria-hidden="true"
                        >
                            <Baby :size="20" />
                        </span>
                    </div>
                </div>
            </div>

            <!-- Filtros y búsqueda -->
            <div
                id="tour-relatives-filters"
                class="card clinic-glass-surface border-1 rounded-4"
            >
                <div
                    class="card-body py-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3"
                >
                    <div
                        class="d-flex flex-wrap align-items-center gap-2"
                        role="group"
                        aria-label="Filtrar por parentesco"
                    >
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill clinic-text-sm"
                            :class="
                                relationshipFilter === 'all'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="relationshipFilter = 'all'"
                        >
                            Todos ({{ relatives.length }})
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill clinic-text-sm"
                            :class="
                                relationshipFilter === 'padre'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="relationshipFilter = 'padre'"
                        >
                            Padre
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill clinic-text-sm"
                            :class="
                                relationshipFilter === 'madre'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="relationshipFilter = 'madre'"
                        >
                            Madre
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill clinic-text-sm"
                            :class="
                                relationshipFilter === 'hijo'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="relationshipFilter = 'hijo'"
                        >
                            Hijos ({{ summary.childrenCount }})
                        </button>
                    </div>

                    <div
                        class="position-relative flex-grow-1"
                        style="max-width: 22rem"
                    >
                        <Search
                            :size="15"
                            class="relative-search-icon"
                            aria-hidden="true"
                        />
                        <input
                            v-model="searchQuery"
                            type="search"
                            class="form-control form-control-sm relative-search-input"
                            placeholder="Buscar por nombre, cédula o correo..."
                            aria-label="Buscar familiar"
                        />
                    </div>
                </div>
            </div>

            <!-- Lista de familiares -->
            <div id="tour-relatives-list">
                <div v-if="filteredRelatives.length > 0" class="row g-3">
                    <div
                        v-for="(item, index) in filteredRelatives"
                        :key="item.id"
                        class="col-12 col-md-6 col-xl-4"
                    >
                    <article
                        class="card clinic-glass-surface border-1 rounded-4 h-100 relative-card"
                    >
                        <div class="card-body d-flex flex-column gap-3 p-4">
                            <div
                                class="d-flex align-items-start justify-content-between gap-3"
                            >
                                <div
                                    class="d-flex align-items-center gap-3 min-w-0"
                                >
                                    <span
                                        class="relative-avatar clinic-text-base fw-bold"
                                        aria-hidden="true"
                                    >
                                        {{ item.initials }}
                                    </span>

                                    <div class="min-w-0">
                                        <div
                                            class="d-flex flex-wrap align-items-center gap-1 mb-1"
                                        >
                                            <span
                                                class="badge rounded-pill clinic-text-xs"
                                                :class="
                                                    relationshipBadgeClass(
                                                        item.relationshipType,
                                                    )
                                                "
                                            >
                                                {{ item.relationshipLabel }}
                                            </span>
                                            <span
                                                v-if="item.isMinor"
                                                class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle clinic-text-xs"
                                            >
                                                Menor tutelado
                                            </span>
                                            <span
                                                v-else-if="
                                                    item.canManageAppointments
                                                "
                                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs"
                                            >
                                                Gestión delegada
                                            </span>
                                        </div>
                                        <h2
                                            class="clinic-text-title fw-semibold text-body mb-0 text-truncate"
                                        >
                                            {{ item.fullName }}
                                        </h2>
                                    </div>
                                </div>
                            </div>

                            <dl
                                class="d-flex flex-column gap-2 mb-0 clinic-text-sm text-body-secondary"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <IdCard
                                        :size="15"
                                        class="flex-shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <dt class="visually-hidden">Documento</dt>
                                    <dd class="mb-0 clinic-tabular">
                                        {{
                                            item.formattedDni ??
                                            'Sin documento registrado'
                                        }}
                                    </dd>
                                </div>

                                <div class="d-flex align-items-center gap-2">
                                    <Calendar
                                        :size="15"
                                        class="flex-shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <dt class="visually-hidden">
                                        Edad y nacimiento
                                    </dt>
                                    <dd class="mb-0 clinic-tabular">
                                        <span v-if="item.age !== null">
                                            {{ item.age }} años
                                        </span>
                                        <span
                                            v-if="
                                                item.birthDate &&
                                                item.age !== null
                                            "
                                        >
                                            ·
                                        </span>
                                        <span>{{ item.birthDate ?? '—' }}</span>
                                    </dd>
                                </div>

                                <div
                                    class="d-flex align-items-center gap-2 min-w-0"
                                >
                                    <Mail
                                        :size="15"
                                        class="flex-shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <dt class="visually-hidden">Correo</dt>
                                    <dd class="mb-0 text-truncate">
                                        {{
                                            item.email ??
                                            'Cuenta tutelada sin correo'
                                        }}
                                    </dd>
                                </div>

                                <div
                                    v-if="item.phoneMobile"
                                    class="d-flex align-items-center gap-2"
                                >
                                    <Phone
                                        :size="15"
                                        class="flex-shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <dt class="visually-hidden">Teléfono</dt>
                                    <dd class="mb-0 clinic-tabular">
                                        {{ item.phoneMobile }}
                                    </dd>
                                </div>

                                <div
                                    v-if="
                                        item.stateName ||
                                        item.municipalityName
                                    "
                                    class="d-flex align-items-center gap-2 min-w-0"
                                >
                                    <MapPin
                                        :size="15"
                                        class="flex-shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <dt class="visually-hidden">Ubicación</dt>
                                    <dd class="mb-0 text-truncate">
                                        {{
                                            [
                                                item.municipalityName,
                                                item.stateName,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')
                                        }}
                                    </dd>
                                </div>
                                <div
                                    v-if="item.delegationReasonLabel"
                                    class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs"
                                >
                                    <ShieldCheck
                                        :size="14"
                                        class="text-primary flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        item.delegationReasonLabel
                                    }}</span>
                                    <a
                                        v-if="
                                            item.hasSupportDocument &&
                                            item.supportDocumentUrl
                                        "
                                        :href="item.supportDocumentUrl"
                                        target="_blank"
                                        rel="noopener"
                                        class="btn btn-sm btn-link p-0 text-decoration-none d-inline-flex align-items-center gap-1 clinic-text-xs"
                                    >
                                        <Eye :size="12" aria-hidden="true" />
                                        <span>Ver respaldo</span>
                                    </a>
                                </div>
                            </dl>

                            <div
                                :id="
                                    index === 0
                                        ? 'tour-relatives-first-card-actions'
                                        : undefined
                                "
                                class="pt-3 mt-auto border-top border-secondary-subtle d-flex flex-wrap align-items-center justify-content-between gap-2"
                            >
                                <span
                                    v-if="item.genderLabel"
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    {{ item.genderLabel }}
                                </span>

                                <div class="d-flex flex-wrap gap-2 ms-auto">
                                    <button
                                        v-if="
                                            !item.isMinor &&
                                            !item.canManageAppointments
                                        "
                                        type="button"
                                        class="btn btn-sm btn-outline-primary rounded-pill d-inline-flex align-items-center gap-1"
                                        @click="openDelegationDialog(item)"
                                    >
                                        <ShieldCheck
                                            :size="14"
                                            aria-hidden="true"
                                        />
                                        <span>Gestionar citas</span>
                                    </button>
                                    <button
                                        v-else-if="
                                            !item.isMinor &&
                                            item.canManageAppointments
                                        "
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary rounded-pill d-inline-flex align-items-center gap-1"
                                        @click="revokeDelegation(item)"
                                    >
                                        <span>Revocar delegación</span>
                                    </button>

                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger rounded-pill d-inline-flex align-items-center gap-1"
                                        @click="confirmUnlink(item)"
                                    >
                                        <Trash2 :size="14" aria-hidden="true" />
                                        <span>Desvincular</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            </div>

            <!-- Estado vacío -->
            <div
                v-else
                class="card clinic-glass-surface clinic-border-dashed rounded-4 text-center py-5 px-4"
            >
                <div class="d-flex flex-column align-items-center gap-2">
                    <Users
                        :size="36"
                        class="text-body-secondary opacity-75 mb-1"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{
                            hasActiveFilter
                                ? 'No hay familiares que coincidan con el filtro'
                                : 'Aún no has registrado familiares'
                        }}
                    </h2>
                    <p
                        class="clinic-text-sm text-body-secondary"
                        :class="hasActiveFilter ? 'mb-3' : 'mb-0'"
                        style="max-width: 34rem"
                    >
                        {{
                            hasActiveFilter
                                ? 'Limpia los filtros para ver todos los miembros de tu grupo familiar.'
                                : 'Registra a tu padre, madre e hijos con sus datos personales para organizar tu historial y visualizar tu árbol genealógico.'
                        }}
                    </p>

                    <div
                        v-if="hasActiveFilter"
                        class="d-flex flex-wrap justify-content-center gap-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="resetFilters"
                        >
                            Mostrar todos
                        </Button>
                    </div>
                </div>
            </div>
            </div>
        </div>
    </div>

    <!-- Panel lateral de registro -->
    <RelativeFormSheet
        v-model:open="sheetOpen"
        :default-relationship="defaultRelationship"
        :summary="summary"
        :available-relationships="availableRelationships"
        :available-nacionalities="availableNacionalities"
        :available-genders="availableGenders"
        :available-delegation-reasons="availableDelegationReasons"
        :available-states="availableStates"
        :available-municipalities="availableMunicipalities"
        :today="today"
        :titular-phone="titularPhone"
    />

    <!-- Modal de activación de gestión delegada para familiar adulto existente -->
    <Dialog
        :open="delegationTarget !== null"
        @update:open="
            if (!$event) {
                delegationTarget = null;
            }
        "
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle class="d-flex align-items-center gap-2">
                    <ShieldCheck
                        :size="18"
                        class="text-primary"
                        aria-hidden="true"
                    />
                    <span>Activar gestión delegada de citas</span>
                </DialogTitle>
                <DialogDescription>
                    Habilita la solicitud y gestión de citas médicas en nombre de
                    <strong>{{ delegationTarget?.fullName }}</strong> cuando
                    presente incapacidad o dificultad de autogestión.
                </DialogDescription>
            </DialogHeader>

            <form
                class="d-flex flex-column gap-3"
                @submit.prevent="submitDelegationActivation"
            >
                <div>
                    <label
                        for="delegation-modal-reason"
                        class="form-label clinic-text-sm fw-semibold"
                    >
                        Motivo <span class="text-danger">*</span>
                    </label>
                    <select
                        id="delegation-modal-reason"
                        v-model="delegationForm.delegation_reason"
                        class="form-select"
                        :class="{
                            'is-invalid': delegationForm.errors.delegation_reason,
                        }"
                        required
                    >
                        <option value="">Selecciona el motivo</option>
                        <option
                            v-for="reason in availableDelegationReasons"
                            :key="reason.value"
                            :value="reason.value"
                        >
                            {{ reason.label }}
                        </option>
                    </select>
                    <div
                        v-if="delegationForm.errors.delegation_reason"
                        class="invalid-feedback"
                    >
                        {{ delegationForm.errors.delegation_reason }}
                    </div>
                </div>

                <div>
                    <label
                        for="delegation-modal-notes"
                        class="form-label clinic-text-sm fw-semibold"
                    >
                        Observación (opcional)
                    </label>
                    <textarea
                        id="delegation-modal-notes"
                        v-model="delegationForm.delegation_notes"
                        rows="2"
                        maxlength="500"
                        class="form-control"
                    />
                </div>

                <div>
                    <label
                        for="delegation-modal-file"
                        class="form-label clinic-text-sm fw-semibold d-flex align-items-center gap-1"
                    >
                        <FileUp :size="14" aria-hidden="true" />
                        <span>Documento de respaldo (opcional · máx. 5 MB)</span>
                    </label>
                    <input
                        id="delegation-modal-file"
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        class="form-control form-control-sm"
                        @change="handleDelegationFileChange"
                    />
                </div>

                <label
                    for="delegation-modal-sworn"
                    class="d-flex align-items-start gap-2 clinic-text-xs text-body mb-0 cursor-pointer"
                >
                    <Checkbox
                        id="delegation-modal-sworn"
                        v-model:model-value="
                            delegationForm.sworn_declaration_accepted
                        "
                        class="mt-1 flex-shrink-0"
                    />
                    <span>
                        <strong>Declaración jurada:</strong> Confirmo estar
                        autorizado como familiar o cuidador responsable para
                        gestionar citas médicas en nombre de este paciente.
                    </span>
                </label>

                <DialogFooter class="gap-2 pt-2">
                    <DialogClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="delegationForm.processing"
                        >
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="
                            delegationForm.processing ||
                            !delegationForm.delegation_reason ||
                            !delegationForm.sworn_declaration_accepted
                        "
                    >
                        {{
                            delegationForm.processing
                                ? 'Guardando...'
                                : 'Activar delegación'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Confirmación destructiva de desvinculación -->
    <Dialog
        :open="unlinkTarget !== null"
        @update:open="
            if (!$event) {
                unlinkTarget = null;
            }
        "
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Desvincular familiar</DialogTitle>
                <DialogDescription>
                    ¿Confirmas desvincular a
                    <strong>{{ unlinkTarget?.fullName }}</strong> ({{
                        unlinkTarget?.relationshipLabel
                    }}) de tu grupo familiar? Su cuenta de usuario e historial
                    clínico se conservarán en el sistema.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="unlinkProcessing"
                    >
                        Cancelar
                    </Button>
                </DialogClose>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="unlinkProcessing"
                    @click="executeUnlink"
                >
                    {{
                        unlinkProcessing
                            ? 'Desvinculando...'
                            : 'Sí, desvincular'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.relatives-header-copy {
    min-width: 0;
}

.relatives-header-actions {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: flex-end;
    align-self: flex-end;
    gap: 0.5rem;
    flex-shrink: 0;
    max-width: 100%;
}

@media (min-width: 1200px) {
    .relatives-header-actions {
        align-self: center;
    }
}

.relatives-action-btn {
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
    .relatives-action-btn {
        gap: 0.5rem;
        padding-inline: 1rem;
    }
}

.relatives-kpi-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

.relative-kpi-card {
    min-width: 0;
}

.relative-kpi-body {
    display: flex;
    flex-direction: column-reverse;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    padding: 0.7rem 0.45rem;
    text-align: center;
    min-width: 0;
}

.relative-kpi-content {
    display: flex;
    flex-direction: column-reverse;
    align-items: center;
    gap: 0.2rem;
    min-width: 0;
    width: 100%;
}

.relative-kpi-label {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    line-height: 1.2;
}

.relative-kpi-value {
    line-height: 1.1;
    white-space: nowrap;
}

.relative-kpi-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: var(--bs-border-radius);
    flex-shrink: 0;
}

.relative-kpi-icon :deep(svg) {
    width: 1rem;
    height: 1rem;
}

@media (min-width: 576px) {
    .relatives-kpi-grid {
        gap: 1rem;
    }

    .relative-kpi-body {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 1rem 1.15rem;
        text-align: left;
    }

    .relative-kpi-content {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.25rem;
    }

    .relative-kpi-label {
        white-space: normal;
    }

    .relative-kpi-icon {
        width: 2.75rem;
        height: 2.75rem;
        border-radius: var(--bs-border-radius-lg);
    }

    .relative-kpi-icon :deep(svg) {
        width: 1.25rem;
        height: 1.25rem;
    }
}

.relative-search-icon {
    position: absolute;
    top: 50%;
    left: 0.75rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.relative-search-input {
    padding-left: 2.2rem;
}

.relative-card {
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.relative-card:hover {
    border-color: var(--bs-primary-border-subtle);
}

.relative-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    flex-shrink: 0;
}

.relative-tour-btn {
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
    font-weight: 500;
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

.relative-tour-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.relative-tour-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.relative-tour-btn:active {
    transform: scale(0.98);
}

.relative-tour-icon {
    flex-shrink: 0;
}

@media (prefers-reduced-motion: reduce) {
    .relative-card,
    .relative-tour-btn {
        transition: none;
    }

    .relative-tour-btn:active {
        transform: none;
    }
}
</style>
