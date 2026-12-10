<script setup lang="ts">
import { PhoneCall, ShieldCheck, SquarePen } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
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
import type { AssistanceStaffModel } from '@/types/assistance_staff';
import type {
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

const props = withDefaults(
    defineProps<{
        open: boolean;
        item: AssistanceStaffModel | null;
        canEdit?: boolean;
        availableNacionalities?: UserNacionalityOption[];
        availableGenders?: UserGenderOption[];
    }>(),
    {
        canEdit: true,
        availableNacionalities: () => [],
        availableGenders: () => [],
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    edit: [item: AssistanceStaffModel];
}>();

const MONTHS_ES = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

function formatLongDate(iso: string | null | undefined): string {
    if (!iso) {
        return 'No registrada';
    }

    const [year, month, day] = iso.split('-').map(Number);
    if (!year || !month || !day || month < 1 || month > 12) {
        return iso;
    }

    return `${day} de ${MONTHS_ES[month - 1]} de ${year}`;
}

function formatBirthDateWithAge(iso: string | null | undefined): string {
    if (!iso) {
        return 'No registrada';
    }

    const [year, month, day] = iso.split('-').map(Number);
    if (!year || !month || !day) {
        return iso;
    }

    const paddedDay = String(day).padStart(2, '0');
    const paddedMonth = String(month).padStart(2, '0');
    const today = new Date();
    let age = today.getFullYear() - year;
    const monthDiff = today.getMonth() + 1 - month;
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < day)) {
        age -= 1;
    }

    const ageLabel = age >= 0 ? ` (${age} años)` : '';

    return `${paddedDay}/${paddedMonth}/${year}${ageLabel}`;
}

const operationalSubtitle = computed<string>(() => {
    const parts = [
        props.item?.positionLabel,
        props.item?.serviceAreaLabel,
    ].filter((part): part is string => Boolean(part && part.length > 0));

    return parts.length > 0 ? parts.join(' · ') : 'Personal Asistencial';
});

const documentDisplay = computed<string>(() => {
    if (!props.item?.dni) {
        return 'No registrado';
    }

    return `${props.item.nacionality ?? 'V'}-${props.item.dni}`;
});

const genderLabel = computed<string>(() => {
    const code = props.item?.gender;
    if (!code) {
        return 'No especificado';
    }

    return props.availableGenders.find((g) => g.value === code)?.label ?? code;
});

const nacionalityLabel = computed<string>(() => {
    const code = props.item?.nacionality;
    if (!code) {
        return 'No especificada';
    }

    return (
        props.availableNacionalities.find((n) => n.value === code)?.label ??
        code
    );
});

const fullLocation = computed<string>(() => {
    if (!props.item) {
        return 'No registrada';
    }

    const parts = [
        props.item.address?.trim(),
        props.item.parishName,
        props.item.municipalityName,
        props.item.stateName,
    ].filter((part): part is string => Boolean(part && part.length > 0));

    return parts.length > 0 ? parts.join(', ') : 'No registrada';
});

const accountStatusDotClass = computed<string>(() => {
    switch (props.item?.status) {
        case 'active':
            return 'bg-emerald-500';
        case 'pending':
            return 'bg-amber-500';
        case 'suspended':
        case 'inactive':
            return 'bg-destructive';
        default:
            return 'bg-muted-foreground';
    }
});

function handleEdit(): void {
    if (!props.item) {
        return;
    }

    emit('update:open', false);
    emit('edit', props.item);
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent
            class="flex h-full flex-col gap-0 overflow-hidden p-0 sm:max-w-xl"
        >
            <SheetHeader class="border-b border-border px-6 py-4">
                <div class="flex items-center gap-2.5 pr-8">
                    <SheetTitle class="text-base font-semibold">
                        Detalles de Personal Asistencial
                    </SheetTitle>
                    <span
                        class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                    >
                        Solo lectura
                    </span>
                </div>
                <SheetDescription class="text-xs">
                    Información laboral, credenciales y asignación operativa del
                    personal asistencial.
                </SheetDescription>
            </SheetHeader>

            <div v-if="item" class="flex-1 space-y-6 overflow-y-auto px-6 py-5">
                <!-- Cabecera de identidad -->
                <div class="flex items-center gap-4 border-b border-border pb-5">
                    <Avatar
                        class="size-16 shrink-0 border border-border bg-muted/40"
                    >
                        <AvatarImage
                            v-if="item.photoUrl"
                            :src="item.photoUrl"
                            :alt="item.name"
                        />
                        <AvatarFallback
                            class="bg-primary/10 text-base font-semibold text-primary"
                        >
                            {{ initials(item.name || 'PA') }}
                        </AvatarFallback>
                    </Avatar>

                    <div class="min-w-0 flex-1 space-y-1">
                        <h3
                            class="truncate text-base font-semibold text-foreground"
                        >
                            {{ item.name }}
                        </h3>
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-xs text-muted-foreground">
                                {{ operationalSubtitle }}
                            </p>
                            <span
                                class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                :class="
                                    item.isActive
                                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ item.isActive ? 'Activo' : 'Inactivo' }}
                            </span>
                            <span
                                v-if="item.hasBiosecurityTraining"
                                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                            >
                                <ShieldCheck class="size-3" />
                                Bioseguridad
                            </span>
                        </div>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            ID: {{ documentDisplay }}
                            <template v-if="item.employeeCode">
                                &nbsp;|&nbsp; {{ item.employeeCode }}
                            </template>
                        </p>
                    </div>
                </div>

                <!-- Sección: Datos de Cuenta y Contacto -->
                <section class="space-y-3">
                    <h4 class="text-sm font-semibold text-foreground">
                        Datos de Cuenta y Contacto
                    </h4>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3.5 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Correo electrónico
                            </dt>
                            <dd
                                class="mt-0.5 truncate text-sm font-medium text-foreground"
                            >
                                {{ item.email }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Código de empleado / Carnet
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ item.employeeCode || 'No registrado' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Documento de Identidad
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ documentDisplay }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Teléfono móvil
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ item.phoneMobile || 'No registrado' }}
                            </dd>
                        </div>
                        <div v-if="item.phoneLandline">
                            <dt class="text-xs text-muted-foreground">
                                Teléfono local
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ item.phoneLandline }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Fecha de ingreso
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ formatLongDate(item.hireDate) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estatus de cuenta
                            </dt>
                            <dd
                                class="mt-0.5 flex items-center gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span
                                    class="size-2 rounded-full"
                                    :class="accountStatusDotClass"
                                />
                                <span>
                                    {{
                                        item.statusLabel ||
                                        (item.isActive ? 'Activo' : 'Inactivo')
                                    }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Sección: Datos Personales y Ubicación -->
                <section class="space-y-3 border-t border-border pt-5">
                    <h4 class="text-sm font-semibold text-foreground">
                        Datos Personales y Ubicación
                    </h4>
                    <dl class="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-3">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Fecha de nacimiento
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ formatBirthDateWithAge(item.birthDate) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Género
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ genderLabel }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Nacionalidad
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ nacionalityLabel }}
                            </dd>
                        </div>
                    </dl>
                    <div>
                        <p class="text-xs text-muted-foreground">Dirección</p>
                        <p class="mt-0.5 text-sm font-medium text-foreground">
                            {{ fullLocation }}
                        </p>
                    </div>
                </section>

                <!-- Sección: Asignación Operativa y Logística -->
                <section class="space-y-4 border-t border-border pt-5">
                    <h4 class="text-sm font-semibold text-foreground">
                        Asignación Operativa y Logística
                    </h4>

                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3.5 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Cargo / Función asistencial
                            </dt>
                            <dd class="mt-1">
                                <span
                                    v-if="item.positionLabel"
                                    class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                                >
                                    {{ item.positionLabel }}
                                </span>
                                <span
                                    v-else
                                    class="text-sm text-muted-foreground"
                                >
                                    No especificado
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Área / Servicio asignado
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ item.serviceAreaLabel || 'Sin asignar' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Tipo de vinculación
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ item.employmentTypeLabel || 'No especificado' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Turno habitual
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ item.shiftLabel || 'Sin asignar' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estación / Puesto interno
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ item.workstation || 'No registrado' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Extensión interna
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ item.internalExtension || 'No registrada' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Supervisor / Jefe inmediato
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-foreground">
                                {{ item.supervisorName || 'No registrado' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Bioseguridad / Primeros Auxilios
                            </dt>
                            <dd class="mt-1">
                                <span
                                    v-if="item.hasBiosecurityTraining"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    <ShieldCheck class="size-3.5" />
                                    Certificado
                                </span>
                                <span
                                    v-else
                                    class="text-sm text-muted-foreground"
                                >
                                    No registrada
                                </span>
                            </dd>
                        </div>
                    </dl>

                    <div class="rounded-lg border border-border bg-muted/25 p-3">
                        <p
                            class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                        >
                            <PhoneCall class="size-3.5" />
                            Contacto de emergencia
                        </p>
                        <dl
                            class="mt-2 grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2"
                        >
                            <div>
                                <dt class="text-[11px] text-muted-foreground">
                                    Nombre
                                </dt>
                                <dd
                                    class="text-sm font-medium text-foreground"
                                >
                                    {{
                                        item.emergencyContactName ||
                                        'No registrado'
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-muted-foreground">
                                    Teléfono
                                </dt>
                                <dd
                                    class="text-sm font-medium text-foreground tabular-nums"
                                >
                                    {{
                                        item.emergencyContactPhone ||
                                        'No registrado'
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div>
                        <p class="text-xs text-muted-foreground">
                            Observaciones operativas
                        </p>
                        <blockquote
                            v-if="item.operationalNotes"
                            class="mt-1.5 border-l-2 border-primary/40 pl-3 text-sm leading-relaxed text-foreground/90"
                        >
                            {{ item.operationalNotes }}
                        </blockquote>
                        <p v-else class="mt-1 text-sm text-muted-foreground">
                            Sin observaciones registradas.
                        </p>
                    </div>
                </section>
            </div>

            <SheetFooter
                class="flex-row items-center justify-between border-t border-border bg-card px-6 py-4"
            >
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </SheetClose>
                <Button v-if="item && canEdit" type="button" @click="handleEdit">
                    <SquarePen class="size-4" />
                    Editar
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
