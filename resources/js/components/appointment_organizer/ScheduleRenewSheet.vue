<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    Building2,
    CalendarClock,
    CalendarDays,
    CheckCircle2,
    Clock,
    DoorOpen,
    Loader2,
    RefreshCw,
    Stethoscope,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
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
import {
    renew as renewScheduleRoute,
    renewable as renewableSchedulesRoute,
} from '@/routes/appointment-organizer/schedules';
import type {
    AvailableConsultingRoomOption,
    RenewableSchedulePreview,
} from '@/types/appointment_organizer';

const props = withDefaults(
    defineProps<{
        open: boolean;
        doctorId?: number | null;
        doctorName?: string | null;
        specialtyId?: number | null;
        initialScheduleId?: number | null;
    }>(),
    {
        doctorId: null,
        doctorName: null,
        specialtyId: null,
        initialScheduleId: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    success: [];
}>();

const DAY_LABELS: Record<number, string> = {
    1: 'Lun',
    2: 'Mar',
    3: 'Mié',
    4: 'Jue',
    5: 'Vie',
    6: 'Sáb',
    7: 'Dom',
};

const loading = ref(false);
const submitting = ref(false);
const loadError = ref<string | null>(null);
const submitError = ref<string | null>(null);
const schedules = ref<RenewableSchedulePreview[]>([]);
const selectedId = ref<number | null>(null);
const selectedRoomOverride = ref<AvailableConsultingRoomOption | null>(null);

let abortController: AbortController | null = null;

const selectedSchedule = computed<RenewableSchedulePreview | null>(() => {
    if (selectedId.value === null) {
        return null;
    }

    return schedules.value.find((s) => s.id === selectedId.value) ?? null;
});

const needsAlternativeRoom = computed<boolean>(() => {
    const sched = selectedSchedule.value;
    if (!sched || !sched.requiresPhysicalSpace) {
        return false;
    }

    return Boolean(sched.roomConflict || sched.roomMissingOrInactive);
});

const hasUnresolvedRoomConflict = computed<boolean>(
    () => needsAlternativeRoom.value && selectedRoomOverride.value === null,
);

const canSubmit = computed<boolean>(() => {
    const sched = selectedSchedule.value;
    if (!sched || loading.value || submitting.value) {
        return false;
    }

    if (sched.blockingReason || sched.doctorConflict) {
        return false;
    }

    if (hasUnresolvedRoomConflict.value) {
        return false;
    }

    return true;
});

const effectiveRoomLabel = computed<string>(() => {
    if (selectedRoomOverride.value) {
        return selectedRoomOverride.value.name;
    }

    return selectedSchedule.value?.consultingRoom ?? 'Sin espacio asignado';
});

const descriptionText = computed<string>(() => {
    if (props.doctorName) {
        return `Extiende la agenda de ${props.doctorName} al próximo período conservando sus citas y bloques históricos.`;
    }

    return 'Selecciona la agenda a extender para el próximo período conservando citas y bloques históricos.';
});

function formatDate(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    const parts = iso.slice(0, 10).split('-');
    if (parts.length !== 3) {
        return iso;
    }

    return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

function formatWorkDays(days: number[]): string {
    if (!days || days.length === 0) {
        return 'Sin días configurados';
    }

    return [...days]
        .sort((a, b) => a - b)
        .map((d) => DAY_LABELS[d] ?? String(d))
        .join(' · ');
}

function roomOptionKey(room: AvailableConsultingRoomOption): string {
    return `${room.facilitySpaceId ?? 'x'}-${room.id ?? 'x'}-${room.code}`;
}

function isRoomSelected(room: AvailableConsultingRoomOption): boolean {
    if (!selectedRoomOverride.value) {
        return false;
    }

    return roomOptionKey(selectedRoomOverride.value) === roomOptionKey(room);
}

function selectSchedule(id: number): void {
    selectedId.value = id;
    selectedRoomOverride.value = null;
    submitError.value = null;
}

function selectAlternativeRoom(room: AvailableConsultingRoomOption): void {
    selectedRoomOverride.value = room;
    submitError.value = null;
}

function cancelPendingRequest(): void {
    if (abortController) {
        abortController.abort();
        abortController = null;
    }
}

async function fetchRenewableSchedules(): Promise<void> {
    cancelPendingRequest();
    loading.value = true;
    loadError.value = null;
    submitError.value = null;
    selectedRoomOverride.value = null;

    const query: Record<string, string> = {};
    if (props.doctorId !== null && props.doctorId > 0) {
        query.doctor_id = String(props.doctorId);
    }
    if (props.specialtyId !== null && props.specialtyId > 0) {
        query.medical_specialty_id = String(props.specialtyId);
    }

    const controller = new AbortController();
    abortController = controller;

    try {
        const response = await fetch(
            renewableSchedulesRoute.url(undefined, { query }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: controller.signal,
            },
        );

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const payload = (await response.json()) as {
            schedules?: RenewableSchedulePreview[];
        };
        const list = Array.isArray(payload.schedules) ? payload.schedules : [];
        schedules.value = list;

        if (
            props.initialScheduleId !== null &&
            list.some((item) => item.id === props.initialScheduleId)
        ) {
            selectedId.value = props.initialScheduleId;
        } else {
            const firstExpired = list.find((item) => item.isExpired);
            selectedId.value = firstExpired?.id ?? list[0]?.id ?? null;
        }
    } catch (error) {
        if ((error as { name?: string })?.name === 'AbortError') {
            return;
        }

        loadError.value =
            'No se pudieron cargar las agendas renovables. Intenta nuevamente.';
        schedules.value = [];
        selectedId.value = null;
    } finally {
        if (abortController === controller) {
            loading.value = false;
            abortController = null;
        }
    }
}

function submitRenewal(): void {
    const sched = selectedSchedule.value;
    if (!sched || !canSubmit.value) {
        return;
    }

    submitError.value = null;
    const payload: Record<string, number> = {};

    if (selectedRoomOverride.value?.facilitySpaceId) {
        payload.facility_space_id = selectedRoomOverride.value.facilitySpaceId;
    } else if (selectedRoomOverride.value?.id) {
        payload.consulting_room_id = selectedRoomOverride.value.id;
    }

    router.patch(
        renewScheduleRoute({ schedule: sched.id }).url,
        payload,
        {
            preserveScroll: true,
            onStart: () => {
                submitting.value = true;
            },
            onFinish: () => {
                submitting.value = false;
            },
            onSuccess: () => {
                emit('success');
                emit('update:open', false);
            },
            onError: (errors) => {
                const firstMessage = Object.values(errors).find(
                    (val): val is string =>
                        typeof val === 'string' && val.trim() !== '',
                );
                submitError.value =
                    firstMessage ??
                    'No fue posible renovar la agenda con la configuración seleccionada.';
            },
        },
    );
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            void fetchRenewableSchedules();
        } else {
            cancelPendingRequest();
            submitError.value = null;
            selectedRoomOverride.value = null;
        }
    },
);

onBeforeUnmount(() => {
    cancelPendingRequest();
});
</script>

<template>
    <Sheet :open="open" @update:open="(v) => emit('update:open', v)">
        <SheetContent
            class="renew-sheet p-0 d-flex flex-column overflow-hidden"
        >
            <SheetHeader class="border-bottom px-4 py-3">
                <div class="d-flex align-items-center gap-2 pe-5">
                    <span class="renew-header-icon" aria-hidden="true">
                        <RefreshCw :size="16" />
                    </span>
                    <SheetTitle class="clinic-text-base fw-semibold mb-0">
                        Renovar agenda
                    </SheetTitle>
                </div>
                <SheetDescription class="clinic-text-xs mb-0">
                    {{ descriptionText }}
                </SheetDescription>
            </SheetHeader>

            <div
                class="flex-grow-1 overflow-y-auto px-4 py-3 d-flex flex-column gap-3"
            >
                <!-- Estado de carga (skeleton estructural) -->
                <div
                    v-if="loading"
                    class="d-flex flex-column gap-3"
                    aria-busy="true"
                    aria-label="Cargando agendas renovables"
                >
                    <div class="renew-skeleton-card p-3 rounded-3">
                        <span class="clinic-skeleton d-block mb-2 renew-skel-title" />
                        <span class="clinic-skeleton d-block renew-skel-line" />
                    </div>
                    <div class="renew-skeleton-card p-3 rounded-3">
                        <span class="clinic-skeleton d-block mb-2 renew-skel-sub" />
                        <span class="clinic-skeleton d-block mb-2 renew-skel-wide" />
                        <span class="clinic-skeleton d-block renew-skel-line" />
                    </div>
                </div>

                <!-- Error de carga -->
                <div
                    v-else-if="loadError"
                    role="alert"
                    class="renew-alert-danger rounded-3 p-3 d-flex flex-column gap-2"
                >
                    <div class="d-flex align-items-center gap-2 clinic-text-sm fw-medium">
                        <AlertTriangle :size="16" aria-hidden="true" />
                        <span>{{ loadError }}</span>
                    </div>
                    <div>
                        <button
                            type="button"
                            class="renew-chip-btn"
                            @click="fetchRenewableSchedules"
                        >
                            <RefreshCw :size="13" aria-hidden="true" />
                            <span>Reintentar</span>
                        </button>
                    </div>
                </div>

                <!-- Estado vacío -->
                <div
                    v-else-if="schedules.length === 0"
                    class="renew-empty-box text-center p-4 rounded-3"
                >
                    <CalendarClock
                        :size="24"
                        class="text-body-secondary mb-2"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        Sin agendas para renovar
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Crea primero una agenda para poder extenderla al próximo
                        período automáticamente.
                    </p>
                </div>

                <!-- Contenido cargado -->
                <template v-else>
                    <!-- Selector cuando existe más de una agenda -->
                    <section
                        v-if="schedules.length > 1"
                        class="d-flex flex-column gap-2"
                    >
                        <p
                            class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0"
                        >
                            Agendas disponibles ({{ schedules.length }})
                        </p>
                        <div
                            class="d-flex flex-column gap-2 renew-list-scroll"
                            role="radiogroup"
                            aria-label="Seleccionar agenda a renovar"
                        >
                            <button
                                v-for="sched in schedules"
                                :key="sched.id"
                                type="button"
                                role="radio"
                                :aria-checked="selectedId === sched.id"
                                class="renew-option-card text-start rounded-3 p-3"
                                :class="{ 'is-selected': selectedId === sched.id }"
                                @click="selectSchedule(sched.id)"
                            >
                                <div
                                    class="d-flex align-items-start justify-content-between gap-2"
                                >
                                    <div class="renew-min-w-0">
                                        <p
                                            class="clinic-text-sm fw-semibold text-body text-truncate mb-0"
                                        >
                                            {{ sched.name }}
                                        </p>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                        >
                                            {{ sched.medicalSpecialtyName }}
                                            <template
                                                v-if="
                                                    !doctorId && sched.doctorName
                                                "
                                            >
                                                · {{ sched.doctorName }}
                                            </template>
                                        </p>
                                        <p
                                            class="clinic-text-xs text-body-secondary clinic-tabular mb-0"
                                        >
                                            {{ formatDate(sched.currentStartDate) }}
                                            →
                                            {{ formatDate(sched.currentEndDate) }}
                                            · {{ sched.periodTypeLabel }}
                                        </p>
                                    </div>
                                    <span
                                        class="badge rounded-pill clinic-text-xs flex-shrink-0"
                                        :class="
                                            sched.isExpired
                                                ? 'renew-badge-expired'
                                                : 'renew-badge-active'
                                        "
                                    >
                                        {{ sched.isExpired ? 'Vencida' : 'Vigente' }}
                                    </span>
                                </div>
                            </button>
                        </div>
                    </section>

                    <!-- Resumen del próximo período -->
                    <section
                        v-if="selectedSchedule"
                        class="renew-summary-card rounded-3 p-3 d-flex flex-column gap-3"
                    >
                        <div
                            class="d-flex align-items-start justify-content-between gap-2"
                        >
                            <div class="renew-min-w-0">
                                <h3
                                    class="clinic-text-sm fw-semibold text-body mb-1"
                                >
                                    {{ selectedSchedule.name }}
                                </h3>
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-body-secondary"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-1"
                                    >
                                        <Stethoscope
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            selectedSchedule.medicalSpecialtyName
                                        }}</span>
                                    </span>
                                    <span
                                        v-if="selectedSchedule.doctorName"
                                        class="text-body-secondary"
                                    >
                                        · {{ selectedSchedule.doctorName }}
                                    </span>
                                </div>
                                <p
                                    v-if="
                                        selectedSchedule.healthCenterName ||
                                        selectedSchedule.ambulatoryName
                                    "
                                    class="d-inline-flex align-items-center gap-1 clinic-text-xs text-body-secondary mb-0 mt-1"
                                >
                                    <Building2 :size="13" aria-hidden="true" />
                                    <span>
                                        {{
                                            [
                                                selectedSchedule.healthCenterName,
                                                selectedSchedule.ambulatoryName,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </span>
                                </p>
                            </div>
                            <span
                                class="badge rounded-pill clinic-text-xs flex-shrink-0"
                                :class="
                                    selectedSchedule.isExpired
                                        ? 'renew-badge-expired'
                                        : 'renew-badge-active'
                                "
                            >
                                {{
                                    selectedSchedule.isExpired
                                        ? 'Vencida'
                                        : 'Vigente'
                                }}
                            </span>
                        </div>

                        <!-- Comparativa de período -->
                        <div class="renew-period-compare rounded-3 p-3">
                            <p
                                class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-2"
                            >
                                Próximo período ({{
                                    selectedSchedule.periodTypeLabel
                                }})
                            </p>
                            <div
                                class="d-flex flex-column flex-sm-row align-items-sm-center gap-2 clinic-tabular"
                            >
                                <div class="renew-period-box rounded-2 px-2 py-1">
                                    <span
                                        class="clinic-text-xs text-body-secondary d-block"
                                    >
                                        Actual
                                    </span>
                                    <span
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        {{
                                            formatDate(
                                                selectedSchedule.currentStartDate,
                                            )
                                        }}
                                        –
                                        {{
                                            formatDate(
                                                selectedSchedule.currentEndDate,
                                            )
                                        }}
                                    </span>
                                </div>
                                <ArrowRight
                                    :size="15"
                                    class="text-primary flex-shrink-0 d-none d-sm-block"
                                    aria-hidden="true"
                                />
                                <div
                                    class="renew-period-box is-next rounded-2 px-2 py-1"
                                >
                                    <span
                                        class="clinic-text-xs renew-next-label d-block"
                                    >
                                        Renovada
                                    </span>
                                    <span
                                        class="clinic-text-xs fw-semibold renew-next-label"
                                    >
                                        {{
                                            formatDate(
                                                selectedSchedule.nextStartDate,
                                            )
                                        }}
                                        –
                                        {{
                                            formatDate(
                                                selectedSchedule.nextEndDate,
                                            )
                                        }}
                                    </span>
                                </div>
                            </div>
                            <p
                                v-if="selectedSchedule.isExpired"
                                class="clinic-text-xs text-body-secondary mb-0 mt-2"
                            >
                                Como la agenda ya venció, el nuevo período
                                inicia desde hoy para evitar generar cupos en
                                fechas pasadas.
                            </p>
                        </div>

                        <!-- Metadatos operativos -->
                        <dl class="row g-2 mb-0 clinic-text-xs">
                            <div class="col-12 col-sm-6">
                                <dt class="text-body-secondary fw-normal">
                                    Horario y descanso
                                </dt>
                                <dd
                                    class="text-body fw-medium clinic-tabular mb-0 d-flex align-items-center gap-1 mt-1"
                                >
                                    <Clock :size="13" aria-hidden="true" />
                                    <span>
                                        {{ selectedSchedule.startTime }}–{{
                                            selectedSchedule.endTime
                                        }}
                                        <template
                                            v-if="
                                                selectedSchedule.breakStartTime &&
                                                selectedSchedule.breakEndTime
                                            "
                                        >
                                            ({{ selectedSchedule.breakStartTime }}–{{
                                                selectedSchedule.breakEndTime
                                            }})
                                        </template>
                                    </span>
                                </dd>
                            </div>
                            <div class="col-12 col-sm-6">
                                <dt class="text-body-secondary fw-normal">
                                    Días de atención
                                </dt>
                                <dd
                                    class="text-body fw-medium mb-0 d-flex align-items-center gap-1 mt-1"
                                >
                                    <CalendarDays
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        formatWorkDays(
                                            selectedSchedule.workDays,
                                        )
                                    }}</span>
                                </dd>
                            </div>
                            <div class="col-12 col-sm-6">
                                <dt class="text-body-secondary fw-normal">
                                    Modalidad y visibilidad
                                </dt>
                                <dd class="text-body fw-medium mb-0 mt-1">
                                    {{
                                        selectedSchedule.appointmentModalityLabel
                                    }}
                                    · {{ selectedSchedule.visibilityLabel }}
                                </dd>
                            </div>
                            <div class="col-12 col-sm-6">
                                <dt class="text-body-secondary fw-normal">
                                    Espacio físico
                                </dt>
                                <dd
                                    class="text-body fw-medium mb-0 d-flex align-items-center gap-1 mt-1"
                                >
                                    <DoorOpen :size="13" aria-hidden="true" />
                                    <span>{{
                                        selectedSchedule.requiresPhysicalSpace
                                            ? effectiveRoomLabel
                                            : 'No requerido (telemedicina)'
                                    }}</span>
                                </dd>
                            </div>
                        </dl>

                        <!-- Estimación de bloques -->
                        <div
                            class="d-flex flex-wrap align-items-center gap-2 pt-2 border-top clinic-tabular"
                        >
                            <span
                                class="badge rounded-pill renew-pill-primary clinic-text-xs"
                            >
                                {{ selectedSchedule.estimatedAttentionSlots }}
                                cupos estimados
                            </span>
                            <span
                                class="badge rounded-pill renew-pill-neutral clinic-text-xs"
                            >
                                {{ selectedSchedule.eligibleDaysCount }} día(s)
                                hábil(es)
                            </span>
                            <span
                                v-if="selectedSchedule.estimatedBreakBlocks > 0"
                                class="badge rounded-pill renew-pill-neutral clinic-text-xs"
                            >
                                {{ selectedSchedule.estimatedBreakBlocks }}
                                descanso(s)
                            </span>
                            <span
                                v-if="
                                    selectedSchedule.skippedNonWorkingDays > 0
                                "
                                class="badge rounded-pill renew-badge-expired clinic-text-xs"
                            >
                                {{ selectedSchedule.skippedNonWorkingDays }}
                                feriado(s) omitido(s)
                            </span>
                        </div>
                    </section>

                    <!-- Bloqueo jerárquico o conflicto de médico -->
                    <Transition name="renew-fade">
                        <div
                            v-if="
                                selectedSchedule?.blockingReason ||
                                selectedSchedule?.doctorConflict
                            "
                            role="alert"
                            class="renew-alert-danger rounded-3 p-3 d-flex flex-column gap-1"
                        >
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-sm fw-semibold"
                            >
                                <AlertTriangle
                                    :size="16"
                                    class="flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <span>No es posible renovar esta agenda</span>
                            </div>
                            <p class="clinic-text-xs mb-0">
                                {{
                                    selectedSchedule.blockingReason ||
                                    selectedSchedule.doctorConflict
                                }}
                            </p>
                        </div>
                    </Transition>

                    <!-- Conflicto accionable de consultorio / espacio -->
                    <Transition name="renew-fade">
                        <div
                            v-if="
                                selectedSchedule &&
                                !selectedSchedule.blockingReason &&
                                !selectedSchedule.doctorConflict &&
                                needsAlternativeRoom
                            "
                            role="alert"
                            class="renew-conflict-box rounded-3 p-3 d-flex flex-column gap-2"
                        >
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-sm fw-semibold"
                            >
                                <AlertTriangle
                                    :size="16"
                                    class="flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    {{
                                        selectedSchedule.roomMissingOrInactive
                                            ? 'Espacio físico no disponible'
                                            : 'Conflicto de espacio en el próximo período'
                                    }}
                                </span>
                            </div>

                            <p
                                v-if="selectedSchedule.roomConflict"
                                class="clinic-text-xs mb-0"
                            >
                                <strong>{{
                                    selectedSchedule.consultingRoom ||
                                    'El consultorio actual'
                                }}</strong>
                                ya está ocupado por
                                <strong>{{
                                    selectedSchedule.roomConflict.doctorName
                                }}</strong>
                                ({{ selectedSchedule.roomConflict.startTime }}–{{
                                    selectedSchedule.roomConflict.endTime
                                }},
                                {{
                                    selectedSchedule.roomConflict
                                        .conflictDaysCount
                                }}
                                día(s)).
                            </p>
                            <p v-else class="clinic-text-xs mb-0">
                                Selecciona un consultorio o espacio activo de
                                esta sucursal para continuar con la renovación.
                            </p>

                            <div
                                v-if="
                                    selectedSchedule.availableAlternativeRooms
                                        .length > 0
                                "
                                class="d-flex flex-column gap-2 pt-1"
                            >
                                <span class="clinic-text-xs fw-medium">
                                    Espacios disponibles en 1 clic:
                                </span>
                                <div class="d-flex flex-wrap gap-2">
                                    <button
                                        v-for="room in selectedSchedule.availableAlternativeRooms"
                                        :key="roomOptionKey(room)"
                                        type="button"
                                        class="renew-room-chip"
                                        :class="{
                                            'is-selected': isRoomSelected(room),
                                        }"
                                        @click="selectAlternativeRoom(room)"
                                    >
                                        <CheckCircle2
                                            v-if="isRoomSelected(room)"
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <DoorOpen
                                            v-else
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>{{ room.name }}</span>
                                    </button>
                                </div>
                            </div>
                            <p v-else class="clinic-text-xs mb-0 fw-medium">
                                No hay otros espacios disponibles para ese
                                horario en la sucursal. Libera un consultorio o
                                crea una nueva agenda con otro turno.
                            </p>
                        </div>
                    </Transition>

                    <!-- Estado listo cuando había conflicto pero se eligió alternativa o no hay conflicto -->
                    <Transition name="renew-fade">
                        <div
                            v-if="
                                selectedSchedule &&
                                !selectedSchedule.blockingReason &&
                                !selectedSchedule.doctorConflict &&
                                !hasUnresolvedRoomConflict
                            "
                            class="renew-ready-box rounded-3 px-3 py-2 d-flex align-items-center gap-2 clinic-text-xs"
                        >
                            <CheckCircle2
                                :size="15"
                                class="flex-shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                <template v-if="selectedRoomOverride">
                                    Se renovará usando
                                    <strong>{{
                                        selectedRoomOverride.name
                                    }}</strong>
                                    conservando todas las citas previas.
                                </template>
                                <template v-else>
                                    Sin conflictos detectados. Las citas y
                                    bloques anteriores permanecerán intactos.
                                </template>
                            </span>
                        </div>
                    </Transition>

                    <!-- Error devuelto por el servidor -->
                    <Transition name="renew-fade">
                        <div
                            v-if="submitError"
                            role="alert"
                            class="renew-alert-danger rounded-3 p-3 clinic-text-xs"
                        >
                            {{ submitError }}
                        </div>
                    </Transition>
                </template>
            </div>

            <SheetFooter
                class="border-top px-4 py-3 d-flex flex-row align-items-center justify-content-between gap-2"
            >
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </SheetClose>
                <Button
                    type="button"
                    class="renew-submit-btn"
                    :disabled="!canSubmit"
                    @click="submitRenewal"
                >
                    <Loader2
                        v-if="submitting"
                        :size="15"
                        class="renew-spin"
                        aria-hidden="true"
                    />
                    <RefreshCw v-else :size="15" aria-hidden="true" />
                    <span>{{
                        submitting ? 'Renovando...' : 'Confirmar renovación'
                    }}</span>
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
:deep(.renew-sheet) {
    width: 100%;
    max-width: 34rem;
    height: 100%;
}

.renew-min-w-0 {
    min-width: 0;
}

.renew-header-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    flex-shrink: 0;
}

.renew-skeleton-card {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.renew-skel-title {
    width: 55%;
    height: 0.95rem;
}

.renew-skel-sub {
    width: 40%;
    height: 0.8rem;
}

.renew-skel-wide {
    width: 85%;
    height: 2.25rem;
}

.renew-skel-line {
    width: 72%;
    height: 0.75rem;
}

.renew-empty-box {
    border: 1px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.renew-list-scroll {
    max-height: 14rem;
    overflow-y: auto;
}

.renew-option-card {
    width: 100%;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, ease-out),
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.renew-option-card:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-tertiary-bg);
}

.renew-option-card:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.renew-option-card:active {
    transform: scale(0.99);
}

.renew-option-card.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.renew-summary-card {
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.renew-period-compare {
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.renew-period-box {
    flex: 1 1 0;
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
}

.renew-period-box.is-next {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

.renew-next-label {
    color: var(--bs-primary-text-emphasis);
}

.renew-badge-expired {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
}

.renew-badge-active {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
}

.renew-pill-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.renew-pill-neutral {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.renew-alert-danger {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
}

.renew-conflict-box {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 2px dashed var(--bs-danger-border-subtle);
}

.renew-ready-box {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
}

.renew-chip-btn,
.renew-room-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.25rem;
    padding: 0.3rem 0.75rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.renew-chip-btn:hover,
.renew-room-chip:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-tertiary-bg);
}

.renew-room-chip.is-selected {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.renew-chip-btn:focus-visible,
.renew-room-chip:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.renew-chip-btn:active,
.renew-room-chip:active {
    transform: scale(0.98);
}

:deep(.renew-submit-btn:disabled) {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    opacity: 1;
}

.renew-spin {
    animation: renew-rotate 0.8s linear infinite;
}

@keyframes renew-rotate {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

.renew-fade-enter-active,
.renew-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out, ease-out),
        transform 180ms var(--clinic-ease-out, ease-out);
}

.renew-fade-enter-from,
.renew-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (max-width: 639.98px) {
    .renew-chip-btn,
    .renew-room-chip {
        min-height: 2.75rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .renew-option-card,
    .renew-chip-btn,
    .renew-room-chip,
    .renew-fade-enter-active,
    .renew-fade-leave-active {
        transition: none;
    }

    .renew-option-card:active,
    .renew-chip-btn:active,
    .renew-room-chip:active {
        transform: none;
    }

    .renew-spin {
        animation: none;
    }
}
</style>
