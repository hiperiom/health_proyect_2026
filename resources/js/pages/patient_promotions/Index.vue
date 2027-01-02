<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CalendarCheck2,
    FlaskConical,
    HeartPulse,
    Info,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    Star,
    Stethoscope,
    Tag,
    Trash,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MobileFiltersSheet from '@/components/MobileFiltersSheet.vue';
import PatientPromotionCard from '@/components/patient_dashboard/PatientPromotionCard.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Button } from '@/components/ui/button';
import { RichTextEditor } from '@/components/ui/rich-text';
import { isRichTextEmpty } from '@/lib/richText';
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
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard } from '@/routes';
import {
    destroy,
    index,
    store,
    toggleActive as toggleActiveRoute,
    update,
} from '@/routes/patient-promotions';
import { index as systemParametersIndex } from '@/routes/system-parameters';
import type {
    PatientDashboardPromotion,
    PatientPromotionCtaVariant,
    PatientPromotionIconKey,
    PatientPromotionRecord,
    PatientPromotionsPageProps,
} from '@/types';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Promociones y Ofertas', href: index().url },
        ],
    }),
});

const props = withDefaults(defineProps<PatientPromotionsPageProps>(), {
    availableIcons: () => [],
    availableModalities: () => [],
    availableCtaVariants: () => [],
});

const page = usePage<{
    features?: { patientPromotionsEnabled?: boolean };
    auth?: { accessibleModules?: string[] };
}>();

const isPatientPromotionsEnabled = computed<boolean>(
    () => page.props.features?.patientPromotionsEnabled !== false,
);

const canAccessSystemParameters = computed<boolean>(() =>
    (page.props.auth?.accessibleModules ?? []).includes('system-parameters'),
);

const ICON_MAP: Record<string, Component> = {
    'heart-pulse': HeartPulse,
    'flask-conical': FlaskConical,
    stethoscope: Stethoscope,
    video: Video,
    'calendar-check': CalendarCheck2,
    'shield-check': ShieldCheck,
    sparkles: Sparkles,
    tag: Tag,
};

function resolvePromotionIcon(icon: string): Component {
    return ICON_MAP[icon] ?? Tag;
}

const pagination = computed(() => {
    const source = props.items?.meta ?? props.items;

    return {
        current_page: Number(source?.current_page ?? 1),
        last_page: Number(source?.last_page ?? 1),
        total: Number(source?.total ?? props.items?.data?.length ?? 0),
        from: source?.from ?? null,
        to: source?.to ?? null,
    };
});

const pageNumbers = computed<number[]>(() => {
    const totalPages = pagination.value.last_page;
    const current = pagination.value.current_page;
    const delta = 2;
    const pages: number[] = [];

    for (
        let i = Math.max(1, current - delta);
        i <= Math.min(totalPages, current + delta);
        i++
    ) {
        pages.push(i);
    }

    return pages;
});

const sheetOpen = ref(Boolean(props.item));
const editingItem = ref<PatientPromotionRecord | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<PatientPromotionRecord | null>(null);
const isNavigating = ref(false);
const togglingId = ref<number | null>(null);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'text', widthClass: 'w-25' },
    { variant: 'two-line', widthClass: 'w-50' },
    { variant: 'badge', widthClass: 'w-25' },
    { variant: 'text', widthClass: 'w-25' },
    { variant: 'switch-label' },
    { variant: 'actions', align: 'right' },
];

const search = ref<string>(props.filters?.search ?? '');
const statusFilter = ref<string>(
    props.filters?.status &&
        ['active', 'inactive'].includes(props.filters.status)
        ? props.filters.status
        : 'all',
);
const modalityFilter = ref<string>(props.filters?.modality ?? 'all');

const activeFiltersCount = computed<number>(() => {
    let count = 0;
    if (statusFilter.value !== 'all') {
        count++;
    }
    if (modalityFilter.value !== 'all') {
        count++;
    }
    return count;
});

function resetMobileFilters(): void {
    statusFilter.value = 'all';
    modalityFilter.value = 'all';
}
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const form = useForm<{
    title: string;
    description: string;
    badge_label: string;
    icon: PatientPromotionIconKey;
    cta_label: string;
    cta_variant: PatientPromotionCtaVariant;
    appointment_modality: string;
    terms: string;
    starts_at: string;
    ends_at: string;
    display_order: number;
    is_featured: boolean;
    is_active: boolean;
}>({
    title: '',
    description: '',
    badge_label: '20% DCTO',
    icon: 'heart-pulse',
    cta_label: 'Aprovechar oferta',
    cta_variant: 'primary',
    appointment_modality: 'none',
    terms: '',
    starts_at: '',
    ends_at: '',
    display_order: 1,
    is_featured: false,
    is_active: true,
});

const livePreviewPromotion = computed<PatientDashboardPromotion>(() => ({
    id: editingItem.value?.id ?? 0,
    title: form.title.trim() || 'Chequeo Cardiológico Integral',
    description: form.description.trim() || 'Consulta + Electrocardiograma',
    badgeLabel: form.badge_label.trim() || '20% DCTO',
    icon: form.icon || 'heart-pulse',
    ctaLabel: form.cta_label.trim() || 'Aprovechar oferta',
    ctaVariant: form.cta_variant === 'outline' ? 'outline' : 'primary',
    appointmentModality:
        form.appointment_modality === 'none' || !form.appointment_modality
            ? null
            : form.appointment_modality,
    terms: isRichTextEmpty(form.terms) ? null : form.terms.trim(),
    startsAt: form.starts_at || null,
    endsAt: form.ends_at || null,
    isFeatured: form.is_featured,
}));

function buildQueryParams(pageNumber?: number): Record<string, string | number> {
    const query: Record<string, string | number> = {
        per_page: perPage.value,
    };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (statusFilter.value !== 'all') {
        query.status = statusFilter.value;
    }

    if (modalityFilter.value !== 'all') {
        query.modality = modalityFilter.value;
    }

    if (pageNumber && pageNumber > 1) {
        query.page = pageNumber;
    }

    return query;
}

function applyFilters(pageNumber = 1): void {
    router.get(index().url, buildQueryParams(pageNumber), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(search, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        applyFilters(1);
    }, 300);
});

watch([statusFilter, modalityFilter, perPage], () => {
    applyFilters(1);
});

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
});

function populateFormFromItem(item: PatientPromotionRecord): void {
    form.title = item.title;
    form.description = item.description;
    form.badge_label = item.badge_label;
    form.icon = item.icon;
    form.cta_label = item.cta_label;
    form.cta_variant = item.cta_variant;
    form.appointment_modality = item.appointment_modality ?? 'none';
    form.terms = item.terms ?? '';
    form.starts_at = item.starts_at ?? '';
    form.ends_at = item.ends_at ?? '';
    form.display_order = item.display_order;
    form.is_featured = item.is_featured;
    form.is_active = item.is_active;
    form.clearErrors();
}

watch(
    () => props.item,
    (nextItem) => {
        if (nextItem) {
            editingItem.value = nextItem;
            populateFormFromItem(nextItem);
            sheetOpen.value = true;
        }
    },
    { immediate: true },
);

function openCreateSheet(): void {
    editingItem.value = null;
    form.reset();
    form.clearErrors();
    form.badge_label = '20% DCTO';
    form.icon = 'heart-pulse';
    form.cta_label = 'Aprovechar oferta';
    form.cta_variant = 'primary';
    form.appointment_modality = 'none';
    form.display_order = (pagination.value.total || 0) + 1;
    form.is_featured = false;
    form.is_active = true;
    sheetOpen.value = true;
}

function openEditSheet(item: PatientPromotionRecord): void {
    editingItem.value = item;
    populateFormFromItem(item);
    sheetOpen.value = true;
}

function closeSheet(): void {
    sheetOpen.value = false;
    editingItem.value = null;
    form.reset();
    form.clearErrors();
}

function submitForm(): void {
    if (editingItem.value) {
        form.transform((data) => ({
            ...data,
            appointment_modality:
                data.appointment_modality === 'none'
                    ? null
                    : data.appointment_modality,
            starts_at: data.starts_at || null,
            ends_at: data.ends_at || null,
            terms: data.terms || null,
        })).patch(update({ item: editingItem.value.id }).url, {
            preserveScroll: true,
            onSuccess: () => closeSheet(),
        });

        return;
    }

    form.transform((data) => ({
        ...data,
        appointment_modality:
            data.appointment_modality === 'none'
                ? null
                : data.appointment_modality,
        starts_at: data.starts_at || null,
        ends_at: data.ends_at || null,
        terms: data.terms || null,
    })).post(store().url, {
        preserveScroll: true,
        onSuccess: () => closeSheet(),
    });
}

function toggleItemStatus(item: PatientPromotionRecord): void {
    router.patch(
        toggleActiveRoute({ item: item.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                togglingId.value = item.id;
            },
            onFinish: () => {
                togglingId.value = null;
            },
        },
    );
}

function confirmDelete(item: PatientPromotionRecord): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy({ item: itemToDelete.value.id }).url, {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
    });
}

function clearFilters(): void {
    search.value = '';
    statusFilter.value = 'all';
    modalityFilter.value = 'all';
    applyFilters(1);
}
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4 d-flex flex-column gap-4">
        <Head title="Promociones y Ofertas" />

        <!-- Cabecera del módulo -->
        <div
            class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-lg-between gap-3"
        >
            <Heading
                variant="page"
                title="Promociones y Ofertas"
                description="Administra las campañas preventivas y ofertas destacadas visibles en el Dashboard de Pacientes."
            />

            <div class="d-flex flex-wrap align-items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    :disabled="isNavigating"
                    aria-label="Recargar listado de promociones"
                    title="Recargar listado"
                    @click="applyFilters(pagination.current_page)"
                >
                    <RefreshCw
                        :size="16"
                        :class="{ 'promo-spin': isNavigating }"
                        aria-hidden="true"
                    />
                </Button>

                <Button
                    id="create-promotion-btn"
                    type="button"
                    class="d-inline-flex align-items-center gap-2"
                    @click="openCreateSheet"
                >
                    <Plus :size="16" aria-hidden="true" />
                    <span>Nueva promoción</span>
                </Button>
            </div>
        </div>

        <div
            v-if="!isPatientPromotionsEnabled"
            class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 rounded-4 mb-0"
            role="status"
        >
            <div class="d-flex align-items-start gap-2">
                <Info
                    :size="18"
                    class="flex-shrink-0 mt-1"
                    aria-hidden="true"
                />
                <div class="clinic-text-sm">
                    <strong class="d-block fw-semibold">
                        Promociones y Destacados está desactivado para los pacientes
                    </strong>
                    Las campañas que crees o edites aquí permanecerán guardadas,
                    pero no se mostrarán en el Dashboard de Pacientes ni en la
                    barra inferior móvil hasta reactivar la opción.
                </div>
            </div>

            <Link
                v-if="canAccessSystemParameters"
                :href="systemParametersIndex()"
                class="btn btn-sm btn-outline-warning text-dark border-warning-subtle d-inline-flex align-items-center gap-2 flex-shrink-0 fw-semibold"
            >
                <SlidersHorizontal :size="15" aria-hidden="true" />
                <span>Activar en Parámetros</span>
            </Link>
        </div>

        <!-- Barra de filtros -->
        <section class="card clinic-glass-surface rounded-4">
            <div class="card-body p-3">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-5 d-flex align-items-center gap-2">
                        <div class="position-relative flex-grow-1">
                            <Search
                                :size="15"
                                class="promo-search-icon text-body-secondary"
                                aria-hidden="true"
                            />
                            <input
                                id="patient-promotions-search"
                                v-model="search"
                                name="search"
                                type="search"
                                class="form-control promo-search-input clinic-text-sm"
                                placeholder="Buscar por título, descripción o etiqueta..."
                                aria-label="Buscar promociones"
                            />
                        </div>
                        <MobileFiltersSheet
                            title="Filtrar promociones"
                            :active-count="activeFiltersCount"
                            @reset="resetMobileFilters"
                        >
                            <div>
                                <label class="form-label clinic-text-xs mb-1" for="promo-mob-status">Estado</label>
                                <select
                                    id="promo-mob-status"
                                    v-model="statusFilter"
                                    class="form-select clinic-text-sm"
                                    aria-label="Filtrar por estado"
                                >
                                    <option value="all">Todos los estados</option>
                                    <option value="active">Activas</option>
                                    <option value="inactive">Inactivas</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label clinic-text-xs mb-1" for="promo-mob-modality">Modalidad</label>
                                <select
                                    id="promo-mob-modality"
                                    v-model="modalityFilter"
                                    class="form-select clinic-text-sm"
                                    aria-label="Filtrar por modalidad"
                                >
                                    <option value="all">Todas las modalidades</option>
                                    <option
                                        v-for="mod in props.availableModalities"
                                        :key="`mob-mod-${mod.value}`"
                                        :value="mod.value"
                                    >
                                        {{ mod.label }}
                                    </option>
                                    <option value="none">Sin modalidad</option>
                                </select>
                            </div>
                        </MobileFiltersSheet>
                    </div>

                    <div class="col-6 col-md-3 d-none d-md-block">
                        <select
                            id="patient-promotions-status-filter"
                            v-model="statusFilter"
                            name="status"
                            class="form-select clinic-text-sm"
                            aria-label="Filtrar por estado"
                        >
                            <option value="all">Todos los estados</option>
                            <option value="active">Activas</option>
                            <option value="inactive">Inactivas</option>
                        </select>
                    </div>

                    <div class="col-6 col-md-2 d-none d-md-block">
                        <select
                            id="patient-promotions-modality-filter"
                            v-model="modalityFilter"
                            name="modality"
                            class="form-select clinic-text-sm"
                            aria-label="Filtrar por modalidad"
                        >
                            <option value="all">Todas las modalidades</option>
                            <option
                                v-for="mod in props.availableModalities"
                                :key="mod.value"
                                :value="mod.value"
                            >
                                {{ mod.label }}
                            </option>
                            <option value="none">Sin modalidad</option>
                        </select>
                    </div>

                    <div class="col-12 col-md-2">
                        <select
                            id="patient-promotions-per-page"
                            v-model="perPage"
                            name="per_page"
                            class="form-select clinic-text-sm"
                            aria-label="Registros por página"
                        >
                            <option value="10">10 / pág.</option>
                            <option value="25">25 / pág.</option>
                            <option value="50">50 / pág.</option>
                            <option value="100">100 / pág.</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <!-- Tabla de promociones -->
        <section class="card clinic-glass-surface rounded-4 overflow-hidden">
            <div class="clinic-mobile-card-list d-md-none p-3" :aria-busy="isNavigating">
                <template v-if="isNavigating">
                    <div
                        v-for="idx in 4"
                        :key="`promo-mobile-skel-${idx}`"
                        class="clinic-mobile-record-card"
                        aria-hidden="true"
                    >
                        <div class="clinic-mobile-record-header">
                            <span class="clinic-skeleton" style="width: 60%; height: 1rem" />
                            <span class="clinic-skeleton" style="width: 4rem; height: 1.35rem; border-radius: 9999px" />
                        </div>
                        <span class="clinic-skeleton" style="width: 85%; height: 0.9rem" />
                    </div>
                </template>

                <div v-else-if="props.items.data.length === 0" class="clinic-mobile-record-empty">
                    <p class="fw-semibold text-body mb-1">No hay promociones que coincidan</p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Ajusta los filtros o crea una nueva oferta destacada para tus pacientes.
                    </p>
                </div>

                <article
                    v-for="promo in props.items.data"
                    v-else
                    :key="`promo-mobile-${promo.id}`"
                    class="clinic-mobile-record-card is-tappable"
                    tabindex="0"
                    @click="openEditSheet(promo)"
                    @keydown.enter.prevent="openEditSheet(promo)"
                >
                    <div class="clinic-mobile-record-header">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span class="promo-table-icon flex-shrink-0" aria-hidden="true">
                                <component :is="resolvePromotionIcon(promo.icon)" :size="17" />
                            </span>
                            <div class="min-w-0">
                                <div class="clinic-text-sm fw-semibold text-body text-break">
                                    {{ promo.title }}
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                    <span class="clinic-text-xs fw-semibold text-body-secondary clinic-tabular">
                                        #{{ promo.displayOrder }}
                                    </span>
                                    <span
                                        v-if="promo.isFeatured"
                                        class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle d-inline-flex align-items-center gap-1 clinic-text-xs"
                                    >
                                        <Star :size="11" aria-hidden="true" />
                                        <span>Destacada</span>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs flex-shrink-0">
                            {{ promo.badgeLabel }}
                        </span>
                    </div>

                    <div class="clinic-mobile-record-meta">
                        <div class="clinic-mobile-record-meta-item">
                            <span class="clinic-mobile-record-meta-label">CTA / Modalidad</span>
                            <span class="clinic-mobile-record-meta-value">
                                {{ promo.ctaLabel }} · {{ promo.modalityLabel ?? 'General' }}
                            </span>
                        </div>
                        <div class="clinic-mobile-record-meta-item">
                            <span class="clinic-mobile-record-meta-label">Vigencia</span>
                            <span class="clinic-mobile-record-meta-value clinic-tabular">
                                {{ promo.validityLabel }}
                            </span>
                        </div>
                    </div>

                    <div class="clinic-mobile-record-footer">
                        <div class="d-inline-flex align-items-center gap-2" @click.stop>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="promo.isActive"
                                :aria-label="`Cambiar estado de ${promo.title}`"
                                class="status-switch"
                                :data-state="promo.isActive ? 'checked' : 'unchecked'"
                                :disabled="togglingId === promo.id"
                                @click.stop="toggleItemStatus(promo)"
                            >
                                <span class="status-switch-thumb" />
                            </button>
                            <span class="clinic-text-xs text-body-secondary">
                                {{ promo.isActive ? 'Activa' : 'Inactiva' }}
                            </span>
                        </div>
                        <div class="clinic-mobile-record-actions">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                style="min-height: 2.75rem"
                                :aria-label="`Editar ${promo.title}`"
                                @click.stop="openEditSheet(promo)"
                            >
                                <Pencil :size="14" aria-hidden="true" />
                                <span>Editar</span>
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center"
                                style="min-width: 2.75rem; min-height: 2.75rem"
                                :aria-label="`Eliminar ${promo.title}`"
                                @click.stop="confirmDelete(promo)"
                            >
                                <Trash :size="15" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <div class="table-responsive d-none d-md-block">
                <table
                    class="table table-hover align-middle mb-0"
                    :aria-busy="isNavigating"
                >
                    <thead>
                        <tr class="clinic-text-xs text-body-secondary">
                            <th scope="col" class="ps-4">Orden</th>
                            <th scope="col">Promoción</th>
                            <th scope="col">Etiqueta</th>
                            <th scope="col">Modalidad / CTA</th>
                            <th scope="col">Vigencia</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="text-end pe-4">Acciones</th>
                        </tr>
                    </thead>

                    <TableSkeletonRows
                        v-if="isNavigating"
                        :columns="skeletonColumns"
                        :rows="6"
                        label="Cargando promociones..."
                    />

                    <tbody v-else-if="props.items.data.length > 0">
                        <tr
                            v-for="promo in props.items.data"
                            :key="promo.id"
                        >
                            <td class="ps-4 clinic-tabular">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <span class="fw-semibold text-body">
                                        #{{ promo.displayOrder }}
                                    </span>
                                    <span
                                        v-if="promo.isFeatured"
                                        class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle d-inline-flex align-items-center gap-1 clinic-text-xs"
                                        title="Promoción destacada"
                                    >
                                        <Star :size="11" aria-hidden="true" />
                                        <span>Destacada</span>
                                    </span>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span
                                        class="promo-table-icon"
                                        aria-hidden="true"
                                    >
                                        <component
                                            :is="resolvePromotionIcon(promo.icon)"
                                            :size="17"
                                        />
                                    </span>
                                    <div class="min-w-0">
                                        <div
                                            class="clinic-text-sm fw-semibold text-body text-truncate"
                                        >
                                            {{ promo.title }}
                                        </div>
                                        <div
                                            class="clinic-text-xs text-body-secondary text-truncate"
                                            style="max-width: 22rem"
                                        >
                                            {{ promo.description }}
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <span
                                    class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs"
                                >
                                    {{ promo.badgeLabel }}
                                </span>
                            </td>

                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <span
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        {{ promo.ctaLabel }}
                                        <span class="text-body-secondary">
                                            ({{
                                                promo.ctaVariant === 'outline'
                                                    ? 'Contorno'
                                                    : 'Principal'
                                            }})
                                        </span>
                                    </span>
                                    <span
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        {{
                                            promo.modalityLabel ??
                                            'Sin modalidad específica'
                                        }}
                                    </span>
                                </div>
                            </td>

                            <td class="clinic-text-xs text-body-secondary clinic-tabular">
                                <div>{{ promo.validityLabel }}</div>
                                <span
                                    v-if="promo.isActive && !promo.isCurrentlyVisible"
                                    class="badge rounded-pill bg-secondary-subtle text-body-secondary mt-1"
                                >
                                    Fuera de vigencia
                                </span>
                            </td>

                            <td>
                                <div class="d-inline-flex align-items-center gap-2">
                                    <button
                                        type="button"
                                        role="switch"
                                        :aria-checked="promo.isActive"
                                        :aria-label="`Cambiar estado de ${promo.title}`"
                                        class="status-switch"
                                        :data-state="
                                            promo.isActive
                                                ? 'checked'
                                                : 'unchecked'
                                        "
                                        :disabled="togglingId === promo.id"
                                        @click="toggleItemStatus(promo)"
                                    >
                                        <span class="status-switch-thumb" />
                                    </button>
                                    <span class="clinic-text-xs text-body-secondary">
                                        {{
                                            promo.isActive
                                                ? 'Activa'
                                                : 'Inactiva'
                                        }}
                                    </span>
                                </div>
                            </td>

                            <td class="text-end pe-4">
                                <div
                                    class="d-inline-flex align-items-center gap-1"
                                >
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Editar ${promo.title}`"
                                        title="Editar promoción"
                                        @click="openEditSheet(promo)"
                                    >
                                        <Pencil :size="15" aria-hidden="true" />
                                    </Button>

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="text-danger"
                                        :aria-label="`Eliminar ${promo.title}`"
                                        title="Eliminar promoción"
                                        @click="confirmDelete(promo)"
                                    >
                                        <Trash :size="15" aria-hidden="true" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>

                    <tbody v-else>
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <div
                                    class="d-flex flex-column align-items-center gap-2"
                                >
                                    <Tag
                                        :size="28"
                                        class="text-body-secondary opacity-75"
                                        aria-hidden="true"
                                    />
                                    <p
                                        class="clinic-text-base fw-semibold text-body mb-0"
                                    >
                                        No hay promociones que coincidan
                                    </p>
                                    <p
                                        class="clinic-text-sm text-body-secondary mb-2"
                                    >
                                        Ajusta los filtros o crea una nueva
                                        oferta destacada para tus pacientes.
                                    </p>
                                    <div class="d-flex gap-2">
                                        <Button
                                            v-if="
                                                search ||
                                                statusFilter !== 'all' ||
                                                modalityFilter !== 'all'
                                            "
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            @click="clearFilters"
                                        >
                                            Limpiar filtros
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            @click="openCreateSheet"
                                        >
                                            Nueva promoción
                                        </Button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginación -->
            <div
                v-if="pagination.total > 0"
                class="card-footer bg-transparent border-top border-secondary-subtle px-4 py-3 d-flex flex-column flex-sm-row align-items-center justify-content-between gap-2"
            >
                <span class="clinic-text-xs text-body-secondary clinic-tabular">
                    Mostrando {{ pagination.from ?? 0 }}–{{
                        pagination.to ?? 0
                    }}
                    de {{ pagination.total }} promociones
                </span>

                <nav
                    v-if="pagination.last_page > 1"
                    aria-label="Paginación de promociones"
                >
                    <ul class="pagination pagination-sm mb-0">
                        <li
                            class="page-item"
                            :class="{
                                disabled: pagination.current_page <= 1,
                            }"
                        >
                            <button
                                type="button"
                                class="page-link"
                                :disabled="pagination.current_page <= 1"
                                @click="
                                    applyFilters(pagination.current_page - 1)
                                "
                            >
                                Anterior
                            </button>
                        </li>
                        <li
                            v-for="pageNum in pageNumbers"
                            :key="pageNum"
                            class="page-item"
                            :class="{
                                active: pageNum === pagination.current_page,
                            }"
                        >
                            <button
                                type="button"
                                class="page-link clinic-tabular"
                                @click="applyFilters(pageNum)"
                            >
                                {{ pageNum }}
                            </button>
                        </li>
                        <li
                            class="page-item"
                            :class="{
                                disabled:
                                    pagination.current_page >=
                                    pagination.last_page,
                            }"
                        >
                            <button
                                type="button"
                                class="page-link"
                                :disabled="
                                    pagination.current_page >=
                                    pagination.last_page
                                "
                                @click="
                                    applyFilters(pagination.current_page + 1)
                                "
                            >
                                Siguiente
                            </button>
                        </li>
                    </ul>
                </nav>
            </div>
        </section>

        <!-- Sheet Crear / Editar Promoción -->
        <Sheet v-model:open="sheetOpen">
            <SheetContent side="right" class="p-0 promo-sheet-content">
                <form
                    class="d-flex flex-column h-100"
                    @submit.prevent="submitForm"
                >
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{
                                editingItem
                                    ? 'Editar promoción'
                                    : 'Nueva promoción'
                            }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            Configura la tarjeta que aparecerá en la columna de
                            Promociones y Destacados del paciente.
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <!-- Vista previa en vivo -->
                        <div
                            class="rounded-4 border border-secondary-subtle clinic-glass-subtle p-3"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase mb-2"
                            >
                                Vista previa en Dashboard
                            </div>
                            <PatientPromotionCard
                                :promotion="livePreviewPromotion"
                                :preview-mode="true"
                            />
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-7">
                                <label
                                    for="promo-title"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Título *
                                </label>
                                <input
                                    id="promo-title"
                                    v-model="form.title"
                                    type="text"
                                    class="form-control"
                                    maxlength="150"
                                    required
                                    placeholder="Ej. Chequeo Cardiológico Integral"
                                />
                                <InputError :message="form.errors.title" />
                            </div>

                            <div class="col-12 col-sm-5">
                                <label
                                    for="promo-badge"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Etiqueta *
                                </label>
                                <input
                                    id="promo-badge"
                                    v-model="form.badge_label"
                                    type="text"
                                    class="form-control"
                                    maxlength="40"
                                    required
                                    placeholder="Ej. 20% DCTO"
                                />
                                <InputError
                                    :message="form.errors.badge_label"
                                />
                            </div>
                        </div>

                        <div>
                            <label
                                for="promo-description"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Descripción corta *
                            </label>
                            <input
                                id="promo-description"
                                v-model="form.description"
                                type="text"
                                class="form-control"
                                maxlength="300"
                                required
                                placeholder="Ej. Consulta + Electrocardiograma"
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="promo-icon"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Icono *
                                </label>
                                <select
                                    id="promo-icon"
                                    v-model="form.icon"
                                    class="form-select"
                                    required
                                >
                                    <option
                                        v-for="opt in props.availableIcons"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                                <InputError :message="form.errors.icon" />
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="promo-modality"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Modalidad asociada
                                </label>
                                <select
                                    id="promo-modality"
                                    v-model="form.appointment_modality"
                                    class="form-select"
                                >
                                    <option value="none">
                                        Sin modalidad específica
                                    </option>
                                    <option
                                        v-for="mod in props.availableModalities"
                                        :key="mod.value"
                                        :value="mod.value"
                                    >
                                        {{ mod.label }}
                                    </option>
                                </select>
                                <InputError
                                    :message="form.errors.appointment_modality"
                                />
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="promo-cta-label"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Texto del botón CTA *
                                </label>
                                <input
                                    id="promo-cta-label"
                                    v-model="form.cta_label"
                                    type="text"
                                    class="form-control"
                                    maxlength="60"
                                    required
                                    placeholder="Ej. Aprovechar oferta"
                                />
                                <InputError :message="form.errors.cta_label" />
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="promo-cta-variant"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Estilo del botón *
                                </label>
                                <select
                                    id="promo-cta-variant"
                                    v-model="form.cta_variant"
                                    class="form-select"
                                    required
                                >
                                    <option
                                        v-for="variant in props.availableCtaVariants"
                                        :key="variant.value"
                                        :value="variant.value"
                                    >
                                        {{ variant.label }}
                                    </option>
                                </select>
                                <InputError
                                    :message="form.errors.cta_variant"
                                />
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-4">
                                <label
                                    for="promo-starts-at"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Vigente desde
                                </label>
                                <input
                                    id="promo-starts-at"
                                    v-model="form.starts_at"
                                    type="date"
                                    class="form-control"
                                />
                                <InputError :message="form.errors.starts_at" />
                            </div>

                            <div class="col-12 col-sm-4">
                                <label
                                    for="promo-ends-at"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Vigente hasta
                                </label>
                                <input
                                    id="promo-ends-at"
                                    v-model="form.ends_at"
                                    type="date"
                                    class="form-control"
                                />
                                <InputError :message="form.errors.ends_at" />
                            </div>

                            <div class="col-12 col-sm-4">
                                <label
                                    for="promo-display-order"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Orden *
                                </label>
                                <input
                                    id="promo-display-order"
                                    v-model.number="form.display_order"
                                    type="number"
                                    min="0"
                                    max="9999"
                                    class="form-control clinic-tabular"
                                    required
                                />
                                <InputError
                                    :message="form.errors.display_order"
                                />
                            </div>
                        </div>

                        <div>
                            <label
                                for="promo-terms"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Condiciones y detalles (mostrados al paciente)
                            </label>
                            <RichTextEditor
                                id="promo-terms"
                                name="terms"
                                v-model="form.terms"
                                min-height="104px"
                                :invalid="Boolean(form.errors.terms)"
                                placeholder="Detalles médicos, requisitos de ayuno o sedes participantes..."
                            />
                            <InputError :message="form.errors.terms" />
                        </div>

                        <div class="d-flex flex-wrap gap-4 pt-1">
                            <div class="form-check form-switch">
                                <input
                                    id="promo-is-featured"
                                    v-model="form.is_featured"
                                    type="checkbox"
                                    class="form-check-input"
                                />
                                <label
                                    for="promo-is-featured"
                                    class="form-check-label clinic-text-sm"
                                >
                                    Priorizar como destacada
                                </label>
                            </div>

                            <div class="form-check form-switch">
                                <input
                                    id="promo-is-active"
                                    v-model="form.is_active"
                                    type="checkbox"
                                    class="form-check-input"
                                />
                                <label
                                    for="promo-is-active"
                                    class="form-check-label clinic-text-sm"
                                >
                                    Promoción activa
                                </label>
                            </div>
                        </div>
                    </div>

                    <SheetFooter
                        class="p-4 border-top border-secondary-subtle d-flex flex-row justify-content-end gap-2"
                    >
                        <SheetClose as-child>
                            <Button
                                type="button"
                                variant="outline"
                                @click="closeSheet"
                            >
                                Cancelar
                            </Button>
                        </SheetClose>

                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Guardando...'
                                    : editingItem
                                      ? 'Guardar cambios'
                                      : 'Crear promoción'
                            }}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>

        <!-- Dialog Confirmar Eliminación -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar promoción</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de eliminar
                        <strong class="text-body">{{
                            itemToDelete?.title
                        }}</strong
                        >? Dejará de mostrarse en el Dashboard de Pacientes.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="d-flex justify-content-end gap-2 mt-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="deleteItem"
                    >
                        Sí, eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.promo-search-icon {
    position: absolute;
    top: 50%;
    left: 0.8rem;
    transform: translateY(-50%);
    pointer-events: none;
}

.promo-search-input {
    padding-left: 2.25rem;
}

.promo-table-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.promo-spin {
    animation: promoSpin 0.85s linear infinite;
}

@keyframes promoSpin {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

:global(.promo-sheet-content) {
    max-width: 34rem;
    width: 100%;
}

@media (prefers-reduced-motion: reduce) {
    .promo-spin {
        animation: none;
    }
}
</style>
