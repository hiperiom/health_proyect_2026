<script setup lang="ts">
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Calendar,
    ClipboardList,
    FileText,
    Globe,
    History,
    Mail,
    Paperclip,
    Phone,
    RefreshCw,
    ShieldCheck,
    Stethoscope,
    User,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppointmentStatusBadge from '@/components/appointments/AppointmentStatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { resolveAppointmentStatusIcon } from '@/lib/appointmentStatus';
import { details as bookingDetailsRoute } from '@/routes/assistance-dashboard/bookings';
import type {
    AssistanceBookingBadgeTone,
    AssistanceBookingDetailPayload,
    AssistanceBookingItem,
} from '@/types/assistance_dashboard';

const props = withDefaults(
    defineProps<{
        open: boolean;
        booking: AssistanceBookingItem | null;
        initialTab?: 'details' | 'audit';
        canViewAudit?: boolean;
        detailsUrlResolver?: (bookingId: number) => string;
    }>(),
    {
        initialTab: 'details',
        canViewAudit: false,
        detailsUrlResolver: undefined,
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

type AuditCategoryFilter = 'all' | 'lifecycle' | 'queue' | 'access' | 'security';

const isLoading = ref(false);
const loadError = ref<string | null>(null);
const detailData = ref<AssistanceBookingDetailPayload | null>(null);
const patientImgFailed = ref(false);
const doctorImgFailed = ref(false);
const showAuditUi = computed<boolean>(
    () => props.canViewAudit && (detailData.value?.canViewAudit ?? true),
);

const activeTab = ref<'details' | 'audit'>(
    props.canViewAudit ? props.initialTab : 'details',
);
const auditFilter = ref<AuditCategoryFilter>('all');

const auditCategoryTabs: Array<{ key: AuditCategoryFilter; label: string }> = [
    { key: 'all', label: 'Todos' },
    { key: 'lifecycle', label: 'Flujo' },
    { key: 'queue', label: 'Cola' },
    { key: 'access', label: 'Consultas' },
    { key: 'security', label: 'Seguridad' },
];

const auditCategoryCounts = computed<Record<AuditCategoryFilter, number>>(() => {
    const entries = detailData.value?.statusHistories ?? [];
    const counts: Record<AuditCategoryFilter, number> = {
        all: entries.length,
        lifecycle: 0,
        queue: 0,
        access: 0,
        security: 0,
    };

    for (const entry of entries) {
        if (entry.actionCategory === 'lifecycle') {
            counts.lifecycle++;
        } else if (entry.actionCategory === 'queue') {
            counts.queue++;
        } else if (entry.actionCategory === 'access') {
            counts.access++;
        } else if (entry.actionCategory === 'security') {
            counts.security++;
        }
    }

    return counts;
});

const filteredAuditEntries = computed(() => {
    const entries = detailData.value?.statusHistories ?? [];

    if (auditFilter.value === 'all') {
        return entries;
    }

    return entries.filter((entry) => entry.actionCategory === auditFilter.value);
});

function getInitials(name: string): string {
    const parts = name
        .replace(/^(?:dr\.?|dra\.?|lic\.?|bioan\.?)\s+/i, '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
}

function badgeClass(tone: AssistanceBookingBadgeTone): string {
    switch (tone) {
        case 'primary':
            return 'assist-detail-badge--primary';
        case 'warning':
            return 'assist-detail-badge--warning';
        case 'success':
            return 'assist-detail-badge--success';
        case 'danger':
            return 'assist-detail-badge--danger';
        default:
            return 'assist-detail-badge--neutral';
    }
}

async function fetchDetails(bookingId: number): Promise<void> {
    isLoading.value = true;
    loadError.value = null;
    detailData.value = null;
    patientImgFailed.value = false;
    doctorImgFailed.value = false;

    try {
        const targetUrl = props.detailsUrlResolver
            ? props.detailsUrlResolver(bookingId)
            : bookingDetailsRoute.url({ booking: bookingId });

        const response = await fetch(targetUrl, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error(
                'No se pudieron cargar los datos completos de la solicitud.',
            );
        }

        detailData.value =
            (await response.json()) as AssistanceBookingDetailPayload;
    } catch (error) {
        loadError.value =
            error instanceof Error
                ? error.message
                : 'Ocurrió un error al consultar la solicitud.';
    } finally {
        isLoading.value = false;
    }
}

watch(
    () => [props.open, props.booking?.id, props.initialTab, props.canViewAudit] as const,
    ([isOpen, bookingId, nextTab, canAudit], prev) => {
        if (!canAudit && activeTab.value === 'audit') {
            activeTab.value = 'details';
        }

        if (isOpen) {
            const justOpened = !prev?.[0];
            const changedTab = prev?.[2] !== nextTab;
            if (justOpened || changedTab) {
                activeTab.value = canAudit ? nextTab : 'details';
                auditFilter.value = 'all';
            }

            if (typeof bookingId === 'number' && (justOpened || prev?.[1] !== bookingId)) {
                void fetchDetails(bookingId);
            }
        }
    },
);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="assist-detail-sheet">
            <SheetHeader class="assist-detail-header">
                <SheetTitle class="clinic-text-title">
                    Detalle de solicitud
                </SheetTitle>
                <SheetDescription class="clinic-text-xs">
                    {{
                        showAuditUi
                            ? 'Información completa de la cita, motivo de consulta, documentos y auditoría.'
                            : 'Información completa de la cita, motivo de consulta y documentos adjuntos.'
                    }}
                </SheetDescription>

                <div
                    role="tablist"
                    aria-label="Secciones del detalle de solicitud"
                    class="assist-detail-tabs"
                >
                    <button
                        id="assist-tab-details"
                        type="button"
                        role="tab"
                        class="assist-detail-tab clinic-text-xs"
                        :class="{ 'is-active': activeTab === 'details' }"
                        :aria-selected="activeTab === 'details'"
                        aria-controls="assist-panel-details"
                        @click="activeTab = 'details'"
                    >
                        <FileText :size="14" aria-hidden="true" />
                        <span>Detalles</span>
                    </button>
                    <button
                        v-if="showAuditUi"
                        id="assist-tab-audit"
                        type="button"
                        role="tab"
                        class="assist-detail-tab clinic-text-xs"
                        :class="{ 'is-active': activeTab === 'audit' }"
                        :aria-selected="activeTab === 'audit'"
                        aria-controls="assist-panel-audit"
                        @click="activeTab = 'audit'"
                    >
                        <History :size="14" aria-hidden="true" />
                        <span>Auditoría</span>
                        <span
                            v-if="detailData"
                            class="assist-detail-tab-count clinic-tabular"
                        >
                            {{ detailData.statusHistories.length }}
                        </span>
                    </button>
                </div>
            </SheetHeader>

            <div class="assist-detail-scroll">
                <!-- Estado de carga -->
                <div
                    v-if="isLoading"
                    class="assist-detail-skeleton"
                    aria-hidden="true"
                >
                    <span class="clinic-skeleton assist-dskel-hero"></span>
                    <span class="clinic-skeleton assist-dskel-block"></span>
                    <span class="clinic-skeleton assist-dskel-block"></span>
                    <span class="clinic-skeleton assist-dskel-block-lg"></span>
                </div>

                <!-- Estado de error -->
                <div
                    v-else-if="loadError"
                    role="alert"
                    class="assist-detail-error clinic-text-sm"
                >
                    <AlertCircle :size="18" aria-hidden="true" />
                    <div class="assist-detail-error-body">
                        <p class="mb-0 fw-semibold">
                            Error al cargar la solicitud
                        </p>
                        <p class="mb-0 clinic-text-xs">{{ loadError }}</p>
                    </div>
                    <Button
                        v-if="booking"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="fetchDetails(booking.id)"
                    >
                        <RefreshCw :size="14" aria-hidden="true" />
                        <span>Reintentar</span>
                    </Button>
                </div>

                <!-- Contenido -->
                <div
                    v-else-if="detailData && activeTab === 'details'"
                    id="assist-panel-details"
                    role="tabpanel"
                    aria-labelledby="assist-tab-details"
                    class="assist-detail-sections"
                >
                    <!-- Resumen principal -->
                    <section class="assist-detail-hero">
                        <div class="assist-detail-hero-top">
                            <span
                                class="assist-detail-code clinic-text-sm clinic-tabular"
                            >
                                {{ detailData.code }}
                            </span>
                            <AppointmentStatusBadge
                                :label="detailData.statusLabel"
                                :status="detailData.status"
                                :tone="detailData.statusBadge.tone"
                            />
                        </div>
                        <div class="assist-detail-hero-meta clinic-text-xs">
                            <span class="assist-inline-meta">
                                <Calendar :size="14" aria-hidden="true" />
                                <span>
                                    {{
                                        detailData.appointmentDateFormatted ||
                                        detailData.appointmentDate ||
                                        'Fecha por definir'
                                    }}
                                    · {{ detailData.formattedTime }}
                                </span>
                            </span>
                            <span class="assist-detail-chip">
                                {{ detailData.modalityLabel }}
                            </span>
                        </div>
                    </section>

                    <!-- Paciente -->
                    <section class="assist-detail-section">
                        <h3 class="assist-detail-section-title clinic-text-xs">
                            <User :size="14" aria-hidden="true" />
                            <span>Paciente</span>
                        </h3>

                        <div class="assist-detail-person">
                            <div class="assist-detail-avatar">
                                <img
                                    v-if="
                                        detailData.patientPhotoUrl &&
                                        !patientImgFailed
                                    "
                                    :src="detailData.patientPhotoUrl"
                                    :alt="`Foto de ${detailData.patientName}`"
                                    class="assist-detail-avatar-img"
                                    @error="patientImgFailed = true"
                                />
                                <span
                                    v-else
                                    class="assist-detail-avatar-fallback clinic-text-xs"
                                    aria-hidden="true"
                                >
                                    {{ getInitials(detailData.patientName) }}
                                </span>
                            </div>
                            <div class="assist-detail-person-body">
                                <p class="assist-detail-person-name clinic-text-sm mb-0">
                                    {{ detailData.patientName }}
                                </p>
                                <p class="assist-detail-muted clinic-text-xs clinic-tabular mb-0">
                                    {{ detailData.documentId }}
                                    <template v-if="detailData.patientGender">
                                        · {{ detailData.patientGender }}
                                    </template>
                                </p>
                            </div>
                        </div>

                        <dl class="assist-detail-kv clinic-text-xs mb-0">
                            <div v-if="detailData.patientPhone" class="assist-kv-row">
                                <dt>
                                    <Phone :size="13" aria-hidden="true" />
                                    <span>Teléfono</span>
                                </dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.patientPhone }}
                                </dd>
                            </div>
                            <div v-if="detailData.patientEmail" class="assist-kv-row">
                                <dt>
                                    <Mail :size="13" aria-hidden="true" />
                                    <span>Correo</span>
                                </dt>
                                <dd>{{ detailData.patientEmail }}</dd>
                            </div>
                            <div v-if="detailData.bookedByName" class="assist-kv-row">
                                <dt>Agendada por</dt>
                                <dd>{{ detailData.bookedByName }}</dd>
                            </div>
                            <div v-if="detailData.createdAtFormatted" class="assist-kv-row">
                                <dt>Registrada</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.createdAtFormatted }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <!-- Atención y Sede -->
                    <section class="assist-detail-section">
                        <h3 class="assist-detail-section-title clinic-text-xs">
                            <Stethoscope :size="14" aria-hidden="true" />
                            <span>Atención y sede</span>
                        </h3>

                        <div class="assist-detail-person">
                            <div class="assist-detail-avatar assist-detail-avatar--sm">
                                <img
                                    v-if="
                                        detailData.doctorPhotoUrl &&
                                        !doctorImgFailed
                                    "
                                    :src="detailData.doctorPhotoUrl"
                                    :alt="`Foto de ${detailData.doctorName}`"
                                    class="assist-detail-avatar-img"
                                    @error="doctorImgFailed = true"
                                />
                                <span
                                    v-else
                                    class="assist-detail-avatar-fallback assist-detail-avatar-fallback--doctor clinic-text-xs"
                                    aria-hidden="true"
                                >
                                    {{ getInitials(detailData.doctorName) }}
                                </span>
                            </div>
                            <div class="assist-detail-person-body">
                                <p class="assist-detail-person-name clinic-text-sm mb-0">
                                    {{ detailData.doctorName }}
                                </p>
                                <p class="assist-detail-muted clinic-text-xs mb-0">
                                    {{ detailData.specialtyName }}
                                </p>
                            </div>
                        </div>

                        <dl class="assist-detail-kv clinic-text-xs mb-0">
                            <div class="assist-kv-row">
                                <dt>
                                    <Building2 :size="13" aria-hidden="true" />
                                    <span>Centro</span>
                                </dt>
                                <dd>
                                    {{
                                        detailData.healthCenterName ||
                                        'No asignado'
                                    }}
                                </dd>
                            </div>
                            <div class="assist-kv-row">
                                <dt>Sucursal</dt>
                                <dd>
                                    {{ detailData.branchName || 'No asignada' }}
                                </dd>
                            </div>
                            <div class="assist-kv-row">
                                <dt>Consultorio</dt>
                                <dd>{{ detailData.roomLabel }}</dd>
                            </div>
                            <div class="assist-kv-row">
                                <dt>Turno</dt>
                                <dd class="clinic-tabular">
                                    {{
                                        detailData.arrivalOrder !== null
                                            ? `Turno #${detailData.arrivalOrder}`
                                            : 'Turno —'
                                    }}
                                    <template
                                        v-if="detailData.queueNumber !== null"
                                    >
                                        · Cupo #{{ detailData.queueNumber }}
                                    </template>
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <!-- Motivo de consulta y cobertura -->
                    <section class="assist-detail-section">
                        <h3 class="assist-detail-section-title clinic-text-xs">
                            <FileText :size="14" aria-hidden="true" />
                            <span>Motivo y cobertura</span>
                        </h3>

                        <div class="assist-detail-reason-box">
                            <span class="assist-detail-muted clinic-text-xs">
                                Motivo de consulta
                            </span>
                            <p class="clinic-text-sm mb-0">
                                {{
                                    detailData.consultationReason ||
                                    'No registrado'
                                }}
                            </p>
                        </div>

                        <div
                            v-if="detailData.referralNotes"
                            class="assist-detail-reason-box"
                        >
                            <span class="assist-detail-muted clinic-text-xs">
                                Notas de referencia
                            </span>
                            <p class="clinic-text-sm mb-0">
                                {{ detailData.referralNotes }}
                            </p>
                        </div>

                        <div
                            v-if="detailData.labExams.length > 0"
                            class="assist-detail-subblock"
                        >
                            <span class="assist-detail-muted clinic-text-xs">
                                <ClipboardList :size="13" aria-hidden="true" />
                                Exámenes previos indicados
                            </span>
                            <ul class="assist-detail-list clinic-text-xs mb-0">
                                <li
                                    v-for="(exam, idx) in detailData.labExams"
                                    :key="`exam-${idx}`"
                                >
                                    {{ exam }}
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="detailData.attachedDocuments.length > 0"
                            class="assist-detail-subblock"
                        >
                            <span class="assist-detail-muted clinic-text-xs">
                                <Paperclip :size="13" aria-hidden="true" />
                                Documentos adjuntos ({{
                                    detailData.attachedDocuments.length
                                }})
                            </span>
                            <ul class="assist-detail-list clinic-text-xs mb-0">
                                <li
                                    v-for="doc in detailData.attachedDocuments"
                                    :key="doc.id"
                                >
                                    {{ doc.description || doc.originalName }}
                                </li>
                            </ul>
                        </div>
                    </section>

                    <!-- Auditoría e historial -->
                    <section class="assist-detail-section">
                        <h3 class="assist-detail-section-title clinic-text-xs">
                            <History :size="14" aria-hidden="true" />
                            <span>Auditoría e historial</span>
                        </h3>

                        <dl class="assist-detail-kv clinic-text-xs mb-0">
                            <div
                                v-if="detailData.confirmedAtFormatted"
                                class="assist-kv-row"
                            >
                                <dt>Confirmada</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.confirmedAtFormatted }}
                                    <template v-if="detailData.confirmedByName">
                                        · {{ detailData.confirmedByName }}
                                    </template>
                                </dd>
                            </div>
                            <div
                                v-if="detailData.checkedInAtFormatted"
                                class="assist-kv-row"
                            >
                                <dt>Chequeada</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.checkedInAtFormatted }}
                                    <template v-if="detailData.checkedInByName">
                                        · {{ detailData.checkedInByName }}
                                    </template>
                                </dd>
                            </div>
                            <div
                                v-if="detailData.calledAtFormatted"
                                class="assist-kv-row"
                            >
                                <dt>Último llamado</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.calledAtFormatted }}
                                    <template v-if="detailData.calledByName">
                                        · {{ detailData.calledByName }}
                                    </template>
                                    <span
                                        v-if="detailData.callCount > 0"
                                        class="assist-detail-count-badge"
                                    >
                                        ×{{ detailData.callCount }}
                                    </span>
                                </dd>
                            </div>
                            <div
                                v-if="detailData.deferredAtFormatted"
                                class="assist-kv-row"
                            >
                                <dt>Rezagado</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.deferredAtFormatted }}
                                    <template v-if="detailData.deferredByName">
                                        · {{ detailData.deferredByName }}
                                    </template>
                                    <span
                                        v-if="detailData.deferredCount > 0"
                                        class="assist-detail-count-badge is-warning"
                                    >
                                        ×{{ detailData.deferredCount }}
                                    </span>
                                </dd>
                            </div>
                            <div
                                v-if="detailData.rescheduledAtFormatted"
                                class="assist-kv-row"
                            >
                                <dt>Reprogramada</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.rescheduledAtFormatted }}
                                    <template v-if="detailData.rescheduledByName">
                                        · {{ detailData.rescheduledByName }}
                                    </template>
                                </dd>
                            </div>
                            <div
                                v-if="detailData.cancelledAtFormatted"
                                class="assist-kv-row"
                            >
                                <dt>Cancelada</dt>
                                <dd class="clinic-tabular">
                                    {{ detailData.cancelledAtFormatted }}
                                    <template v-if="detailData.cancelledByName">
                                        · {{ detailData.cancelledByName }}
                                    </template>
                                </dd>
                            </div>
                        </dl>

                        <div
                            v-if="detailData.cancellationReason"
                            class="assist-detail-cancel-box clinic-text-xs"
                        >
                            <strong>Motivo de cancelación:</strong>
                            {{ detailData.cancellationReason }}
                        </div>

                        <button
                            v-if="showAuditUi"
                            type="button"
                            class="assist-detail-audit-link clinic-text-xs"
                            @click="activeTab = 'audit'"
                        >
                            <History :size="14" aria-hidden="true" />
                            <span>
                                Ver bitácora completa ({{
                                    detailData.statusHistories.length
                                }})
                            </span>
                            <ArrowRight :size="13" aria-hidden="true" />
                        </button>
                    </section>
                </div>

                <!-- Tab Auditoría -->
                <div
                    v-else-if="detailData && showAuditUi && activeTab === 'audit'"
                    id="assist-panel-audit"
                    role="tabpanel"
                    aria-labelledby="assist-tab-audit"
                    class="assist-audit-panel"
                >
                    <div
                        class="assist-audit-filters"
                        role="group"
                        aria-label="Filtrar eventos de auditoría por categoría"
                    >
                        <button
                            v-for="cat in auditCategoryTabs"
                            :key="cat.key"
                            type="button"
                            class="assist-audit-chip clinic-text-xs"
                            :class="{ 'is-active': auditFilter === cat.key }"
                            :aria-pressed="auditFilter === cat.key"
                            @click="auditFilter = cat.key"
                        >
                            <span>{{ cat.label }}</span>
                            <span class="assist-audit-chip-count clinic-tabular">
                                {{ auditCategoryCounts[cat.key] }}
                            </span>
                        </button>
                    </div>

                    <ol
                        v-if="filteredAuditEntries.length > 0"
                        class="assist-history-list list-unstyled mb-0"
                    >
                        <li
                            v-for="entry in filteredAuditEntries"
                            :key="entry.id"
                            class="assist-history-item clinic-text-xs"
                        >
                            <div class="assist-history-head">
                                <span
                                    class="assist-detail-badge clinic-text-xs"
                                    :class="badgeClass(entry.eventTone)"
                                >
                                    {{ entry.eventLabel }}
                                </span>
                                <span
                                    v-if="entry.createdAtFormatted"
                                    class="assist-detail-muted clinic-tabular"
                                >
                                    {{ entry.createdAtFormatted }}
                                </span>
                            </div>

                            <div
                                v-if="
                                    entry.fromStatusLabel &&
                                    entry.fromStatusLabel !== entry.toStatusLabel
                                "
                                class="assist-audit-transition"
                            >
                                <span class="assist-audit-status-chip">
                                    <component
                                        :is="
                                            resolveAppointmentStatusIcon(
                                                null,
                                                entry.fromStatusLabel,
                                            )
                                        "
                                        :size="12"
                                        aria-hidden="true"
                                    />
                                    <span>{{ entry.fromStatusLabel }}</span>
                                </span>
                                <ArrowRight :size="12" aria-hidden="true" />
                                <span
                                    class="assist-audit-status-chip fw-semibold"
                                >
                                    <component
                                        :is="
                                            resolveAppointmentStatusIcon(
                                                null,
                                                entry.toStatusLabel,
                                            )
                                        "
                                        :size="12"
                                        aria-hidden="true"
                                    />
                                    <span>{{ entry.toStatusLabel }}</span>
                                </span>
                            </div>

                            <ul
                                v-if="entry.changes.length > 0"
                                class="assist-audit-diffs list-unstyled mb-0"
                            >
                                <li
                                    v-for="change in entry.changes"
                                    :key="`${entry.id}-${change.field}`"
                                    class="assist-audit-diff-row"
                                >
                                    <span class="assist-audit-diff-label">
                                        {{ change.label }}:
                                    </span>
                                    <span class="assist-audit-diff-before">
                                        {{ change.before ?? '—' }}
                                    </span>
                                    <ArrowRight :size="11" aria-hidden="true" />
                                    <span class="assist-audit-diff-after">
                                        {{ change.after ?? '—' }}
                                    </span>
                                </li>
                            </ul>

                            <p
                                v-if="entry.notes"
                                class="assist-history-notes mb-0"
                            >
                                {{ entry.notes }}
                            </p>

                            <div class="assist-audit-meta">
                                <span class="assist-audit-actor">
                                    {{ entry.changedByName }}
                                </span>
                                <span
                                    v-if="entry.changedByRoleLabel"
                                    class="assist-audit-tag"
                                >
                                    {{ entry.changedByRoleLabel }}
                                </span>
                                <span class="assist-audit-tag">
                                    {{ entry.sourceLabel }}
                                </span>
                                <span
                                    v-if="entry.ipAddress"
                                    class="assist-audit-ip clinic-tabular"
                                >
                                    <Globe :size="11" aria-hidden="true" />
                                    <span>{{ entry.ipAddress }}</span>
                                </span>
                            </div>
                        </li>
                    </ol>
                    <p
                        v-else
                        class="assist-detail-muted clinic-text-xs mb-0"
                    >
                        No hay eventos de auditoría en esta categoría.
                    </p>
                </div>
            </div>

            <SheetFooter class="assist-detail-footer">
                <SheetClose as-child>
                    <Button
                        type="button"
                        variant="outline"
                        class="assist-detail-close-btn"
                    >
                        Cerrar
                    </Button>
                </SheetClose>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.assist-detail-sheet {
    display: flex;
    flex-direction: column;
    max-width: 32rem;
    width: 100%;
    padding: 0;
}

.assist-detail-header {
    padding: 1.25rem 1.375rem 0.875rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.assist-detail-scroll {
    flex: 1 1 0%;
    overflow-y: auto;
    padding: 1.125rem 1.375rem;
}

.assist-detail-footer {
    padding: 0.875rem 1.375rem;
    border-top: 1px solid var(--bs-border-color);
    display: flex;
    justify-content: flex-end;
}

.assist-detail-close-btn {
    min-height: 2.5rem;
}

.assist-detail-sections {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.assist-detail-hero {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.875rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
}

.assist-detail-hero-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.assist-detail-code {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.assist-detail-hero-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    color: var(--bs-secondary-color);
}

.assist-detail-chip {
    display: inline-flex;
    align-items: center;
    padding: 0.1rem 0.55rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.assist-detail-badge {
    display: inline-flex;
    align-items: center;
    border-radius: 9999px;
    border: 1px solid transparent;
    padding: 0.125rem 0.6rem;
    font-weight: 600;
    white-space: nowrap;
}

.assist-detail-badge--primary {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-detail-badge--warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-detail-badge--success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.assist-detail-badge--danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-detail-badge--neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.assist-detail-section {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 0.875rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
}

.assist-detail-section-title {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    margin-bottom: 0;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--bs-primary-text-emphasis);
}

.assist-detail-person {
    display: flex;
    align-items: center;
    gap: 0.7rem;
}

.assist-detail-avatar {
    display: inline-flex;
    flex-shrink: 0;
    width: 2.5rem;
    height: 2.5rem;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
}

.assist-detail-avatar--sm {
    width: 2rem;
    height: 2rem;
}

.assist-detail-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.assist-detail-avatar-fallback {
    display: inline-flex;
    width: 100%;
    height: 100%;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-detail-avatar-fallback--doctor {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-emphasis-color);
}

.assist-detail-person-body {
    min-width: 0;
    flex: 1 1 0%;
}

.assist-detail-person-name {
    font-weight: 600;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.assist-detail-muted {
    color: var(--bs-secondary-color);
}

.assist-detail-kv {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.assist-kv-row {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.75rem;
}

.assist-kv-row dt {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    flex-shrink: 0;
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.assist-kv-row dd {
    margin: 0;
    text-align: right;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.assist-detail-reason-box {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.65rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
}

.assist-detail-cancel-box {
    padding: 0.65rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-detail-subblock {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.assist-detail-list {
    padding-left: 1.15rem;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    color: var(--bs-body-color);
}

.assist-history-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding-top: 0.35rem;
    border-top: 1px solid var(--bs-border-color);
}

.assist-history-item {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    padding: 0.5rem 0.65rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
}

.assist-history-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.35rem;
    color: var(--bs-emphasis-color);
}

.assist-history-notes {
    color: var(--bs-body-color);
}

.assist-detail-error {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-detail-error-body {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}

.assist-detail-skeleton {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.assist-detail-count-badge {
    display: inline-flex;
    align-items: center;
    margin-left: 0.35rem;
    padding: 0.05rem 0.4rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.assist-detail-count-badge.is-warning {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-dskel-hero {
    width: 100%;
    height: 4.5rem;
}

.assist-dskel-block {
    width: 100%;
    height: 6.5rem;
}

.assist-dskel-block-lg {
    width: 100%;
    height: 8.5rem;
}

.assist-detail-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    margin-top: 0.65rem;
    padding: 0.2rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}

.assist-detail-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2rem;
    padding: 0.25rem 0.7rem;
    border: 1px solid transparent;
    border-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.assist-detail-tab:hover:not(.is-active) {
    color: var(--bs-emphasis-color);
}

.assist-detail-tab:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-detail-tab.is-active {
    background-color: var(--clinic-surface);
    border-color: var(--bs-border-color);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-2xs);
}

.assist-detail-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    padding: 0 0.35rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
}

.assist-detail-audit-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    width: 100%;
    min-height: 2.25rem;
    padding: 0.35rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.assist-detail-audit-link:hover {
    border-color: var(--bs-primary);
}

.assist-detail-audit-link:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-audit-panel {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.assist-audit-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.assist-audit-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 1.9rem;
    padding: 0.2rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.assist-audit-chip:hover:not(.is-active) {
    border-color: var(--bs-primary-border-subtle);
}

.assist-audit-chip:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-audit-chip.is-active {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.assist-audit-chip-count {
    opacity: 0.8;
    font-weight: 600;
}

.assist-audit-transition {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.3rem;
    color: var(--bs-body-color);
}

.assist-audit-status-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.assist-audit-diffs {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.45rem 0.55rem;
    border-radius: var(--bs-border-radius-sm);
    background-color: var(--clinic-surface);
    border: 1px solid var(--bs-border-color);
}

.assist-audit-diff-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem;
}

.assist-audit-diff-label {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-audit-diff-before {
    color: var(--bs-secondary-color);
    text-decoration: line-through;
}

.assist-audit-diff-after {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.assist-audit-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin-top: 0.2rem;
    padding-top: 0.3rem;
    border-top: 1px dashed var(--bs-border-color);
}

.assist-audit-actor {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-audit-tag {
    display: inline-flex;
    align-items: center;
    padding: 0.05rem 0.4rem;
    border-radius: var(--bs-border-radius-sm);
    background-color: var(--clinic-surface);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.assist-audit-ip {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    margin-left: auto;
    color: var(--bs-secondary-color);
}

@media (prefers-reduced-motion: reduce) {
    .assist-detail-tab,
    .assist-detail-audit-link,
    .assist-audit-chip {
        transition: none !important;
    }

    .clinic-skeleton {
        animation: none !important;
        opacity: 0.72;
    }
}
</style>
