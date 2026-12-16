<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Check,
    Copy,
    KeyRound,
    ShieldAlert,
    Smartphone,
    UserPlus,
} from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';

export interface StaffMemberOption {
    id: number;
    name: string;
    email: string;
    role_slug: string;
    role_name: string;
}

export interface PendingTokenRow {
    id: number;
    user_name: string;
    user_email: string;
    staff_role_slug: string;
    service_area: string | null;
    attempts: number;
    max_attempts: number;
    expires_at: string;
    issued_by_name: string;
}

export interface BoundDeviceRow {
    id: number;
    device_uuid: string;
    user_id: number;
    user_name: string;
    device_label: string;
    fingerprint_short: string;
    key_algorithm: string;
    staff_role_slug: string;
    service_area: string | null;
    status: string;
    enrolled_at: string;
    last_used_at: string | null;
    last_seen_ip: string | null;
    revoked_at: string | null;
    revocation_reason: string | null;
}

interface IssuedCredentials {
    user_name: string;
    staff_role_slug: string;
    service_area: string | null;
    token: string;
    otp: string;
    expires_at: string;
}

const props = defineProps<{
    canManage: boolean;
    staffUsers: StaffMemberOption[];
    devices: BoundDeviceRow[];
    pendingTokens: PendingTokenRow[];
    serviceAreas: string[];
}>();

const selectedUserId = ref<number | ''>(props.staffUsers[0]?.id ?? '');
const selectedRoleSlug = ref<string>(
    props.staffUsers[0]?.role_slug ?? 'asistencial',
);
const selectedArea = ref<string>(props.serviceAreas[0] ?? 'Emergencias');
const isIssuing = ref(false);
const issueError = ref<string | null>(null);
const issuedCredentials = ref<IssuedCredentials | null>(null);
const copiedField = ref<'token' | 'otp' | null>(null);
const revokingDeviceId = ref<number | null>(null);
const revokeError = ref<string | null>(null);

const selectedStaffMember = computed<StaffMemberOption | null>(() => {
    if (selectedUserId.value === '') {
        return null;
    }

    return (
        props.staffUsers.find((u) => u.id === selectedUserId.value) ?? null
    );
});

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

function handleUserChange(): void {
    if (selectedStaffMember.value) {
        selectedRoleSlug.value = selectedStaffMember.value.role_slug;
    }
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('es-VE', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

async function copySecret(
    value: string,
    field: 'token' | 'otp',
): Promise<void> {
    if (typeof navigator === 'undefined' || !navigator.clipboard) {
        return;
    }

    await navigator.clipboard.writeText(value);
    copiedField.value = field;
}

async function submitIssueToken(): Promise<void> {
    if (selectedUserId.value === '' || isIssuing.value) {
        return;
    }

    isIssuing.value = true;
    issueError.value = null;
    issuedCredentials.value = null;
    copiedField.value = null;

    try {
        const response = await axios.post<{
            success: boolean;
            data: IssuedCredentials;
        }>(
            '/api/v1/attendance/enrollment-tokens',
            {
                user_id: selectedUserId.value,
                staff_role_slug: selectedRoleSlug.value,
                service_area: selectedArea.value,
                ttl_minutes: 15,
            },
            {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrfToken(),
                },
            },
        );

        issuedCredentials.value = response.data.data;
        router.reload({ only: ['pendingTokens'] });
    } catch (error) {
        if (axios.isAxiosError(error) && error.response) {
            const payload = error.response.data as { message?: string };
            issueError.value =
                payload?.message ??
                'No se pudo generar el token de enrolamiento.';
        } else {
            issueError.value =
                'Error de conexión al emitir token de enrolamiento.';
        }
    } finally {
        isIssuing.value = false;
    }
}

async function revokeDevice(device: BoundDeviceRow): Promise<void> {
    if (revokingDeviceId.value !== null) {
        return;
    }

    revokingDeviceId.value = device.id;
    revokeError.value = null;

    try {
        await axios.post(
            `/api/v1/attendance/devices/${device.id}/revoke`,
            {
                reason: 'Revocación administrativa desde panel de seguridad.',
            },
            {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrfToken(),
                },
            },
        );

        router.reload({ only: ['devices'] });
    } catch (error) {
        if (axios.isAxiosError(error) && error.response) {
            const payload = error.response.data as { message?: string };
            revokeError.value =
                payload?.message ?? 'No se pudo revocar el dispositivo.';
        } else {
            revokeError.value = 'Error al intentar revocar el dispositivo.';
        }
    } finally {
        revokingDeviceId.value = null;
    }
}
</script>

<template>
    <div class="enrollment-manager row g-4 align-items-start">
        <!-- Emisión de Token + OTP (Solo roles de gestión/administración) -->
        <div v-if="props.canManage" class="col-12 col-lg-5">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <div class="d-flex align-items-center gap-2">
                        <UserPlus
                            :size="18"
                            class="text-primary"
                            aria-hidden="true"
                        />
                        <h3 class="clinic-text-title fw-semibold mb-0">
                            Emitir Token de Enrolamiento
                        </h3>
                    </div>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Genera un token único + OTP temporal (15 min) para que
                        el colaborador vincule su teléfono/tablet PWA con llave
                        asimétrica ECDSA P-256.
                    </p>

                    <form
                        class="d-flex flex-column gap-3"
                        @submit.prevent="submitIssueToken"
                    >
                        <div>
                            <label
                                for="att-enroll-user"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Colaborador clínico / gerencia
                            </label>
                            <select
                                id="att-enroll-user"
                                v-model="selectedUserId"
                                class="form-select"
                                @change="handleUserChange"
                            >
                                <option
                                    v-for="member in props.staffUsers"
                                    :key="member.id"
                                    :value="member.id"
                                >
                                    {{ member.name }} · {{ member.role_name }}
                                </option>
                            </select>
                        </div>

                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="att-enroll-role"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Rol en turno
                                </label>
                                <select
                                    id="att-enroll-role"
                                    v-model="selectedRoleSlug"
                                    class="form-select"
                                >
                                    <option value="doctor">Doctor</option>
                                    <option value="enfermeria">
                                        Enfermería
                                    </option>
                                    <option value="asistencial">
                                        Personal Asistencial
                                    </option>
                                    <option value="administrador">
                                        Gerente / Administrador
                                    </option>
                                    <option value="superusuario">
                                        Superusuario
                                    </option>
                                </select>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="att-enroll-area"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Área / Servicio base
                                </label>
                                <select
                                    id="att-enroll-area"
                                    v-model="selectedArea"
                                    class="form-select"
                                >
                                    <option
                                        v-for="area in props.serviceAreas"
                                        :key="area"
                                        :value="area"
                                    >
                                        {{ area }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div
                            v-if="issueError"
                            role="alert"
                            class="alert alert-danger mb-0 clinic-text-xs"
                        >
                            {{ issueError }}
                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary attendance-action-btn"
                            :disabled="isIssuing || selectedUserId === ''"
                        >
                            {{
                                isIssuing
                                    ? 'Generando credenciales...'
                                    : 'Generar Token + OTP'
                            }}
                        </button>
                    </form>

                    <!-- Credenciales generadas (solo visibles en esta emisión) -->
                    <div
                        v-if="issuedCredentials"
                        class="p-3 rounded-3 border border-success-subtle bg-success-subtle text-success-emphasis d-flex flex-column gap-2"
                    >
                        <div class="clinic-text-xs fw-bold text-uppercase">
                            Credenciales de un solo uso ·
                            {{ issuedCredentials.user_name }}
                        </div>

                        <div
                            class="d-flex align-items-center justify-content-between gap-2"
                        >
                            <div class="text-truncate">
                                <span class="clinic-text-xs d-block">Token</span>
                                <code class="clinic-text-xs fw-semibold">{{
                                    issuedCredentials.token
                                }}</code>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-success flex-shrink-0"
                                @click="
                                    copySecret(issuedCredentials.token, 'token')
                                "
                            >
                                <Check
                                    v-if="copiedField === 'token'"
                                    :size="14"
                                    aria-hidden="true"
                                />
                                <Copy v-else :size="14" aria-hidden="true" />
                            </button>
                        </div>

                        <div
                            class="d-flex align-items-center justify-content-between gap-2"
                        >
                            <div>
                                <span class="clinic-text-xs d-block"
                                    >OTP (6 dígitos)</span
                                >
                                <code class="clinic-text-title fw-bold">{{
                                    issuedCredentials.otp
                                }}</code>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-success flex-shrink-0"
                                @click="
                                    copySecret(issuedCredentials.otp, 'otp')
                                "
                            >
                                <Check
                                    v-if="copiedField === 'otp'"
                                    :size="14"
                                    aria-hidden="true"
                                />
                                <Copy v-else :size="14" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="clinic-text-xs">
                            Expira:
                            {{ formatDateTime(issuedCredentials.expires_at) }}
                        </div>
                    </div>

                    <!-- Tokens activos pendientes -->
                    <div
                        v-if="props.pendingTokens.length > 0"
                        class="pt-2 border-top d-flex flex-column gap-2"
                    >
                        <span
                            class="clinic-text-xs fw-semibold text-body-secondary text-uppercase"
                        >
                            Tokens pendientes de uso
                        </span>
                        <ul class="list-group list-group-flush">
                            <li
                                v-for="tok in props.pendingTokens"
                                :key="tok.id"
                                class="list-group-item bg-transparent px-0 py-2 d-flex justify-content-between align-items-center gap-2"
                            >
                                <div>
                                    <div class="clinic-text-xs fw-semibold">
                                        {{ tok.user_name }} ({{
                                            tok.staff_role_slug
                                        }})
                                    </div>
                                    <div
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        {{ tok.service_area ?? 'Sin área' }} ·
                                        Expira
                                        {{ formatDateTime(tok.expires_at) }}
                                    </div>
                                </div>
                                <span class="badge text-bg-warning">
                                    {{ tok.attempts }}/{{ tok.max_attempts }}
                                    OTP
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dispositivos criptográficos enrolados -->
        <div :class="props.canManage ? 'col-12 col-lg-7' : 'col-12'">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <div
                        class="d-flex align-items-center justify-content-between gap-2"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <Smartphone
                                :size="18"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            <h3 class="clinic-text-title fw-semibold mb-0">
                                Dispositivos Criptográficos Enrolados
                            </h3>
                        </div>
                        <span class="badge text-bg-secondary">
                            {{ props.devices.length }}
                        </span>
                    </div>

                    <div
                        v-if="revokeError"
                        role="alert"
                        class="alert alert-danger mb-0 clinic-text-xs"
                    >
                        {{ revokeError }}
                    </div>

                    <div
                        v-if="props.devices.length === 0"
                        class="text-center py-4 text-body-secondary d-flex flex-column align-items-center gap-2"
                    >
                        <KeyRound :size="26" aria-hidden="true" />
                        <div class="clinic-text-sm fw-medium">
                            Sin dispositivos vinculados todavía
                        </div>
                        <p class="clinic-text-xs mb-0">
                            Genera un token + OTP y complétalo desde «Fichaje
                            PWA» en el navegador del colaborador.
                        </p>
                    </div>

                    <div v-else class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr class="clinic-text-xs text-body-secondary">
                                    <th>Colaborador / Dispositivo</th>
                                    <th>Rol / Área</th>
                                    <th>Huella Pública</th>
                                    <th>Estado</th>
                                    <th
                                        v-if="props.canManage"
                                        class="text-end"
                                    >
                                        Acción
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="clinic-text-xs">
                                <tr
                                    v-for="device in props.devices"
                                    :key="device.id"
                                >
                                    <td>
                                        <div class="fw-semibold">
                                            {{ device.user_name }}
                                        </div>
                                        <div class="text-body-secondary">
                                            {{ device.device_label }}
                                        </div>
                                    </td>
                                    <td>
                                        <span
                                            class="badge text-bg-secondary me-1"
                                        >
                                            {{ device.staff_role_slug }}
                                        </span>
                                        <div class="text-body-secondary mt-1">
                                            {{
                                                device.service_area ??
                                                'Multiservicio'
                                            }}
                                        </div>
                                    </td>
                                    <td>
                                        <code class="font-monospace">
                                            {{ device.fingerprint_short }}…
                                        </code>
                                        <div class="text-body-secondary">
                                            Último uso:
                                            {{
                                                formatDateTime(
                                                    device.last_used_at,
                                                )
                                            }}
                                        </div>
                                    </td>
                                    <td>
                                        <span
                                            class="badge"
                                            :class="
                                                device.status === 'active'
                                                    ? 'text-bg-success'
                                                    : 'text-bg-danger'
                                            "
                                        >
                                            {{
                                                device.status === 'active'
                                                    ? 'Activo'
                                                    : 'Revocado'
                                            }}
                                        </span>
                                    </td>
                                    <td
                                        v-if="props.canManage"
                                        class="text-end"
                                    >
                                        <button
                                            v-if="device.status === 'active'"
                                            type="button"
                                            class="btn btn-sm btn-outline-danger attendance-action-btn d-inline-flex align-items-center gap-1"
                                            :disabled="
                                                revokingDeviceId === device.id
                                            "
                                            @click="revokeDevice(device)"
                                        >
                                            <ShieldAlert
                                                :size="13"
                                                aria-hidden="true"
                                            />
                                            <span>Revocar</span>
                                        </button>
                                        <span
                                            v-else
                                            class="text-body-secondary"
                                        >
                                            —
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.attendance-action-btn {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.attendance-action-btn:focus-visible {
    outline: 2px solid var(--bs-primary);
    outline-offset: 2px;
}

.attendance-action-btn:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    opacity: 1;
}

@media (prefers-reduced-motion: reduce) {
    .attendance-action-btn {
        transition: none;
    }
}
</style>
