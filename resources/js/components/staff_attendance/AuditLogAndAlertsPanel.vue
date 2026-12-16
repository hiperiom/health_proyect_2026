<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    FilePlus2,
    History,
    Lock,
} from '@lucide/vue';
import axios from 'axios';
import { ref } from 'vue';

export interface AttendanceLogRow {
    id: number;
    event_uuid: string;
    user_id: number;
    user_name: string;
    device_label: string | null;
    staff_role_slug: string;
    service_area: string | null;
    event_type: string;
    event_label: string;
    previous_state: string;
    new_state: string;
    signature_verified: boolean;
    pin_verified: boolean;
    is_coverage_shift: boolean;
    server_occurred_at: string;
    server_ip: string | null;
    totem_code: string | null;
    reference_log_id: number | null;
    payload_hash_short: string;
    previous_hash_short: string | null;
    notes: string | null;
}

export interface DiscrepancyAlertRow {
    id: number;
    attendance_log_id: number;
    user_name: string;
    staff_role_slug: string;
    service_area: string | null;
    alert_type: string;
    severity: string;
    severity_label: string;
    status: string;
    status_label: string;
    summary: string;
    reviewed_by_name: string | null;
    reviewed_at: string | null;
    review_notes: string | null;
    created_at: string | null;
}

const props = defineProps<{
    canManage: boolean;
    logs: AttendanceLogRow[];
    alerts: DiscrepancyAlertRow[];
}>();

const correctingLog = ref<AttendanceLogRow | null>(null);
const correctionText = ref('');
const correctionError = ref<string | null>(null);
const isSavingCorrection = ref(false);
const reviewingAlertId = ref<number | null>(null);
const alertError = ref<string | null>(null);

function resolveCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('es-VE', {
        dateStyle: 'short',
        timeStyle: 'medium',
    });
}

function openCorrectionForm(log: AttendanceLogRow): void {
    correctingLog.value = log;
    correctionText.value = '';
    correctionError.value = null;
}

async function submitCorrection(): Promise<void> {
    if (
        !correctingLog.value ||
        correctionText.value.trim().length < 5 ||
        isSavingCorrection.value
    ) {
        return;
    }

    isSavingCorrection.value = true;
    correctionError.value = null;

    try {
        await axios.post(
            `/api/v1/attendance/logs/${correctingLog.value.id}/corrections`,
            {
                notes: correctionText.value.trim(),
            },
            {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrfToken(),
                },
            },
        );

        correctingLog.value = null;
        correctionText.value = '';
        router.reload({ only: ['logs'] });
    } catch (error) {
        if (axios.isAxiosError(error) && error.response) {
            const payload = error.response.data as { message?: string };
            correctionError.value =
                payload?.message ??
                'No se pudo anexar la nota de corrección.';
        } else {
            correctionError.value = 'Error al anexar nota de corrección.';
        }
    } finally {
        isSavingCorrection.value = false;
    }
}

async function updateAlertStatus(
    alert: DiscrepancyAlertRow,
    status: 'acknowledged' | 'resolved' | 'dismissed',
): Promise<void> {
    if (reviewingAlertId.value !== null) {
        return;
    }

    reviewingAlertId.value = alert.id;
    alertError.value = null;

    try {
        await axios.patch(
            `/api/v1/attendance/alerts/${alert.id}`,
            {
                status,
                review_notes: `Marcada como ${status} desde bitácora.`,
            },
            {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrfToken(),
                },
            },
        );

        router.reload({ only: ['alerts'] });
    } catch (error) {
        if (axios.isAxiosError(error) && error.response) {
            const payload = error.response.data as { message?: string };
            alertError.value =
                payload?.message ?? 'No se pudo actualizar la alerta.';
        } else {
            alertError.value = 'Error al actualizar alerta de discrepancia.';
        }
    } finally {
        reviewingAlertId.value = null;
    }
}
</script>

<template>
    <div class="audit-ledger-panel row g-4 align-items-start">
        <!-- Bitácora Inmutable (Append-Only) -->
        <div class="col-12 col-xl-8">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <div
                        class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <History
                                :size="18"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            <h3 class="clinic-text-title fw-semibold mb-0">
                                Bitácora Inmutable (Append-Only · SHA-256)
                            </h3>
                        </div>
                        <span
                            class="badge text-bg-secondary d-inline-flex align-items-center gap-1"
                        >
                            <Lock :size="12" aria-hidden="true" />
                            <span>Solo inserción</span>
                        </span>
                    </div>

                    <!-- Formulario no destructivo para anexar correction_note -->
                    <form
                        v-if="props.canManage && correctingLog"
                        class="p-3 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                        @submit.prevent="submitCorrection"
                    >
                        <div class="clinic-text-xs fw-semibold">
                            Anexar aclaratoria auditada al evento #{{
                                correctingLog.id
                            }}
                            ({{ correctingLog.user_name }} ·
                            {{ correctingLog.event_label }})
                        </div>
                        <textarea
                            v-model="correctionText"
                            rows="2"
                            class="form-control form-control-sm"
                            placeholder="Ej: Guardia cubierta por cambio autorizado de turno con Dr. Mendoza."
                        ></textarea>
                        <div
                            v-if="correctionError"
                            role="alert"
                            class="alert alert-danger py-1 px-2 mb-0 clinic-text-xs"
                        >
                            {{ correctionError }}
                        </div>
                        <div class="d-flex gap-2">
                            <button
                                type="submit"
                                class="btn btn-sm btn-primary"
                                :disabled="
                                    isSavingCorrection ||
                                    correctionText.trim().length < 5
                                "
                            >
                                {{
                                    isSavingCorrection
                                        ? 'Anexando...'
                                        : 'Anexar Evento de Corrección'
                                }}
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary"
                                @click="correctingLog = null"
                            >
                                Cancelar
                            </button>
                        </div>
                    </form>

                    <div
                        v-if="props.logs.length === 0"
                        class="text-center py-4 text-body-secondary clinic-text-sm"
                    >
                        Aún no existen eventos en la bitácora de asistencia.
                    </div>

                    <div v-else class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr class="clinic-text-xs text-body-secondary">
                                    <th># / Hora Servidor</th>
                                    <th>Colaborador / Rol</th>
                                    <th>Evento y Transición</th>
                                    <th>Área / Verificación</th>
                                    <th>Cadena Hash</th>
                                    <th
                                        v-if="props.canManage"
                                        class="text-end"
                                    >
                                        Nota
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="clinic-text-xs">
                                <tr v-for="log in props.logs" :key="log.id">
                                    <td>
                                        <div class="fw-semibold">
                                            #{{ log.id }}
                                        </div>
                                        <div class="text-body-secondary">
                                            {{
                                                formatDateTime(
                                                    log.server_occurred_at,
                                                )
                                            }}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">
                                            {{ log.user_name }}
                                        </div>
                                        <span class="badge text-bg-secondary">
                                            {{ log.staff_role_slug }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">
                                            {{ log.event_label }}
                                        </div>
                                        <div class="text-body-secondary">
                                            {{ log.previous_state }} →
                                            {{ log.new_state }}
                                        </div>
                                        <div
                                            v-if="log.reference_log_id"
                                            class="text-primary"
                                        >
                                            Ref. evento #{{
                                                log.reference_log_id
                                            }}
                                        </div>
                                        <div
                                            v-if="log.notes"
                                            class="text-body-secondary mt-1"
                                        >
                                            {{ log.notes }}
                                        </div>
                                    </td>
                                    <td>
                                        <div>
                                            {{
                                                log.service_area ??
                                                'Sin área'
                                            }}
                                        </div>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <span
                                                v-if="log.signature_verified"
                                                class="badge text-bg-success"
                                            >
                                                ECDSA OK
                                            </span>
                                            <span
                                                v-if="log.is_coverage_shift"
                                                class="badge text-bg-info"
                                            >
                                                Cobertura
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <code class="font-monospace d-block">
                                            {{ log.payload_hash_short }}…
                                        </code>
                                        <span
                                            v-if="log.previous_hash_short"
                                            class="text-body-secondary font-monospace"
                                        >
                                            prev: {{ log.previous_hash_short }}
                                        </span>
                                    </td>
                                    <td
                                        v-if="props.canManage"
                                        class="text-end"
                                    >
                                        <button
                                            v-if="
                                                log.event_type !==
                                                'correction_note'
                                            "
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary"
                                            title="Anexar nota de corrección sin alterar el registro"
                                            @click="openCorrectionForm(log)"
                                        >
                                            <FilePlus2
                                                :size="13"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Panel de Alertas Asíncronas de Discrepancia -->
        <div class="col-12 col-xl-4">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <div
                        class="d-flex align-items-center justify-content-between gap-2"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <AlertTriangle
                                :size="18"
                                class="text-warning"
                                aria-hidden="true"
                            />
                            <h3 class="clinic-text-title fw-semibold mb-0">
                                Alertas de Discrepancia
                            </h3>
                        </div>
                        <span class="badge text-bg-warning">
                            {{ props.alerts.length }}
                        </span>
                    </div>

                    <div
                        v-if="alertError"
                        role="alert"
                        class="alert alert-danger mb-0 clinic-text-xs"
                    >
                        {{ alertError }}
                    </div>

                    <div
                        v-if="props.alerts.length === 0"
                        class="text-center py-4 text-body-secondary d-flex flex-column align-items-center gap-2"
                    >
                        <CheckCircle2 :size="24" aria-hidden="true" />
                        <span class="clinic-text-sm">
                            Sin discrepancias pendientes
                        </span>
                    </div>

                    <div v-else class="d-flex flex-column gap-2">
                        <div
                            v-for="alert in props.alerts"
                            :key="alert.id"
                            class="p-3 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                        >
                            <div
                                class="d-flex align-items-center justify-content-between gap-2"
                            >
                                <span class="clinic-text-xs fw-bold">
                                    {{ alert.user_name }} ·
                                    {{ alert.staff_role_slug }}
                                </span>
                                <span
                                    class="badge"
                                    :class="
                                        alert.severity === 'high'
                                            ? 'text-bg-danger'
                                            : alert.severity === 'warning'
                                              ? 'text-bg-warning'
                                              : 'text-bg-info'
                                    "
                                >
                                    {{ alert.severity_label }}
                                </span>
                            </div>

                            <p class="clinic-text-xs mb-0">
                                {{ alert.summary }}
                            </p>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                            >
                                <span class="badge text-bg-secondary">
                                    {{ alert.status_label }}
                                </span>

                                <div
                                    v-if="
                                        props.canManage &&
                                        (alert.status === 'open' ||
                                            alert.status === 'acknowledged')
                                    "
                                    class="d-flex gap-1"
                                >
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-success py-0 px-2"
                                        :disabled="
                                            reviewingAlertId === alert.id
                                        "
                                        @click="
                                            updateAlertStatus(alert, 'resolved')
                                        "
                                    >
                                        Resolver
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary py-0 px-2"
                                        :disabled="
                                            reviewingAlertId === alert.id
                                        "
                                        @click="
                                            updateAlertStatus(
                                                alert,
                                                'dismissed',
                                            )
                                        "
                                    >
                                        Descartar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
