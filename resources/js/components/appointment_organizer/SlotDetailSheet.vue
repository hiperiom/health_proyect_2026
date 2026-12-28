<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    Coffee,
    Globe,
    Loader2,
    Lock,
    Stethoscope,
    Trash,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { availableConsultingRooms as availableConsultingRoomsRoute } from '@/routes/appointment-organizer';
import {
    destroy as destroySlotRoute,
    store as storeSlotRoute,
    update as updateSlotRoute,
} from '@/routes/appointment-organizer/slots';
import type {
    AppointmentSlotModel,
    AvailableConsultingRoomOption,
    AvailableConsultingRoomsResponse,
    OrganizerDoctorOption,
    OrganizerOption,
    OrganizerSpecialtyOption,
} from '@/types/appointment_organizer';

const props = withDefaults(
    defineProps<{
        open: boolean;
        slot: AppointmentSlotModel | null;
        createDraft: { date: string; startTime: string } | null;
        availableSpecialties: OrganizerSpecialtyOption[];
        availableDoctors: OrganizerDoctorOption[];
        availableStatuses: OrganizerOption[];
        defaultDoctorId?: number | null;
        lockedDoctorId?: number | null;
        defaultAmbulatoryId?: number | null;
    }>(),
    {
        defaultDoctorId: null,
        lockedDoctorId: null,
        defaultAmbulatoryId: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    success: [];
}>();

const NONE_VALUE = '__none__';

const TIME_OPTIONS = computed<Array<{ value: string; label: string }>>(() => {
    const opts = [];
    for (let h = 6; h <= 21; h++) {
        for (const m of [0, 30]) {
            const hh = String(h).padStart(2, '0');
            const mm = String(m).padStart(2, '0');
            const ampm = h >= 12 ? 'PM' : 'AM';
            const displayH = h % 12 === 0 ? 12 : h % 12;
            opts.push({
                value: `${hh}:${mm}`,
                label: `${displayH}:${mm} ${ampm}`,
            });
        }
    }

    return opts;
});

function addMinutes(time: string, delta: number): string {
    const [h, m] = time.split(':').map(Number);
    const total = Math.min(21 * 60 + 30, h * 60 + m + delta);

    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}

const availableRooms = ref<AvailableConsultingRoomOption[]>([]);
const occupiedRoomsCount = ref(0);
const totalActiveRooms = ref(0);
const loadingRooms = ref(false);
const roomResetNotice = ref<string | null>(null);
const roomsLoadError = ref<string | null>(null);

let roomAbortController: AbortController | null = null;
let roomDebounceTimer: ReturnType<typeof setTimeout> | null = null;
let roomRequestSeq = 0;

const form = useForm<{
    medical_specialty_id: string;
    doctor_id: string;
    consulting_room_id: string;
    slot_date: string;
    start_time: string;
    end_time: string;
    slot_type: 'attention' | 'break';
    visibility: 'public' | 'private';
    status: 'available' | 'booked' | 'blocked';
    patient_name: string;
    notes: string;
}>({
    medical_specialty_id: '',
    doctor_id: NONE_VALUE,
    consulting_room_id: NONE_VALUE,
    slot_date: '',
    start_time: '08:00',
    end_time: '08:30',
    slot_type: 'attention',
    visibility: 'public',
    status: 'available',
    patient_name: '',
    notes: '',
});

const lockedDoctor = computed<OrganizerDoctorOption | null>(() => {
    if (!props.lockedDoctorId) {
        return null;
    }

    return (
        props.availableDoctors.find((doc) => doc.id === props.lockedDoctorId) ??
        null
    );
});

const isDoctorLockedByPersonalMode = computed<boolean>(() =>
    Boolean(!props.slot && props.lockedDoctorId && lockedDoctor.value),
);

const isSpecialtyAutoResolved = computed<boolean>(() =>
    Boolean(!props.slot && props.availableSpecialties.length === 1),
);

const selectableRooms = computed<AvailableConsultingRoomOption[]>(() =>
    availableRooms.value.filter((room) => room.id !== null),
);

type SlotResolvedContextItem = {
    key: 'specialty' | 'doctor';
    label: string;
    value: string;
    locked?: boolean;
};

const resolvedContextItems = computed<SlotResolvedContextItem[]>(() => {
    if (props.slot) {
        return [];
    }

    const items: SlotResolvedContextItem[] = [];

    if (isSpecialtyAutoResolved.value && props.availableSpecialties[0]) {
        items.push({
            key: 'specialty',
            label: 'Especialidad',
            value: props.availableSpecialties[0].name,
        });
    }

    if (isDoctorLockedByPersonalMode.value && lockedDoctor.value) {
        items.push({
            key: 'doctor',
            label: 'Doctor',
            value: lockedDoctor.value.name,
            locked: true,
        });
    }

    return items;
});

function autoPreselectSingleRoom(): void {
    if (
        props.slot ||
        form.slot_type !== 'attention' ||
        form.consulting_room_id !== NONE_VALUE ||
        selectableRooms.value.length !== 1
    ) {
        return;
    }

    form.consulting_room_id = String(selectableRooms.value[0].id);
}

async function fetchAvailableRooms(): Promise<void> {
    if (!props.open || !form.slot_date || !form.start_time || !form.end_time) {
        return;
    }

    if (roomAbortController) {
        roomAbortController.abort();
    }
    roomAbortController = new AbortController();
    const seq = ++roomRequestSeq;
    loadingRooms.value = true;
    roomsLoadError.value = null;

    const params = new URLSearchParams({
        slot_date: form.slot_date,
        start_time: form.start_time,
        end_time: form.end_time,
    });

    const branchId = props.slot?.ambulatoryId ?? props.defaultAmbulatoryId;
    if (branchId) {
        params.set('ambulatory_id', String(branchId));
    }

    if (props.slot) {
        params.set('ignore_slot_id', String(props.slot.id));
    }

    try {
        const response = await fetch(
            `${availableConsultingRoomsRoute().url}?${params.toString()}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: roomAbortController.signal,
            },
        );

        if (!response.ok || seq !== roomRequestSeq) {
            if (seq === roomRequestSeq && !response.ok) {
                roomsLoadError.value =
                    'No se pudieron cargar los consultorios disponibles. Intenta nuevamente.';
            }

            return;
        }

        const payload =
            (await response.json()) as AvailableConsultingRoomsResponse;
        availableRooms.value = payload.rooms ?? [];
        occupiedRoomsCount.value = Number(payload.occupiedCount ?? 0);
        totalActiveRooms.value = Number(payload.totalActive ?? 0);

        if (
            form.consulting_room_id !== NONE_VALUE &&
            !selectableRooms.value.some(
                (room) => String(room.id) === form.consulting_room_id,
            )
        ) {
            form.consulting_room_id = NONE_VALUE;
            roomResetNotice.value =
                'El consultorio elegido está ocupado en este horario y se restableció.';
        }

        autoPreselectSingleRoom();
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        if (seq === roomRequestSeq) {
            roomsLoadError.value =
                'No se pudieron cargar los consultorios disponibles. Intenta nuevamente.';
        }
    } finally {
        if (seq === roomRequestSeq) {
            loadingRooms.value = false;
        }
    }
}

function scheduleFetchAvailableRooms(immediate = false): void {
    if (roomDebounceTimer) {
        clearTimeout(roomDebounceTimer);
        roomDebounceTimer = null;
    }

    if (immediate) {
        void fetchAvailableRooms();

        return;
    }

    roomDebounceTimer = setTimeout(() => {
        void fetchAvailableRooms();
    }, 150);
}

onBeforeUnmount(() => {
    if (roomDebounceTimer) {
        clearTimeout(roomDebounceTimer);
    }
    if (roomAbortController) {
        roomAbortController.abort();
    }
});

watch(
    () =>
        [
            props.open,
            props.slot?.id ?? null,
            props.createDraft?.date ?? null,
            props.createDraft?.startTime ?? null,
            props.lockedDoctorId,
        ] as const,
    ([isOpen]) => {
        if (!isOpen) {
            return;
        }
        form.clearErrors();
        roomResetNotice.value = null;
        roomsLoadError.value = null;

        if (props.slot) {
            form.medical_specialty_id = String(props.slot.medicalSpecialtyId);
            form.doctor_id = props.slot.doctorId
                ? String(props.slot.doctorId)
                : NONE_VALUE;
            form.consulting_room_id = props.slot.consultingRoomId
                ? String(props.slot.consultingRoomId)
                : NONE_VALUE;
            form.slot_date = props.slot.slotDate;
            form.start_time = props.slot.startTime;
            form.end_time = props.slot.endTime;
            form.slot_type = props.slot.slotType;
            form.visibility = props.slot.visibility;
            form.status = props.slot.status;
            form.patient_name = props.slot.patientName ?? '';
            form.notes = props.slot.notes ?? '';
        } else if (props.createDraft) {
            const preferredDoctor =
                lockedDoctor.value ??
                (props.defaultDoctorId
                    ? (props.availableDoctors.find(
                          (doc) => doc.id === props.defaultDoctorId,
                      ) ?? null)
                    : null);
            const preferredSpecialty =
                props.availableSpecialties.length === 1
                    ? props.availableSpecialties[0]
                    : preferredDoctor
                      ? (props.availableSpecialties.find((spec) =>
                            preferredDoctor.specialtyIds.includes(spec.id),
                        ) ?? props.availableSpecialties[0])
                      : props.availableSpecialties[0];

            form.medical_specialty_id =
                preferredSpecialty !== undefined
                    ? String(preferredSpecialty.id)
                    : '';
            form.doctor_id = preferredDoctor
                ? String(preferredDoctor.id)
                : NONE_VALUE;
            form.consulting_room_id = NONE_VALUE;
            form.slot_date = props.createDraft.date;
            form.start_time = props.createDraft.startTime;
            form.end_time = addMinutes(props.createDraft.startTime, 30);
            form.slot_type = 'attention';
            form.visibility = 'public';
            form.status = 'available';
            form.patient_name = '';
            form.notes = '';
        }

        scheduleFetchAvailableRooms(true);
    },
    { immediate: true },
);

watch(
    () => form.slot_type,
    (nextType) => {
        if (nextType === 'attention') {
            autoPreselectSingleRoom();
        }
    },
);

watch(
    () => [form.slot_date, form.start_time, form.end_time] as const,
    () => {
        if (props.open) {
            scheduleFetchAvailableRooms(false);
        }
    },
);

watch(
    () => form.consulting_room_id,
    (val) => {
        if (val !== NONE_VALUE) {
            roomResetNotice.value = null;
        }
    },
);

function submit(): void {
    if (props.slot) {
        form.transform((data) => ({
            ...data,
            doctor_id: data.doctor_id === NONE_VALUE ? '' : data.doctor_id,
            consulting_room_id:
                data.consulting_room_id === NONE_VALUE
                    ? ''
                    : data.consulting_room_id,
        })).patch(updateSlotRoute({ slot: props.slot.id }).url, {
            preserveScroll: true,
            onSuccess: () => emit('success'),
        });

        return;
    }

    form.transform((data) => ({
        ...data,
        doctor_id: data.doctor_id === NONE_VALUE ? '' : data.doctor_id,
        consulting_room_id:
            data.consulting_room_id === NONE_VALUE
                ? ''
                : data.consulting_room_id,
    })).post(storeSlotRoute().url, {
        preserveScroll: true,
        onSuccess: () => emit('success'),
    });
}

function removeSlot(): void {
    if (!props.slot) {
        return;
    }

    router.delete(destroySlotRoute({ slot: props.slot.id }).url, {
        preserveScroll: true,
        onSuccess: () => emit('success'),
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="slot-sheet-content overflow-y-auto">
            <SheetHeader>
                <SheetTitle>
                    {{ slot ? 'Editar Bloque Horario' : 'Nuevo Bloque Horario' }}
                </SheetTitle>
                <SheetDescription>
                    {{
                        slot
                            ? 'Ajusta el horario, visibilidad Público/Privado, tipo de bloque o estado del cupo.'
                            : 'Agrega un cupo individual de atención médica o un bloque de descanso directamente en la línea de tiempo.'
                    }}
                </SheetDescription>
            </SheetHeader>

            <form
                class="d-flex flex-column gap-3 px-4 pt-3"
                @submit.prevent="submit"
            >
                <!-- Tipo de bloque -->
                <div class="slot-toggle-grid" role="group" aria-label="Tipo de bloque">
                    <button
                        type="button"
                        class="slot-toggle-btn"
                        :class="{ 'is-primary': form.slot_type === 'attention' }"
                        :aria-pressed="form.slot_type === 'attention'"
                        @click="form.slot_type = 'attention'"
                    >
                        <Stethoscope :size="15" aria-hidden="true" />
                        <span>Atención médica</span>
                    </button>
                    <button
                        type="button"
                        class="slot-toggle-btn"
                        :class="{ 'is-neutral': form.slot_type === 'break' }"
                        :aria-pressed="form.slot_type === 'break'"
                        @click="form.slot_type = 'break'"
                    >
                        <Coffee :size="15" aria-hidden="true" />
                        <span>Descanso</span>
                    </button>
                </div>

                <!-- Resumen compacto en creación para campos auto-resueltos / bloqueados -->
                <div
                    v-if="!slot && resolvedContextItems.length > 0"
                    class="slot-context-card d-flex flex-column gap-2"
                    aria-label="Contexto del bloque horario"
                >
                    <div
                        class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                    >
                        <span class="clinic-text-xs fw-semibold text-body">
                            Preseleccionado automáticamente
                        </span>
                        <span
                            v-if="isDoctorLockedByPersonalMode"
                            class="slot-context-badge"
                        >
                            <Lock :size="12" aria-hidden="true" />
                            <span>Agenda personal</span>
                        </span>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <span
                            v-for="item in resolvedContextItems"
                            :key="item.key"
                            class="slot-context-pill"
                            :class="{ 'is-locked': item.locked }"
                        >
                            <Lock
                                v-if="item.locked"
                                :size="11"
                                aria-hidden="true"
                            />
                            <span class="slot-context-pill-label">
                                {{ item.label }}:
                            </span>
                            <span class="fw-semibold">{{ item.value }}</span>
                        </span>
                    </div>

                    <InputError
                        v-if="isSpecialtyAutoResolved"
                        :message="form.errors.medical_specialty_id"
                    />
                    <InputError
                        v-if="isDoctorLockedByPersonalMode"
                        :message="form.errors.doctor_id"
                    />
                </div>

                <!-- Especialidad (en creación, cuando hay más de una) -->
                <div
                    v-if="!slot && !isSpecialtyAutoResolved"
                    class="d-flex flex-column gap-1"
                >
                    <Label for="slot-specialty">
                        Especialidad Médica
                        <span class="text-danger">*</span>
                    </Label>
                    <Select v-model="form.medical_specialty_id">
                        <SelectTrigger id="slot-specialty" class="w-100">
                            <SelectValue placeholder="Seleccione especialidad" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="spec in availableSpecialties"
                                :key="spec.id"
                                :value="String(spec.id)"
                            >
                                {{ spec.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.medical_specialty_id" />
                </div>

                <div class="row g-3">
                    <div
                        v-if="!isDoctorLockedByPersonalMode"
                        class="col-12 col-sm-6 d-flex flex-column gap-1"
                    >
                        <Label for="slot-doctor">Doctor (opcional)</Label>
                        <Select v-model="form.doctor_id">
                            <SelectTrigger id="slot-doctor" class="w-100">
                                <SelectValue placeholder="Sin doctor" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NONE_VALUE">
                                    Sin doctor específico
                                </SelectItem>
                                <SelectItem
                                    v-for="doc in availableDoctors"
                                    :key="doc.id"
                                    :value="String(doc.id)"
                                >
                                    {{ doc.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.doctor_id" />
                    </div>

                    <div
                        :class="[
                            isDoctorLockedByPersonalMode
                                ? 'col-12'
                                : 'col-12 col-sm-6',
                            'd-flex flex-column gap-1',
                        ]"
                    >
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <Label for="slot-room">Consultorio</Label>
                            <span
                                v-if="loadingRooms"
                                class="d-inline-flex align-items-center gap-1 clinic-text-xs text-body-secondary"
                            >
                                <Loader2 :size="12" class="slot-spin" aria-hidden="true" />
                                <span>Verificando...</span>
                            </span>
                            <span
                                v-else-if="totalActiveRooms > 0"
                                class="clinic-text-xs fw-medium clinic-tabular"
                                :class="
                                    selectableRooms.length === 0
                                        ? 'text-danger'
                                        : 'text-primary'
                                "
                            >
                                {{ selectableRooms.length }}/{{
                                    totalActiveRooms
                                }}
                                libre(s)
                            </span>
                        </div>
                        <Select
                            v-model="form.consulting_room_id"
                            :disabled="loadingRooms"
                        >
                            <SelectTrigger id="slot-room" class="w-100">
                                <SelectValue
                                    placeholder="Consultorio disponible"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NONE_VALUE">
                                    Sin consultorio
                                </SelectItem>
                                <SelectItem
                                    v-for="room in selectableRooms"
                                    :key="String(room.id)"
                                    :value="String(room.id)"
                                >
                                    <span class="d-inline-flex align-items-center gap-1">
                                        <Building2
                                            :size="13"
                                            class="text-body-secondary"
                                            aria-hidden="true"
                                        />
                                        <span class="font-monospace clinic-text-xs">
                                            {{ room.code }}
                                        </span>
                                        <span>· {{ room.name }}</span>
                                    </span>
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="roomsLoadError"
                            class="clinic-text-xs text-danger mb-0"
                            role="alert"
                        >
                            {{ roomsLoadError }}
                        </p>
                        <p
                            v-else-if="roomResetNotice"
                            class="clinic-text-xs text-warning-emphasis mb-0"
                        >
                            {{ roomResetNotice }}
                        </p>
                        <p
                            v-else-if="!loadingRooms && occupiedRoomsCount > 0"
                            class="clinic-text-xs text-body-secondary clinic-tabular mb-0"
                        >
                            {{ occupiedRoomsCount }} ocupado(s) en este horario.
                        </p>
                        <InputError
                            :message="form.errors.consulting_room_id"
                        />
                    </div>
                </div>

                <div class="d-flex flex-column gap-1">
                    <Label for="slot-date">Fecha</Label>
                    <Input
                        id="slot-date"
                        name="slot_date"
                        type="date"
                        v-model="form.slot_date"
                        required
                    />
                    <InputError :message="form.errors.slot_date" />
                </div>

                <div class="row g-3">
                    <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                        <Label for="slot-start">Hora inicio</Label>
                        <Select v-model="form.start_time">
                            <SelectTrigger id="slot-start" class="w-100">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="t in TIME_OPTIONS"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.start_time" />
                    </div>
                    <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                        <Label for="slot-end">Hora fin</Label>
                        <Select v-model="form.end_time">
                            <SelectTrigger id="slot-end" class="w-100">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="t in TIME_OPTIONS"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.end_time" />
                    </div>
                </div>

                <template v-if="form.slot_type === 'attention'">
                    <div class="d-flex flex-column gap-2">
                        <Label>Tipo de cupo (Visibilidad)</Label>
                        <div class="slot-toggle-grid" role="group" aria-label="Visibilidad del bloque">
                            <button
                                type="button"
                                class="slot-toggle-btn"
                                :class="{
                                    'is-primary': form.visibility === 'public',
                                }"
                                :aria-pressed="form.visibility === 'public'"
                                @click="form.visibility = 'public'"
                            >
                                <Globe :size="14" aria-hidden="true" />
                                <span>Público</span>
                            </button>
                            <button
                                type="button"
                                class="slot-toggle-btn"
                                :class="{
                                    'is-warning': form.visibility === 'private',
                                }"
                                :aria-pressed="form.visibility === 'private'"
                                @click="form.visibility = 'private'"
                            >
                                <Lock :size="14" aria-hidden="true" />
                                <span>Privado</span>
                            </button>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                            <Label for="slot-status">Estado</Label>
                            <Select v-model="form.status">
                                <SelectTrigger id="slot-status" class="w-100">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="opt in availableStatuses"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                            <Label for="slot-patient">
                                Paciente (si está reservado)
                            </Label>
                            <Input
                                id="slot-patient"
                                name="patient_name"
                                v-model="form.patient_name"
                                placeholder="Nombre del paciente..."
                            />
                        </div>
                    </div>
                </template>

                <div class="d-flex flex-column gap-1">
                    <Label for="slot-notes">Notas</Label>
                    <textarea
                        id="slot-notes"
                        name="notes"
                        v-model="form.notes"
                        placeholder="Observaciones del bloque o cita..."
                        class="crud-textarea slot-textarea"
                    />
                    <InputError :message="form.errors.notes" />
                </div>

                <SheetFooter
                    class="crud-sheet-footer d-flex flex-row align-items-center justify-content-between gap-2"
                >
                    <Button
                        v-if="slot"
                        type="button"
                        variant="ghost"
                        class="text-danger"
                        @click="removeSlot"
                    >
                        <Trash :size="15" aria-hidden="true" />
                        <span>Eliminar</span>
                    </Button>
                    <div class="ms-auto d-flex align-items-center gap-2">
                        <SheetClose as-child>
                            <Button type="button" variant="outline">
                                Cancelar
                            </Button>
                        </SheetClose>
                        <Button type="submit" :disabled="form.processing">
                            {{ slot ? 'Guardar cambios' : 'Crear bloque' }}
                        </Button>
                    </div>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>

<style>
.slot-sheet-content {
    max-width: 32rem;
}
</style>

<style scoped>
.slot-context-card {
    padding: 0.7rem 0.85rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
}

.slot-context-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.5rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.slot-context-pill {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.3rem;
    padding: 0.25rem 0.6rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
    font-size: var(--clinic-text-xs);
}

.slot-context-pill.is-locked {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.slot-context-pill-label {
    color: var(--bs-secondary-color);
}

.slot-toggle-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
}

.slot-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.5rem;
    padding: 0.45rem 0.75rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.slot-toggle-btn:hover {
    color: var(--bs-body-color);
    border-color: var(--bs-primary-border-subtle);
}

.slot-toggle-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.slot-toggle-btn:active {
    transform: scale(0.985);
}

.slot-toggle-btn.is-primary {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.slot-toggle-btn.is-warning {
    border-color: var(--bs-warning);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.slot-toggle-btn.is-neutral {
    border-color: var(--bs-primary);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

.slot-textarea {
    min-height: 4.75rem;
}

@keyframes slot-spin {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

.slot-spin {
    animation: slot-spin 0.8s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
    .slot-toggle-btn {
        transition: none;
    }

    .slot-toggle-btn:active {
        transform: none;
    }

    .slot-spin {
        animation: none;
    }
}
</style>
