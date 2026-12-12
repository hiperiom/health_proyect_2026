<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    Activity,
    Baby,
    Bone,
    Brain,
    Building2,
    Coffee,
    Ear,
    Eye,
    FlaskConical,
    Globe,
    Heart,
    HeartHandshake,
    HeartPulse,
    Loader2,
    Lock,
    Microscope,
    Pill,
    Scissors,
    ShieldPlus,
    Smile,
    Sparkles,
    Stethoscope,
    Users,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import SelectableCardCarousel from '@/components/appointment_organizer/SelectableCardCarousel.vue';
import type { CarouselCardItem } from '@/components/appointment_organizer/SelectableCardCarousel.vue';
import InputError from '@/components/InputError.vue';
import { getInitials } from '@/composables/useInitials';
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
import { store as storeScheduleRoute } from '@/routes/appointment-organizer/schedules';
import type {
    AppointmentModalityValue,
    AvailableConsultingRoomOption,
    AvailableConsultingRoomsResponse,
    OrganizerDoctorOption,
    OrganizerOption,
    OrganizerSpecialtyOption,
    ShiftPresetOption,
} from '@/types/appointment_organizer';

const props = defineProps<{
    open: boolean;
    defaultDate: string;
    availableSpecialties: OrganizerSpecialtyOption[];
    availableDoctors: OrganizerDoctorOption[];
    availablePeriods: OrganizerOption[];
    availableShiftPresets: ShiftPresetOption[];
}>();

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

const WEEK_DAYS = [
    { iso: 1, short: 'Lun', weekend: false },
    { iso: 2, short: 'Mar', weekend: false },
    { iso: 3, short: 'Mié', weekend: false },
    { iso: 4, short: 'Jue', weekend: false },
    { iso: 5, short: 'Vie', weekend: false },
    { iso: 6, short: 'Sáb', weekend: true },
    { iso: 7, short: 'Dom', weekend: true },
];

const hasBreak = ref(true);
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
    period_type: string;
    start_date: string;
    shift_preset: string;
    start_time: string;
    end_time: string;
    break_start_time: string;
    break_end_time: string;
    patients_per_hour: number;
    visibility: 'public' | 'private';
    appointment_modality: AppointmentModalityValue;
    modality_preset:
        | '100_percent'
        | 'split_50'
        | 'morning_video'
        | 'afternoon_video'
        | 'custom';
    secondary_modality: AppointmentModalityValue;
    slot_modalities: Record<string, AppointmentModalityValue>;
    work_days: number[];
    notes: string;
}>({
    medical_specialty_id: '',
    doctor_id: NONE_VALUE,
    consulting_room_id: NONE_VALUE,
    period_type: 'weekly',
    start_date: props.defaultDate,
    shift_preset: 'full_day',
    start_time: '08:00',
    end_time: '16:00',
    break_start_time: '12:00',
    break_end_time: '13:00',
    patients_per_hour: 2,
    visibility: 'public',
    appointment_modality: 'in_person',
    modality_preset: '100_percent',
    secondary_modality: 'video',
    slot_modalities: {},
    work_days: [1, 2, 3, 4, 5],
    notes: '',
});

async function fetchAvailableRooms(): Promise<void> {
    if (!props.open || !form.start_date || !form.start_time || !form.end_time) {
        return;
    }

    if (roomAbortController) {
        roomAbortController.abort();
    }
    roomAbortController = new AbortController();
    const seq = ++roomRequestSeq;
    loadingRooms.value = true;

    const params = new URLSearchParams({
        start_date: form.start_date,
        period_type: form.period_type,
        start_time: form.start_time,
        end_time: form.end_time,
        work_days: form.work_days.join(','),
    });

    if (form.medical_specialty_id !== '') {
        params.set('medical_specialty_id', form.medical_specialty_id);
    }
    if (form.doctor_id !== '' && form.doctor_id !== NONE_VALUE) {
        params.set('doctor_id', form.doctor_id);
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
                'El consultorio elegido ya está ocupado en este horario y fue restablecido.';
        }
    } catch {
        // Ignore aborted fetches when inputs change rapidly.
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
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.clearErrors();
            roomResetNotice.value = null;
            form.start_date = props.defaultDate;
            if (
                form.medical_specialty_id === '' &&
                props.availableSpecialties.length > 0
            ) {
                form.medical_specialty_id = String(
                    props.availableSpecialties[0].id,
                );
            }
            scheduleFetchAvailableRooms(true);
        }
    },
);

watch(
    () =>
        [
            form.start_date,
            form.period_type,
            form.start_time,
            form.end_time,
            form.work_days.join(','),
            form.medical_specialty_id,
            form.doctor_id,
        ] as const,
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

const filteredDoctors = computed<OrganizerDoctorOption[]>(() => {
    if (form.medical_specialty_id === '') {
        return props.availableDoctors;
    }

    const specId = Number(form.medical_specialty_id);
    const matching = props.availableDoctors.filter((d) =>
        d.specialtyIds.includes(specId),
    );

    return matching.length > 0 ? matching : props.availableDoctors;
});

watch(
    () => form.medical_specialty_id,
    () => {
        if (
            form.doctor_id !== NONE_VALUE &&
            !filteredDoctors.value.some((d) => String(d.id) === form.doctor_id)
        ) {
            form.doctor_id = NONE_VALUE;
        }
    },
);

function resolveSpecialtyMeta(specialty: OrganizerSpecialtyOption): {
    icon: Component;
    subtitle: string;
} {
    const normalized = specialty.name
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

    if (normalized.includes('cardio')) {
        return { icon: Heart, subtitle: 'Corazón' };
    }
    if (normalized.includes('derma')) {
        return { icon: Smile, subtitle: 'Piel' };
    }
    if (normalized.includes('pediat')) {
        return { icon: Baby, subtitle: 'Niños' };
    }
    if (normalized.includes('trauma') || normalized.includes('ortoped')) {
        return { icon: Bone, subtitle: 'Huesos' };
    }
    if (normalized.includes('oftalm')) {
        return { icon: Eye, subtitle: 'Ojos' };
    }
    if (normalized.includes('neuro')) {
        return { icon: Brain, subtitle: 'Cerebro' };
    }
    if (normalized.includes('ginec') || normalized.includes('obstet')) {
        return { icon: HeartPulse, subtitle: 'Salud femenina' };
    }
    if (normalized.includes('otorrino')) {
        return { icon: Ear, subtitle: 'Oído y garganta' };
    }
    if (normalized.includes('psiquiat') || normalized.includes('psicolog')) {
        return { icon: HeartHandshake, subtitle: 'Salud mental' };
    }
    if (normalized.includes('cirug')) {
        return { icon: Scissors, subtitle: 'Quirúrgica' };
    }
    if (normalized.includes('odont')) {
        return { icon: Sparkles, subtitle: 'Salud dental' };
    }
    if (normalized.includes('oncolog') || normalized.includes('urgenc')) {
        return { icon: ShieldPlus, subtitle: 'Atención especializada' };
    }
    if (normalized.includes('patolog') || normalized.includes('laborat')) {
        return { icon: Microscope, subtitle: 'Diagnóstico' };
    }
    if (normalized.includes('interna')) {
        return { icon: Activity, subtitle: 'Medicina clínica' };
    }
    if (normalized.includes('endocrin') || normalized.includes('alerg')) {
        return { icon: Pill, subtitle: 'Clínica' };
    }

    const fallbackSubtitle = specialty.description?.trim()
        ? specialty.description.trim()
        : 'Especialidad médica';

    return { icon: Stethoscope, subtitle: fallbackSubtitle };
}

const specialtyCarouselItems = computed<CarouselCardItem[]>(() =>
    props.availableSpecialties.map((spec, index) => {
        const meta = resolveSpecialtyMeta(spec);

        return {
            value: String(spec.id),
            title: spec.name,
            subtitle: meta.subtitle,
            searchText: spec.description ?? '',
            imageUrl: spec.imageUrl,
            icon: meta.icon,
            tintIndex: index,
            isAvatar: false,
        };
    }),
);

const doctorCarouselItems = computed<CarouselCardItem[]>(() => {
    const neutralOption: CarouselCardItem = {
        value: NONE_VALUE,
        title: 'Sin doctor',
        subtitle: 'Por especialidad',
        searchText: 'sin doctor especifico especialidad cualquiera',
        icon: Users,
        isAvatar: true,
        isNeutral: true,
    };

    const doctors: CarouselCardItem[] = filteredDoctors.value.map(
        (doc, index) => ({
            value: String(doc.id),
            title: doc.name,
            subtitle:
                doc.specialtyNames?.[0] ??
                doc.licenseNumber ??
                'Médico especialista',
            searchText: `${(doc.specialtyNames ?? []).join(' ')} ${doc.licenseNumber ?? ''}`,
            imageUrl: doc.photoUrl,
            initials: getInitials(doc.name),
            tintIndex: index + 2,
            isAvatar: true,
        }),
    );

    return [neutralOption, ...doctors];
});

const doctorsBadgeText = computed<string>(() => {
    const count = filteredDoctors.value.length;

    return count === 1 ? '1 médico' : `${count} médicos`;
});

function applyShiftPreset(presetValue: string): void {
    form.shift_preset = presetValue;
    const preset = props.availableShiftPresets.find(
        (p) => p.value === presetValue,
    );
    if (!preset) {
        return;
    }

    form.start_time = preset.startTime;
    form.end_time = preset.endTime;

    if (preset.breakStartTime && preset.breakEndTime) {
        hasBreak.value = true;
        form.break_start_time = preset.breakStartTime;
        form.break_end_time = preset.breakEndTime;
    } else {
        hasBreak.value = false;
        form.break_start_time = '';
        form.break_end_time = '';
    }
}

function toggleWorkDay(iso: number): void {
    if (form.work_days.includes(iso)) {
        if (form.work_days.length > 1) {
            form.work_days = form.work_days.filter((d) => d !== iso);
        }
    } else {
        form.work_days = [...form.work_days, iso].sort((a, b) => a - b);
    }
}

function toMinutes(time: string): number {
    if (!time) return 0;
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
}

type DailyTurnPreviewItem = {
    queueNumber: number;
    startMin: number;
    shift: 'morning' | 'afternoon';
    modality: AppointmentModalityValue;
};

const dailyTurnWindows = computed<
    Array<{ queueNumber: number; startMin: number; shift: 'morning' | 'afternoon' }>
>(() => {
    const start = toMinutes(form.start_time);
    const end = toMinutes(form.end_time);
    if (end <= start) return [];

    const step = form.patients_per_hour === 2 ? 30 : 60;
    const brkStart = hasBreak.value ? toMinutes(form.break_start_time) : null;
    const brkEnd = hasBreak.value ? toMinutes(form.break_end_time) : null;

    const list: Array<{
        queueNumber: number;
        startMin: number;
        shift: 'morning' | 'afternoon';
    }> = [];
    let cursor = start;
    while (cursor + step <= end) {
        const next = cursor + step;
        if (
            brkStart !== null &&
            brkEnd !== null &&
            brkEnd > brkStart &&
            cursor < brkEnd &&
            next > brkStart
        ) {
            cursor = brkEnd;
            continue;
        }
        list.push({
            queueNumber: list.length + 1,
            startMin: cursor,
            shift: cursor < 720 ? 'morning' : 'afternoon',
        });
        cursor = next;
    }

    return list;
});

const slotsPerDayPreview = computed<number>(() => dailyTurnWindows.value.length);

function resolveTurnModalityPreview(
    queueNumber: number,
    total: number,
    startMin: number,
): AppointmentModalityValue {
    const explicit = form.slot_modalities[String(queueNumber)];
    if (explicit) {
        return explicit;
    }

    if (form.modality_preset === 'split_50') {
        const half = Math.ceil(total / 2);

        return queueNumber <= half
            ? form.appointment_modality
            : form.secondary_modality;
    }

    if (form.modality_preset === 'morning_video') {
        return startMin < 720 ? 'video' : form.appointment_modality;
    }

    if (form.modality_preset === 'afternoon_video') {
        return startMin >= 720 ? 'video' : form.appointment_modality;
    }

    return form.appointment_modality;
}

const dailyTurnsPreview = computed<DailyTurnPreviewItem[]>(() => {
    const total = dailyTurnWindows.value.length;

    return dailyTurnWindows.value.map((item) => ({
        ...item,
        modality: resolveTurnModalityPreview(
            item.queueNumber,
            total,
            item.startMin,
        ),
    }));
});

const modalityCountsPreview = computed(() => {
    const counts = { in_person: 0, video: 0, laboratory: 0 };
    for (const turn of dailyTurnsPreview.value) {
        counts[turn.modality] += 1;
    }

    return counts;
});

function applyModalityPreset(
    preset:
        | '100_in_person'
        | '100_video'
        | '100_laboratory'
        | 'split_50'
        | 'morning_video'
        | 'afternoon_video',
): void {
    form.slot_modalities = {};

    if (preset === '100_in_person') {
        form.appointment_modality = 'in_person';
        form.modality_preset = '100_percent';
    } else if (preset === '100_video') {
        form.appointment_modality = 'video';
        form.modality_preset = '100_percent';
    } else if (preset === '100_laboratory') {
        form.appointment_modality = 'laboratory';
        form.modality_preset = '100_percent';
    } else if (preset === 'split_50') {
        form.appointment_modality = 'in_person';
        form.secondary_modality = 'video';
        form.modality_preset = 'split_50';
    } else if (preset === 'morning_video') {
        form.appointment_modality = 'in_person';
        form.secondary_modality = 'video';
        form.modality_preset = 'morning_video';
    } else if (preset === 'afternoon_video') {
        form.appointment_modality = 'in_person';
        form.secondary_modality = 'video';
        form.modality_preset = 'afternoon_video';
    }
}

function cycleTurnModality(turn: DailyTurnPreviewItem): void {
    const order: AppointmentModalityValue[] = [
        'in_person',
        'video',
        'laboratory',
    ];
    const nextIdx = (order.indexOf(turn.modality) + 1) % order.length;
    const nextModality = order[nextIdx];

    const updated: Record<string, AppointmentModalityValue> = {};
    for (const item of dailyTurnsPreview.value) {
        updated[String(item.queueNumber)] =
            item.queueNumber === turn.queueNumber
                ? nextModality
                : item.modality;
    }

    form.modality_preset = 'custom';
    form.slot_modalities = updated;
}

function modalityShortLabel(modality: AppointmentModalityValue): string {
    if (modality === 'video') return 'Video';
    if (modality === 'laboratory') return 'Lab';

    return 'Presencial';
}

function submit(): void {
    const computedMap: Record<string, AppointmentModalityValue> = {};
    for (const turn of dailyTurnsPreview.value) {
        computedMap[String(turn.queueNumber)] = turn.modality;
    }

    form.transform((data) => ({
        ...data,
        doctor_id: data.doctor_id === NONE_VALUE ? '' : data.doctor_id,
        consulting_room_id:
            data.consulting_room_id === NONE_VALUE
                ? ''
                : data.consulting_room_id,
        break_start_time: hasBreak.value ? data.break_start_time : '',
        break_end_time: hasBreak.value ? data.break_end_time : '',
        slot_modalities: computedMap,
    })).post(storeScheduleRoute().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('notes');
            form.slot_modalities = {};
            form.modality_preset = '100_percent';
            form.appointment_modality = 'in_person';
            form.consulting_room_id = NONE_VALUE;
            roomResetNotice.value = null;
            emit('success');
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="overflow-y-auto sm:max-w-3xl">
            <SheetHeader>
                <SheetTitle>Nueva Agenda de Citas</SheetTitle>
                <SheetDescription>
                    Configura la especialidad obligatoria, período de
                    disponibilidad, turno, descanso, capacidad máxima (hasta 2
                    pacientes/hora) y días laborales.
                </SheetDescription>
            </SheetHeader>

            <form class="space-y-5 px-4 pt-4" @submit.prevent="submit">
                <!-- 1. Especialidad y Médico (Carruseles con buscador) -->
                <div class="space-y-4">
                    <h3
                        class="border-b border-border pb-1.5 text-sm font-semibold text-foreground"
                    >
                        1. Especialidad y Asignación
                    </h3>

                    <!-- Carrusel 1: Especialidad Médica -->
                    <div class="space-y-1">
                        <SelectableCardCarousel
                            v-model="form.medical_specialty_id"
                            :items="specialtyCarouselItems"
                            label="Selecciona especialidad"
                            :required="true"
                            input-id="schedule-specialty-search"
                            search-placeholder="Buscar especialidad..."
                            empty-message="No se encontraron especialidades con ese nombre."
                        />
                        <InputError
                            :message="form.errors.medical_specialty_id"
                        />
                    </div>

                    <!-- Carrusel 2: Médicos (debajo de Especialidad) -->
                    <div
                        class="space-y-1 border-t border-border/70 pt-3.5"
                    >
                        <SelectableCardCarousel
                            v-model="form.doctor_id"
                            :items="doctorCarouselItems"
                            label="Selecciona médico (opcional)"
                            input-id="schedule-doctor-search"
                            search-placeholder="Buscar médico o matrícula..."
                            empty-message="No se encontraron médicos con ese filtro."
                            :badge-text="doctorsBadgeText"
                        />
                        <InputError :message="form.errors.doctor_id" />
                    </div>

                    <div class="border-t border-border/70 pt-3.5">
                        <div class="grid gap-2">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="schedule-room">
                                    Consultorio (disponibles)
                                </Label>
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
                                <SelectTrigger
                                    id="schedule-room"
                                    class="w-full"
                                >
                                    <SelectValue
                                        placeholder="Seleccione consultorio disponible"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="NONE_VALUE">
                                        Sin consultorio asignado
                                    </SelectItem>
                                    <SelectItem
                                        v-for="room in availableRooms"
                                        :key="room.id"
                                        :value="String(room.id)"
                                    >
                                        <span class="inline-flex items-center gap-1.5">
                                            <Building2
                                                class="size-3.5 text-muted-foreground"
                                            />
                                            <span class="font-mono text-xs">
                                                {{ room.code }}
                                            </span>
                                            <span>· {{ room.name }}</span>
                                            <span
                                                v-if="room.floor"
                                                class="text-xs text-muted-foreground"
                                            >
                                                ({{ room.floor }})
                                            </span>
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
                                    !loadingRooms &&
                                    totalActiveRooms > 0 &&
                                    availableRooms.length === 0
                                "
                                class="text-[11px] text-destructive"
                            >
                                Todos los consultorios están comprometidos en el
                                día y horario seleccionados.
                            </p>
                            <p
                                v-else-if="
                                    !loadingRooms && occupiedRoomsCount > 0
                                "
                                class="text-[11px] text-muted-foreground tabular-nums"
                            >
                                Solo se muestran consultorios libres ·
                                {{ occupiedRoomsCount }} ocupado(s) en este
                                horario.
                            </p>
                            <InputError
                                :message="form.errors.consulting_room_id"
                            />
                        </div>
                    </div>
                </div>

                <!-- 2. Período y Días Laborables -->
                <div class="space-y-3">
                    <h3
                        class="border-b border-border pb-1.5 text-sm font-semibold text-foreground"
                    >
                        2. Período y Días Laborables
                    </h3>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="schedule-period">
                                Período de generación
                                <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.period_type">
                                <SelectTrigger
                                    id="schedule-period"
                                    class="w-full"
                                >
                                    <SelectValue placeholder="Seleccione" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="period in availablePeriods"
                                        :key="period.value"
                                        :value="period.value"
                                    >
                                        {{ period.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.period_type" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="schedule-start-date">
                                Fecha de inicio
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="schedule-start-date"
                                name="start_date"
                                type="date"
                                v-model="form.start_date"
                                required
                            />
                            <InputError :message="form.errors.start_date" />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <Label>Días hábiles</Label>
                            <span class="text-xs text-muted-foreground">
                                Lunes a Viernes por defecto · Fines de semana
                                opcionales
                            </span>
                        </div>
                        <div class="grid grid-cols-7 gap-1.5">
                            <button
                                v-for="day in WEEK_DAYS"
                                :key="day.iso"
                                type="button"
                                class="rounded-md border px-2 py-2 text-xs font-semibold transition-colors"
                                :class="
                                    form.work_days.includes(day.iso)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : day.weekend
                                          ? 'border-dashed border-border bg-muted/40 text-muted-foreground hover:border-primary/50 hover:text-foreground'
                                          : 'border-border bg-card text-muted-foreground hover:border-primary/50'
                                "
                                @click="toggleWorkDay(day.iso)"
                            >
                                {{ day.short }}
                            </button>
                        </div>
                        <InputError :message="form.errors.work_days" />
                    </div>
                </div>

                <!-- 3. Turno, Horario Base y Descanso -->
                <div class="space-y-3">
                    <h3
                        class="border-b border-border pb-1.5 text-sm font-semibold text-foreground"
                    >
                        3. Turno, Horario y Bloque de Descanso
                    </h3>

                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="preset in availableShiftPresets"
                            :key="preset.value"
                            type="button"
                            class="rounded-lg border px-3 py-2 text-left transition-colors"
                            :class="
                                form.shift_preset === preset.value
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:text-foreground'
                            "
                            @click="applyShiftPreset(preset.value)"
                        >
                            <p class="text-xs font-semibold">
                                {{ preset.label }}
                            </p>
                            <p class="text-[11px] opacity-80 tabular-nums">
                                {{ preset.startTime }} – {{ preset.endTime }}
                            </p>
                        </button>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="schedule-start-time">
                                Hora de inicio
                            </Label>
                            <Select v-model="form.start_time">
                                <SelectTrigger
                                    id="schedule-start-time"
                                    class="w-full"
                                >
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
                            <Label for="schedule-end-time">Hora de fin</Label>
                            <Select v-model="form.end_time">
                                <SelectTrigger
                                    id="schedule-end-time"
                                    class="w-full"
                                >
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

                    <!-- Bloque de descanso -->
                    <div
                        class="space-y-3 rounded-lg border border-border bg-muted/25 p-3"
                    >
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <Coffee
                                    class="size-4 text-muted-foreground"
                                />
                                <div>
                                    <Label for="schedule-has-break">
                                        Incluir bloque de descanso
                                    </Label>
                                    <p class="text-xs text-muted-foreground">
                                        Por defecto 1 hora al mediodía
                                        (12:00 PM – 1:00 PM).
                                    </p>
                                </div>
                            </div>
                            <button
                                id="schedule-has-break"
                                type="button"
                                role="switch"
                                :aria-checked="hasBreak"
                                aria-label="Incluir bloque de descanso"
                                class="status-switch"
                                :class="
                                    hasBreak
                                        ? 'bg-primary'
                                        : 'bg-muted-foreground/30'
                                "
                                @click="
                                    hasBreak = !hasBreak;
                                    if (hasBreak && !form.break_start_time) {
                                        form.break_start_time = '12:00';
                                        form.break_end_time = '13:00';
                                    }
                                "
                            >
                                <span
                                    class="status-switch-thumb"
                                    :class="
                                        hasBreak
                                            ? 'translate-x-4'
                                            : 'translate-x-0.5'
                                    "
                                />
                            </button>
                        </div>

                        <div
                            v-if="hasBreak"
                            class="grid gap-3 pt-1 sm:grid-cols-2"
                        >
                            <div class="grid gap-1.5">
                                <Label for="schedule-break-start">
                                    Inicio descanso
                                </Label>
                                <Select v-model="form.break_start_time">
                                    <SelectTrigger
                                        id="schedule-break-start"
                                        class="w-full bg-card"
                                    >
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
                                <InputError
                                    :message="form.errors.break_start_time"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="schedule-break-end">
                                    Fin descanso
                                </Label>
                                <Select v-model="form.break_end_time">
                                    <SelectTrigger
                                        id="schedule-break-end"
                                        class="w-full bg-card"
                                    >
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
                                <InputError
                                    :message="form.errors.break_end_time"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Capacidad y Visibilidad -->
                <div class="space-y-3">
                    <h3
                        class="border-b border-border pb-1.5 text-sm font-semibold text-foreground"
                    >
                        4. Capacidad de Cupos y Visibilidad
                    </h3>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label>
                                Pacientes por hora (máx. 2)
                                <span class="text-destructive">*</span>
                            </Label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="flex flex-col items-start rounded-lg border p-2.5 text-left transition-colors"
                                    :class="
                                        form.patients_per_hour === 1
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                    "
                                    @click="form.patients_per_hour = 1"
                                >
                                    <span
                                        class="flex items-center gap-1 text-xs font-semibold"
                                    >
                                        <Users class="size-3.5" />
                                        1 / hora
                                    </span>
                                    <span class="text-[11px] opacity-80">
                                        Citas de 60 min
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="flex flex-col items-start rounded-lg border p-2.5 text-left transition-colors"
                                    :class="
                                        form.patients_per_hour === 2
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                    "
                                    @click="form.patients_per_hour = 2"
                                >
                                    <span
                                        class="flex items-center gap-1 text-xs font-semibold"
                                    >
                                        <Users class="size-3.5" />
                                        2 / hora (Máx.)
                                    </span>
                                    <span class="text-[11px] opacity-80">
                                        Citas de 30 min
                                    </span>
                                </button>
                            </div>
                            <InputError
                                :message="form.errors.patients_per_hour"
                            />
                        </div>

                        <div class="space-y-2">
                            <Label>
                                Visibilidad de los cupos
                                <span class="text-destructive">*</span>
                            </Label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="flex flex-col items-start rounded-lg border p-2.5 text-left transition-colors"
                                    :class="
                                        form.visibility === 'public'
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                    "
                                    @click="form.visibility = 'public'"
                                >
                                    <span
                                        class="flex items-center gap-1 text-xs font-semibold"
                                    >
                                        <Globe class="size-3.5" />
                                        Público
                                    </span>
                                    <span class="text-[11px] opacity-80">
                                        Portal pacientes
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="flex flex-col items-start rounded-lg border p-2.5 text-left transition-colors"
                                    :class="
                                        form.visibility === 'private'
                                            ? 'border-amber-500 bg-amber-500/15 text-amber-800 dark:text-amber-300'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                    "
                                    @click="form.visibility = 'private'"
                                >
                                    <span
                                        class="flex items-center gap-1 text-xs font-semibold"
                                    >
                                        <Lock class="size-3.5" />
                                        Privado
                                    </span>
                                    <span class="text-[11px] opacity-80">
                                        Uso interno / VIP
                                    </span>
                                </button>
                            </div>
                            <InputError :message="form.errors.visibility" />
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border border-primary/30 bg-primary/5 px-3.5 py-2.5 text-xs"
                    >
                        <span class="text-muted-foreground">
                            Cupos por orden de llegada por día hábil (omitiendo
                            días no laborables):
                        </span>
                        <strong class="font-semibold text-primary tabular-nums">
                            {{ slotsPerDayPreview }} turno(s) numerado(s) (#1 –
                            #{{ slotsPerDayPreview }})
                        </strong>
                    </div>
                </div>

                <!-- 5. Distribución por Tipo de Cita y Números de Turno (Bootstrap 5.3.8 + CSS nativo) -->
                <div v-if="dailyTurnsPreview.length > 0" class="d-flex flex-column gap-3">
                    <div
                        class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom border-secondary-subtle pb-2"
                    >
                        <h3 class="clinic-text-sm fw-semibold text-body mb-0">
                            5. Tipo de Cita por Número de Turno (Orden de llegada)
                        </h3>
                        <div class="d-flex flex-wrap gap-1 clinic-text-xs clinic-tabular">
                            <span
                                class="badge rounded-pill bg-body-secondary text-body-emphasis"
                            >
                                Presencial: {{ modalityCountsPreview.in_person }}
                            </span>
                            <span
                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis"
                            >
                                Videollamada: {{ modalityCountsPreview.video }}
                            </span>
                            <span
                                class="badge rounded-pill bg-warning-subtle text-warning-emphasis"
                            >
                                Laboratorio: {{ modalityCountsPreview.laboratory }}
                            </span>
                        </div>
                    </div>

                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Usa un preset rápido (100%, 50%, solo mañana o solo tarde)
                        o haz clic en cada número de turno para elegir qué cupos
                        se atienden como <strong>Presencial</strong>,
                        <strong>Videollamada</strong> o
                        <strong>Entrega de Laboratorio</strong> sin choque entre
                        ellos.
                    </p>

                    <!-- Presets rápidos de distribución -->
                    <div class="d-flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill"
                            :class="
                                form.modality_preset === '100_percent' &&
                                form.appointment_modality === 'in_person'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="applyModalityPreset('100_in_person')"
                        >
                            100% Presencial
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill"
                            :class="
                                form.modality_preset === '100_percent' &&
                                form.appointment_modality === 'video'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="applyModalityPreset('100_video')"
                        >
                            100% Videollamada
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill"
                            :class="
                                form.modality_preset === '100_percent' &&
                                form.appointment_modality === 'laboratory'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="applyModalityPreset('100_laboratory')"
                        >
                            100% Laboratorio
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill"
                            :class="
                                form.modality_preset === 'split_50'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="applyModalityPreset('split_50')"
                        >
                            50% Presencial / 50% Video
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill"
                            :class="
                                form.modality_preset === 'morning_video'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="applyModalityPreset('morning_video')"
                        >
                            Solo mañana Video
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm rounded-pill"
                            :class="
                                form.modality_preset === 'afternoon_video'
                                    ? 'btn-primary'
                                    : 'btn-outline-secondary'
                            "
                            @click="applyModalityPreset('afternoon_video')"
                        >
                            Solo tarde Video
                        </button>
                    </div>

                    <!-- Grilla interactiva de números de turno -->
                    <div
                        class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3"
                    >
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                v-for="turn in dailyTurnsPreview"
                                :key="turn.queueNumber"
                                type="button"
                                class="btn btn-sm d-inline-flex align-items-center gap-1 clinic-tabular"
                                :class="
                                    turn.modality === 'video'
                                        ? 'btn-primary'
                                        : turn.modality === 'laboratory'
                                          ? 'btn-warning'
                                          : 'btn-outline-secondary'
                                "
                                :title="`Turno #${turn.queueNumber} (${turn.shift === 'morning' ? 'Mañana' : 'Tarde'}) — Clic para cambiar tipo`"
                                @click="cycleTurnModality(turn)"
                            >
                                <Video
                                    v-if="turn.modality === 'video'"
                                    :size="13"
                                    aria-hidden="true"
                                />
                                <FlaskConical
                                    v-else-if="turn.modality === 'laboratory'"
                                    :size="13"
                                    aria-hidden="true"
                                />
                                <Stethoscope
                                    v-else
                                    :size="13"
                                    aria-hidden="true"
                                />
                                <span class="fw-semibold"
                                    >#{{ turn.queueNumber }}</span
                                >
                                <span class="opacity-75">{{
                                    modalityShortLabel(turn.modality)
                                }}</span>
                            </button>
                        </div>
                    </div>

                    <InputError :message="form.errors.doctor_id" />
                </div>

                <SheetFooter class="crud-sheet-footer">
                    <SheetClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </SheetClose>
                    <Button
                        type="submit"
                        :disabled="form.processing || slotsPerDayPreview === 0"
                    >
                        Generar Agenda
                    </Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
