<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CalendarOff, Repeat, Trash } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    destroy as destroyNonWorkingRoute,
    store as storeNonWorkingRoute,
} from '@/routes/appointment-organizer/non-working-days';
import type {
    NonWorkingDayModel,
    OrganizerDoctorOption,
    OrganizerOption,
    OrganizerSpecialtyOption,
} from '@/types/appointment_organizer';

defineProps<{
    open: boolean;
    nonWorkingDays: NonWorkingDayModel[];
    availableTypes: OrganizerOption[];
    availableSpecialties: OrganizerSpecialtyOption[];
    availableDoctors: OrganizerDoctorOption[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const NONE_VALUE = '__none__';

const form = useForm<{
    date: string;
    title: string;
    type: string;
    medical_specialty_id: string;
    doctor_id: string;
    is_recurring: boolean;
    clear_existing_slots: boolean;
    notes: string;
}>({
    date: new Date().toISOString().slice(0, 10),
    title: '',
    type: 'holiday',
    medical_specialty_id: NONE_VALUE,
    doctor_id: NONE_VALUE,
    is_recurring: false,
    clear_existing_slots: true,
    notes: '',
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        medical_specialty_id:
            data.medical_specialty_id === NONE_VALUE
                ? ''
                : data.medical_specialty_id,
        doctor_id: data.doctor_id === NONE_VALUE ? '' : data.doctor_id,
        is_recurring: data.is_recurring ? '1' : '0',
        clear_existing_slots: data.clear_existing_slots ? '1' : '0',
    })).post(storeNonWorkingRoute().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('title', 'notes');
        },
    });
}

function removeDay(id: number): void {
    router.delete(destroyNonWorkingRoute(id).url, {
        preserveScroll: true,
    });
}

function formatDate(iso: string): string {
    const [y, m, d] = iso.split('-');

    return `${d}/${m}/${y}`;
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="overflow-y-auto sm:max-w-xl">
            <SheetHeader>
                <SheetTitle>Calendario de Días No Laborables</SheetTitle>
                <SheetDescription>
                    Registra días festivos, vacaciones médicas o bloqueos
                    administrativos. El motor omitirá automáticamente estas
                    fechas al generar nuevas agendas.
                </SheetDescription>
            </SheetHeader>

            <div class="space-y-6 px-4 pt-4 pb-6">
                <form
                    class="space-y-4 rounded-lg border border-border bg-muted/20 p-4"
                    @submit.prevent="submit"
                >
                    <h4 class="text-sm font-semibold text-foreground">
                        Registrar excepción / día no laborable
                    </h4>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="nwd-date">
                                Fecha <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="nwd-date"
                                name="date"
                                type="date"
                                v-model="form.date"
                                required
                            />
                            <InputError :message="form.errors.date" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="nwd-type">
                                Tipo <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.type">
                                <SelectTrigger id="nwd-type" class="w-full bg-card">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="opt in availableTypes"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.type" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="nwd-title">
                            Motivo / Nombre
                            <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="nwd-title"
                            name="title"
                            v-model="form.title"
                            placeholder="Ej. Día del Trabajador, Vacaciones Dr. Vargas..."
                            required
                        />
                        <InputError :message="form.errors.title" />
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="nwd-spec">
                                Especialidad (vacío = todo el centro)
                            </Label>
                            <Select v-model="form.medical_specialty_id">
                                <SelectTrigger id="nwd-spec" class="w-full bg-card">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="NONE_VALUE">
                                        Todas las especialidades
                                    </SelectItem>
                                    <SelectItem
                                        v-for="spec in availableSpecialties"
                                        :key="spec.id"
                                        :value="String(spec.id)"
                                    >
                                        {{ spec.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="grid gap-2">
                            <Label for="nwd-doc">
                                Doctor (vacío = todos)
                            </Label>
                            <Select v-model="form.doctor_id">
                                <SelectTrigger id="nwd-doc" class="w-full bg-card">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="NONE_VALUE">
                                        Todos los doctores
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
                    </div>

                    <div class="space-y-2">
                        <label
                            class="flex cursor-pointer items-center gap-2 text-xs text-foreground"
                        >
                            <Checkbox
                                :model-value="form.is_recurring"
                                @update:model-value="
                                    (v) => (form.is_recurring = Boolean(v))
                                "
                            />
                            <span>
                                Repetir anualmente en el mismo día/mes (feriado
                                fijo)
                            </span>
                        </label>
                        <label
                            class="flex cursor-pointer items-center gap-2 text-xs text-foreground"
                        >
                            <Checkbox
                                :model-value="form.clear_existing_slots"
                                @update:model-value="
                                    (v) =>
                                        (form.clear_existing_slots = Boolean(v))
                                "
                            />
                            <span>
                                Eliminar cupos disponibles ya generados en esa
                                fecha
                            </span>
                        </label>
                    </div>

                    <div class="flex justify-end">
                        <Button type="submit" size="sm" :disabled="form.processing">
                            Agregar fecha no laborable
                        </Button>
                    </div>
                </form>

                <!-- Listado de excepciones -->
                <div class="space-y-2">
                    <h4 class="text-sm font-semibold text-foreground">
                        Excepciones registradas ({{ nonWorkingDays.length }})
                    </h4>

                    <div
                        v-if="nonWorkingDays.length === 0"
                        class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground"
                    >
                        No hay días festivos, vacaciones ni bloqueos registrados.
                    </div>

                    <div v-else class="divide-y divide-border rounded-lg border border-border bg-card">
                        <div
                            v-for="day in nonWorkingDays"
                            :key="day.id"
                            class="flex items-start justify-between gap-3 p-3"
                        >
                            <div class="flex min-w-0 items-start gap-2.5">
                                <span
                                    class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-destructive/10 text-destructive"
                                >
                                    <CalendarOff class="size-4" />
                                </span>
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-sm font-medium text-foreground"
                                    >
                                        {{ day.title }}
                                    </p>
                                    <p
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ formatDate(day.date) }} ·
                                        {{ day.typeLabel }}
                                    </p>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]"
                                    >
                                        <span
                                            class="rounded bg-muted px-1.5 py-0.5 text-muted-foreground"
                                        >
                                            {{
                                                day.doctorName ||
                                                day.medicalSpecialtyName ||
                                                'Todo el centro'
                                            }}
                                        </span>
                                        <span
                                            v-if="day.isRecurring"
                                            class="inline-flex items-center gap-1 rounded bg-primary/10 px-1.5 py-0.5 text-primary"
                                        >
                                            <Repeat class="size-2.5" />
                                            Anual
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-8 shrink-0 text-destructive hover:text-destructive"
                                :aria-label="`Eliminar ${day.title}`"
                                @click="removeDay(day.id)"
                            >
                                <Trash class="size-4" />
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
