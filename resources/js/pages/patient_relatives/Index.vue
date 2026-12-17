<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Baby,
    Calendar,
    Check,
    Copy,
    Eye,
    FileUp,
    GitFork,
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

onUnmounted(() => {
    removeFlashListener();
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

    router.delete(destroyRelativeRoute(unlinkTarget.value.id).url, {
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
</script>

<template>
    <Head title="Mis Familiares" />

    <div class="container-fluid px-3 px-md-4 px-xl-5 py-4">
        <div class="mx-auto d-flex flex-column gap-4" style="max-width: 82rem">
            <!-- Cabecera -->
            <div
                class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-lg-between gap-3"
            >
                <div class="d-flex flex-column gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <Link
                            :href="patientDashboardIndexRoute()"
                            class="btn btn-sm btn-outline-secondary rounded-pill d-inline-flex align-items-center gap-1 clinic-text-xs"
                        >
                            <ArrowLeft :size="14" aria-hidden="true" />
                            <span>Volver al Dashboard</span>
                        </Link>
                    </div>
                    <Heading
                        variant="page"
                        title="Mis Familiares"
                        description="Registra y gestiona a tu padre, madre e hijos dentro de tu grupo familiar."
                    />
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <Link
                        id="go-to-family-tree-btn"
                        :href="familyTreeRoute()"
                        class="btn btn-outline-primary d-inline-flex align-items-center gap-2"
                    >
                        <GitFork :size="16" aria-hidden="true" />
                        <span>Ver árbol genealógico</span>
                    </Link>

                    <Button
                        id="open-register-relative-btn"
                        type="button"
                        class="d-inline-flex align-items-center gap-2"
                        @click="openRegisterSheet(null)"
                    >
                        <UserPlus :size="16" aria-hidden="true" />
                        <span>Registrar familiar</span>
                    </Button>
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
            <div class="row g-3">
                <div class="col-12 col-sm-4">
                    <div
                        class="card clinic-glass-surface border-1 rounded-4 h-100"
                    >
                        <div
                            class="card-body d-flex align-items-center justify-content-between gap-3 py-3"
                        >
                            <div>
                                <div
                                    class="clinic-text-xs text-body-secondary text-uppercase fw-semibold"
                                >
                                    Familiares vinculados
                                </div>
                                <div
                                    class="clinic-text-page fw-bold clinic-tabular text-body mt-1"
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
                </div>

                <div class="col-12 col-sm-4">
                    <div
                        class="card clinic-glass-surface border-1 rounded-4 h-100"
                    >
                        <div
                            class="card-body d-flex align-items-center justify-content-between gap-3 py-3"
                        >
                            <div>
                                <div
                                    class="clinic-text-xs text-body-secondary text-uppercase fw-semibold"
                                >
                                    Padres registrados
                                </div>
                                <div
                                    class="clinic-text-page fw-bold clinic-tabular text-body mt-1"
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
                </div>

                <div class="col-12 col-sm-4">
                    <div
                        class="card clinic-glass-surface border-1 rounded-4 h-100"
                    >
                        <div
                            class="card-body d-flex align-items-center justify-content-between gap-3 py-3"
                        >
                            <div>
                                <div
                                    class="clinic-text-xs text-body-secondary text-uppercase fw-semibold"
                                >
                                    Hijos registrados
                                </div>
                                <div
                                    class="clinic-text-page fw-bold clinic-tabular text-body mt-1"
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
            </div>

            <!-- Filtros y búsqueda -->
            <div class="card clinic-glass-surface border-1 rounded-4">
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
            <div v-if="filteredRelatives.length > 0" class="row g-3">
                <div
                    v-for="item in filteredRelatives"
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
                        class="clinic-text-sm text-body-secondary mb-3"
                        style="max-width: 34rem"
                    >
                        {{
                            hasActiveFilter
                                ? 'Limpia los filtros para ver todos los miembros de tu grupo familiar.'
                                : 'Registra a tu padre, madre e hijos con sus datos personales para organizar tu historial y visualizar tu árbol genealógico.'
                        }}
                    </p>

                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <Button
                            v-if="hasActiveFilter"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="resetFilters"
                        >
                            Mostrar todos
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            class="d-inline-flex align-items-center gap-2"
                            @click="openRegisterSheet(null)"
                        >
                            <UserPlus :size="15" aria-hidden="true" />
                            <span>Registrar familiar</span>
                        </Button>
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
.relative-kpi-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    flex-shrink: 0;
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

@media (prefers-reduced-motion: reduce) {
    .relative-card {
        transition: none;
    }
}
</style>
