<script setup lang="ts">
import {
    Building2,
    CalendarDays,
    Check,
    Clock,
    Hospital,
    PenTool,
    SquarePen,
    Stamp,
} from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { DoctorModel } from '@/types/doctors';
import type {
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

const props = withDefaults(
    defineProps<{
        open: boolean;
        item: DoctorModel | null;
        canEdit?: boolean;
        canManageAgenda?: boolean;
        availableNacionalities?: UserNacionalityOption[];
        availableGenders?: UserGenderOption[];
    }>(),
    {
        canEdit: true,
        canManageAgenda: false,
        availableNacionalities: () => [],
        availableGenders: () => [],
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    edit: [item: DoctorModel];
    manageAgenda: [item: DoctorModel];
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

const specialtySubtitle = computed<string>(() => {
    const names = props.item?.specialties.map((s) => s.name) ?? [];
    if (names.length === 0) {
        return 'Sin especialidades asignadas';
    }

    if (names.length === 1) {
        return `Especialista en ${names[0]}`;
    }

    if (names.length === 2) {
        return `Especialista en ${names[0]} y ${names[1]}`;
    }

    return `Especialista en ${names.slice(0, 2).join(', ')} (+${names.length - 2})`;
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

    return (
        props.availableGenders.find((g) => g.value === code)?.label ?? code
    );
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

const specialtyNameMap = computed<Map<number, string>>(() => {
    const map = new Map<number, string>();
    for (const spec of props.item?.specialties ?? []) {
        map.set(spec.id, spec.name);
    }
    return map;
});

function branchSpecialtyNames(branchSpecialtyIds?: number[]): string[] {
    if (!branchSpecialtyIds || branchSpecialtyIds.length === 0) {
        return (props.item?.specialties ?? []).map((s) => s.name);
    }

    return branchSpecialtyIds
        .map((id) => specialtyNameMap.value.get(id))
        .filter((name): name is string => Boolean(name));
}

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
                        Detalles del Doctor
                    </SheetTitle>
                    <span
                        class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                    >
                        Solo lectura
                    </span>
                </div>
                <SheetDescription class="text-xs">
                    Información y credenciales del profesional médico
                    registrado.
                </SheetDescription>
            </SheetHeader>

            <div v-if="item" class="flex-1 space-y-6 overflow-y-auto px-6 py-5">
                <!-- Cabecera de identidad del doctor -->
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
                            {{ initials(item.name || 'DR') }}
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
                                {{ specialtySubtitle }}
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
                        </div>
                        <p
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            ID: {{ documentDisplay }}
                            <template v-if="item.licenseNumber">
                                &nbsp;|&nbsp; {{ item.licenseNumber }}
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
                                Matrícula / MPPS
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-medium text-foreground tabular-nums"
                            >
                                {{ item.licenseNumber || 'No registrada' }}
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

                <!-- Sección: Perfil Profesional y Especialidades -->
                <section class="space-y-4 border-t border-border pt-5">
                    <h4 class="text-sm font-semibold text-foreground">
                        Perfil Profesional y Especialidades
                    </h4>

                    <div>
                        <p class="text-xs text-muted-foreground">
                            Especialidades médicas
                        </p>
                        <div
                            v-if="item.specialties.length > 0"
                            class="mt-1.5 flex flex-wrap gap-1.5"
                        >
                            <span
                                v-for="spec in item.specialties"
                                :key="spec.id"
                                class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                            >
                                {{ spec.name }}
                            </span>
                        </div>
                        <p
                            v-else
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            Sin especialidades registradas.
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-muted-foreground">
                            Centros de salud y sucursales habilitadas
                        </p>
                        <div
                            v-if="item.practiceLocations.length > 0"
                            class="mt-1.5 space-y-2"
                        >
                            <div
                                v-for="loc in item.practiceLocations"
                                :key="loc.id"
                                class="rounded-lg border border-border bg-muted/20 p-2.5"
                            >
                                <div class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-foreground">
                                    <Hospital class="size-3.5 text-primary" />
                                    <span>{{ loc.healthCenterName ?? 'Centro asignado' }}</span>
                                    <span class="text-muted-foreground">·</span>
                                    <Building2 class="size-3.5 text-muted-foreground" />
                                    <span>{{ loc.name }}</span>
                                </div>
                                <div
                                    v-if="branchSpecialtyNames(loc.specialtyIds).length > 0"
                                    class="mt-1.5 flex flex-wrap gap-1"
                                >
                                    <span
                                        v-for="specName in branchSpecialtyNames(loc.specialtyIds)"
                                        :key="`${loc.id}-${specName}`"
                                        class="inline-flex items-center rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                                    >
                                        {{ specName }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p
                            v-else
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            Sin centros de salud ni sucursales asignadas.
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-muted-foreground">
                            Descripción / Biografía
                        </p>
                        <blockquote
                            v-if="item.bio"
                            class="mt-1.5 border-l-2 border-primary/40 pl-3 text-sm leading-relaxed text-foreground/90"
                        >
                            <RichTextContent :content="item.bio" compact />
                        </blockquote>
                        <p
                            v-else
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            Sin descripción personal registrada.
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-muted-foreground">
                            Títulos profesionales
                        </p>
                        <ul
                            v-if="item.titles.length > 0"
                            class="mt-2 space-y-2.5"
                        >
                            <li
                                v-for="(title, index) in item.titles"
                                :key="title.id ?? index"
                                class="flex items-start gap-2.5"
                            >
                                <span
                                    class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full"
                                    :class="
                                        title.is_verified
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <Check
                                        v-if="title.is_verified"
                                        class="size-4"
                                    />
                                    <Clock v-else class="size-3.5" />
                                </span>
                                <div class="min-w-0">
                                    <p
                                        class="text-sm font-medium text-foreground"
                                    >
                                        {{ title.title }}
                                    </p>
                                    <p
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        <template v-if="title.institution">
                                            {{ title.institution }}
                                        </template>
                                        <template
                                            v-if="
                                                title.institution && title.year
                                            "
                                        >
                                            ·
                                        </template>
                                        <template v-if="title.year">
                                            {{ title.year }}
                                        </template>
                                        <template
                                            v-if="
                                                title.institution || title.year
                                            "
                                        >
                                            &nbsp;
                                        </template>
                                        <span>
                                            ({{
                                                title.is_verified
                                                    ? 'Verificado'
                                                    : 'Por verificar'
                                            }})
                                        </span>
                                    </p>
                                </div>
                            </li>
                        </ul>
                        <p
                            v-else
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            Sin títulos profesionales registrados.
                        </p>
                    </div>
                </section>

                <!-- Sección: Firma y Sello Digital -->
                <section class="space-y-3 border-t border-border pt-5">
                    <h4 class="text-sm font-semibold text-foreground">
                        Firma y Sello Digital
                    </h4>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <p class="text-xs text-muted-foreground">
                                Firma registrada
                            </p>
                            <div
                                class="flex h-28 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/25 p-3"
                            >
                                <img
                                    v-if="item.signatureUrl"
                                    :src="item.signatureUrl"
                                    :alt="`Firma de ${item.name}`"
                                    class="max-h-full max-w-full object-contain"
                                />
                                <div
                                    v-else
                                    class="flex flex-col items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <PenTool class="size-4" />
                                    <span>Sin firma</span>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <p class="text-xs text-muted-foreground">
                                Sello médico registrado
                            </p>
                            <div
                                class="flex h-28 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/25 p-3"
                            >
                                <img
                                    v-if="item.stampUrl"
                                    :src="item.stampUrl"
                                    :alt="`Sello de ${item.name}`"
                                    class="max-h-full max-w-full object-contain"
                                />
                                <div
                                    v-else
                                    class="flex flex-col items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <Stamp class="size-4" />
                                    <span>Sin sello</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <SheetFooter
                class="flex-row items-center justify-between border-t border-border bg-card px-6 py-4"
            >
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </SheetClose>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <Button
                        v-if="item && canManageAgenda"
                        type="button"
                        variant="outline"
                        @click="item && emit('manageAgenda', item)"
                    >
                        <CalendarDays
                            style="width: 1rem; height: 1rem"
                        />
                        Gestionar agenda
                    </Button>
                    <Button v-if="item && canEdit" type="button" @click="handleEdit">
                        <SquarePen class="size-4" />
                        Editar
                    </Button>
                </div>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
