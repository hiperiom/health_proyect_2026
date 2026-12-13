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
    }>(),
    {
        defaultDoctorId: null,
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

    const params = new URLSearchParams({
        slot_date: form.slot_date,
        start_time: form.start_time,
        end_time: form.end_time,
    });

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
            return;
        }

        const payload =
            (await response.json()) as AvailableConsultingRoomsResponse;
        availableRooms.value = payload.rooms ?? [];
        occupiedRoomsCount.value = Number(payload.occupiedCount ?? 0);
        totalActiveRooms.value = Number(payload.totalActive ?? 0);

        if (
            form.consulting_room_id !== NONE_VALUE &&
            !availableRooms.value.some(
                (room) => String(room.id) === form.consulting_room_id,
            )
        ) {
            form.consulting_room_id = NONE_VALUE;
            roomResetNotice.value =
                'El consultorio elegido está ocupado en este horario y se restableció.';
        }
    } catch {
        // Ignore aborted requests.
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
    () => [props.open, props.slot?.id ?? null, props.createDraft?.date ?? null, props.createDraft?.startTime ?? null] as const,
    ([isOpen]) => {
        if (!isOpen) return;
        form.clearErrors();
        roomResetNotice.value = null;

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
            const preferredDoctor = props.defaultDoctorId
                ? (props.availableDoctors.find(
                      (doc) => doc.id === props.defaultDoctorId,
                  ) ?? null)
                : null;
            const preferredSpecialty = preferredDoctor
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
        })).patch(updateSlotRoute(props.slot.id).url, {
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
    if (!props.slot) return;

    router.delete(destroySlotRoute(props.slot.id).url, {
        preserveScroll: true,
        onSuccess: () => emit('success'),
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="overflow-y-auto sm:max-w-lg">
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

            <form class="space-y-4 px-4 pt-4" @submit.prevent="submit">
                <!-- Tipo de bloque -->
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
                        :class="
                            form.slot_type === 'attention'
                                ? 'border-primary bg-primary/10 text-primary'
                                : 'border-border bg-card text-muted-foreground hover:text-foreground'
                        "
                        @click="form.slot_type = 'attention'"
                    >
                        <Stethoscope class="size-4" />
                        Atención médica
                    </button>
                    <button
                        type="button"
                        class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
                        :class="
                            form.slot_type === 'break'
                                ? 'border-primary bg-muted text-foreground'
                                : 'border-border bg-card text-muted-foreground hover:text-foreground'
                        "
                        @click="form.slot_type = 'break'"
                    >
                        <Coffee class="size-4" />
                        Descanso
                    </button>
                </div>

                <!-- Especialidad (en creación) -->
                <div v-if="!slot" class="grid gap-2">
                    <Label for="slot-specialty">
                        Especialidad Médica
                        <span class="text-destructive">*</span>
                    </Label>
                    <Select v-model="form.medical_specialty_id">
                        <SelectTrigger id="slot-specialty" class="w-full">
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

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="slot-doctor">Doctor (opcional)</Label>
                        <Select v-model="form.doctor_id">
                            <SelectTrigger id="slot-doctor" class="w-full">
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
                    </div>
                    <div class="grid gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <Label for="slot-room">Consultorio</Label>
                            <span
                                v-if="loadingRooms"
                                class="inline-flex items-center gap-1 text-[11px] text-muted-foreground"
                            >
                                <Loader2 class="size-3 animate-spin" />
                                Verificando...
                            </span>
                            <span
                                v-else-if="totalActiveRooms > 0"
                                class="text-[11px] font-medium tabular-nums"
                                :class="
                                    availableRooms.length === 0
                                        ? 'text-destructive'
                                        : 'text-primary'
                                "
                            >
                                {{ availableRooms.length }}/{{
                                    totalActiveRooms
                                }}
                                libre(s)
                            </span>
                        </div>
                        <Select
                            v-model="form.consulting_room_id"
                            :disabled="loadingRooms"
                        >
                            <SelectTrigger id="slot-room" class="w-full">
                                <SelectValue
                                    placeholder="Consultorio disponible"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NONE_VALUE">
                                    Sin consultorio
                                </SelectItem>
                                <SelectItem
                                    v-for="room in availableRooms"
                                    :key="room.id"
                                    :value="String(room.id)"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <Building2
                                            class="size-3.5 text-muted-foreground"
                                        />
                                        <span class="font-mono text-xs">
                                            {{ room.code }}
                                        </span>
                                        <span>· {{ room.name }}</span>
                                    </span>
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="roomResetNotice"
                            class="text-[11px] text-amber-700 dark:text-amber-300"
                        >
                            {{ roomResetNotice }}
                        </p>
                        <p
                            v-else-if="
                                !loadingRooms && occupiedRoomsCount > 0
                            "
                            class="text-[11px] text-muted-foreground tabular-nums"
                        >
                            {{ occupiedRoomsCount }} ocupado(s) en este horario.
                        </p>
                        <InputError
                            :message="form.errors.consulting_room_id"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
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

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="slot-start">Hora inicio</Label>
                        <Select v-model="form.start_time">
                            <SelectTrigger id="slot-start" class="w-full">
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
                    <div class="grid gap-2">
                        <Label for="slot-end">Hora fin</Label>
                        <Select v-model="form.end_time">
                            <SelectTrigger id="slot-end" class="w-full">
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
                    <div class="space-y-2">
                        <Label>Tipo de cupo (Visibilidad)</Label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
                                :class="
                                    form.visibility === 'public'
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                "
                                @click="form.visibility = 'public'"
                            >
                                <Globe class="size-3.5" />
                                Público
                            </button>
                            <button
                                type="button"
                                class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
                                :class="
                                    form.visibility === 'private'
                                        ? 'border-amber-500 bg-amber-500/15 text-amber-800 dark:text-amber-300'
                                        : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                "
                                @click="form.visibility = 'private'"
                            >
                                <Lock class="size-3.5" />
                                Privado
                            </button>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="slot-status">Estado</Label>
                            <Select v-model="form.status">
                                <SelectTrigger id="slot-status" class="w-full">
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

                        <div class="grid gap-2">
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

                <div class="grid gap-2">
                    <Label for="slot-notes">Notas</Label>
                    <textarea
                        id="slot-notes"
                        name="notes"
                        v-model="form.notes"
                        placeholder="Observaciones del bloque o cita..."
                        class="crud-textarea min-h-[76px]"
                    />
                    <InputError :message="form.errors.notes" />
                </div>

                <SheetFooter
                    class="flex-row items-center justify-between gap-2 border-t border-border pt-4"
                >
                    <Button
                        v-if="slot"
                        type="button"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        @click="removeSlot"
                    >
                        <Trash class="size-4" />
                        Eliminar
                    </Button>
                    <div class="ml-auto flex items-center gap-2">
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
