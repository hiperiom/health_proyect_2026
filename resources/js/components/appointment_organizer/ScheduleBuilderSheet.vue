<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Coffee, Globe, Lock, Users } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import { store as storeScheduleRoute } from '@/routes/appointment-organizer/schedules';
import type {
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

const form = useForm<{
    name: string;
    medical_specialty_id: string;
    doctor_id: string;
    consulting_room: string;
    period_type: string;
    start_date: string;
    shift_preset: string;
    start_time: string;
    end_time: string;
    break_start_time: string;
    break_end_time: string;
    patients_per_hour: number;
    visibility: 'public' | 'private';
    work_days: number[];
    notes: string;
}>({
    name: '',
    medical_specialty_id: '',
    doctor_id: NONE_VALUE,
    consulting_room: '',
    period_type: 'weekly',
    start_date: props.defaultDate,
    shift_preset: 'full_day',
    start_time: '08:00',
    end_time: '16:00',
    break_start_time: '12:00',
    break_end_time: '13:00',
    patients_per_hour: 2,
    visibility: 'public',
    work_days: [1, 2, 3, 4, 5],
    notes: '',
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.clearErrors();
            form.start_date = props.defaultDate;
            if (
                form.medical_specialty_id === '' &&
                props.availableSpecialties.length > 0
            ) {
                form.medical_specialty_id = String(
                    props.availableSpecialties[0].id,
                );
            }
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

const slotsPerDayPreview = computed<number>(() => {
    const start = toMinutes(form.start_time);
    const end = toMinutes(form.end_time);
    if (end <= start) return 0;

    const step = form.patients_per_hour === 2 ? 30 : 60;
    const brkStart = hasBreak.value ? toMinutes(form.break_start_time) : null;
    const brkEnd = hasBreak.value ? toMinutes(form.break_end_time) : null;

    let count = 0;
    let cursor = start;
    while (cursor + step <= end) {
        const next = cursor + step;
        if (brkStart !== null && brkEnd !== null && brkEnd > brkStart && cursor < brkEnd && next > brkStart) {
            cursor = brkEnd;
            continue;
        }
        count += 1;
        cursor = next;
    }

    return count;
});

const suggestedName = computed<string>(() => {
    const spec = props.availableSpecialties.find(
        (s) => String(s.id) === form.medical_specialty_id,
    );
    const shift = props.availableShiftPresets.find(
        (p) => p.value === form.shift_preset,
    );

    if (!spec) return '';

    return `${spec.name} · ${shift?.label ?? 'Agenda'}`;
});

function submit(): void {
    const nameToSend = form.name.trim() || suggestedName.value || 'Agenda Clínica';

    form.transform((data) => ({
        ...data,
        name: nameToSend,
        doctor_id: data.doctor_id === NONE_VALUE ? '' : data.doctor_id,
        break_start_time: hasBreak.value ? data.break_start_time : '',
        break_end_time: hasBreak.value ? data.break_end_time : '',
    })).post(storeScheduleRoute().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('name', 'consulting_room', 'notes');
            emit('success');
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="overflow-y-auto sm:max-w-2xl">
            <SheetHeader>
                <SheetTitle>Nueva Agenda de Citas</SheetTitle>
                <SheetDescription>
                    Configura la especialidad obligatoria, período de
                    disponibilidad, turno, descanso, capacidad máxima (hasta 2
                    pacientes/hora) y días laborales.
                </SheetDescription>
            </SheetHeader>

            <form class="space-y-5 px-4 pt-4" @submit.prevent="submit">
                <!-- 1. Jerarquía: Especialidad (obligatoria), Doctor y Consultorio -->
                <div class="space-y-3">
                    <h3
                        class="border-b border-border pb-1.5 text-sm font-semibold text-foreground"
                    >
                        1. Especialidad y Asignación
                    </h3>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="schedule-specialty">
                                Especialidad Médica
                                <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.medical_specialty_id">
                                <SelectTrigger
                                    id="schedule-specialty"
                                    class="w-full"
                                >
                                    <SelectValue
                                        placeholder="Seleccione especialidad"
                                    />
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
                            <InputError
                                :message="form.errors.medical_specialty_id"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="schedule-doctor">
                                Profesional / Doctor (opcional)
                            </Label>
                            <Select v-model="form.doctor_id">
                                <SelectTrigger
                                    id="schedule-doctor"
                                    class="w-full"
                                >
                                    <SelectValue
                                        placeholder="Sin asignar (por especialidad)"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="NONE_VALUE">
                                        Sin doctor específico
                                    </SelectItem>
                                    <SelectItem
                                        v-for="doc in filteredDoctors"
                                        :key="doc.id"
                                        :value="String(doc.id)"
                                    >
                                        {{ doc.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.doctor_id" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="schedule-name">
                                Nombre de la agenda
                            </Label>
                            <Input
                                id="schedule-name"
                                name="name"
                                v-model="form.name"
                                :placeholder="
                                    suggestedName || 'Ej. Cardiología - Mañana'
                                "
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="schedule-room">
                                Consultorio / Sala (opcional)
                            </Label>
                            <Input
                                id="schedule-room"
                                name="consulting_room"
                                v-model="form.consulting_room"
                                placeholder="Ej. Consultorio 1 - Piso 2"
                            />
                            <InputError
                                :message="form.errors.consulting_room"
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
                            Vista previa por día hábil (omitiendo días no
                            laborables automáticamente):
                        </span>
                        <strong class="font-semibold text-primary tabular-nums">
                            {{ slotsPerDayPreview }} cupo(s) de atención / día
                        </strong>
                    </div>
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
