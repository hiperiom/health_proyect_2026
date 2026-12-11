<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Calendar,
    CalendarPlus,
    Check,
    ChevronRight,
    Clock,
    FileText,
    Heart,
    LayoutGrid,
    Lock,
    Mail,
    MessageSquare,
    Pill,
    Settings,
    Shield,
    TrendingDown,
    TrendingUp,
    User,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import PatientCalendarCard from '@/components/patient_dashboard/PatientCalendarCard.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    PATIENT_CALENDAR_EVENT_DAYS,
    PATIENT_DASHBOARD_STATS,
    PATIENT_DASHBOARD_SUMMARY,
    PATIENT_FEATURES,
    PATIENT_QUICK_ACTIONS,
    PATIENT_UPCOMING_APPOINTMENTS,
} from '@/data/patientDashboardMock';
import { dashboard } from '@/routes';
import { index as newAppointmentIndexRoute } from '@/routes/new-appointment';
import { index as patientDashboardIndexRoute } from '@/routes/patient-dashboard';
import { index as patientHomeCareIndexRoute } from '@/routes/patient-dashboard/home-care';
import type {
    PatientAppointmentItem,
    PatientDashboardTab,
    PatientFeatureItem,
    PatientQuickActionIconKey,
    PatientStatIconKey,
    PatientStatTone,
} from '@/types/patient_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndexRoute().url,
            },
        ],
    }),
});

type AuthPageProps = {
    auth?: {
        user?: {
            id?: number;
            name?: string;
            email?: string;
        } | null;
        activeRole?: {
            name?: string | null;
        } | null;
        accessibleModules?: string[];
    };
};

const page = usePage<AuthPageProps>();

const canBookAppointment = computed(() =>
    (page.props.auth?.accessibleModules ?? []).includes('new-appointment'),
);

const userName = computed(() => page.props.auth?.user?.name || 'Beas Wills');
const userFirstName = computed(() => userName.value.split(' ')[0] || 'Paciente');
const userEmail = computed(
    () => page.props.auth?.user?.email || 'beas.wills@email.com',
);
const userInitials = computed(() => {
    const parts = userName.value.trim().split(/\s+/).filter(Boolean);
    return parts
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
});
const userCode = computed(() => {
    const id = page.props.auth?.user?.id ?? 1;
    return `#MED-${new Date().getFullYear()}-${String(id).padStart(3, '0')}`;
});

const activeTab = ref<PatientDashboardTab>('dashboard');
const showWelcomeBanner = ref(false);
const selectedDay = ref<number | null>(new Date().getDate());
const activeAppointmentId = ref<string | null>(null);

const preferences = reactive({
    pushNotifications: true,
    emailNotifications: true,
    weeklySummary: false,
    compactLayout: false,
    twoFactor: true,
});

const toastText = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(message: string): void {
    toastText.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 2600);
}

const greeting = computed(() => {
    const hour = new Date().getHours();
    if (hour >= 12 && hour < 18) {
        return 'Buenas tardes';
    }
    if (hour >= 18) {
        return 'Buenas noches';
    }
    return 'Buen día';
});

const formattedToday = computed(() => {
    const raw = new Date().toLocaleDateString('es-ES', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
    return raw.charAt(0).toUpperCase() + raw.slice(1);
});

const STAT_ICONS: Record<PatientStatIconKey, Component> = {
    calendar: Calendar,
    'file-text': FileText,
    heart: Heart,
    clock: Clock,
};

const QUICK_ACTION_ICONS: Record<PatientQuickActionIconKey, Component> = {
    'calendar-plus': CalendarPlus,
    'file-text': FileText,
    message: MessageSquare,
    pill: Pill,
};

const FEATURE_ICONS: Record<PatientFeatureItem['icon'], Component> = {
    calendar: Calendar,
    'file-text': FileText,
    pill: Pill,
    bell: Bell,
};

function iconToneClass(tone: PatientStatTone): string {
    switch (tone) {
        case 'teal':
            return 'bg-primary/10 text-primary';
        case 'blue':
            return 'bg-muted text-foreground';
        case 'pink':
            return 'bg-primary/10 text-primary';
        case 'orange':
            return 'bg-muted text-foreground';
    }
}

function dividerToneClass(tone: PatientStatTone): string {
    switch (tone) {
        case 'teal':
            return 'bg-primary';
        case 'blue':
            return 'bg-border';
        case 'pink':
            return 'bg-primary/60';
        case 'orange':
            return 'bg-amber-500/70';
    }
}

function appointmentStatusClass(
    status: PatientAppointmentItem['status'],
): string {
    switch (status) {
        case 'confirmed':
            return 'bg-primary/12 text-primary';
        case 'pending':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        case 'completed':
            return 'bg-muted text-muted-foreground';
    }
}

function handleAppointmentClick(appt: PatientAppointmentItem): void {
    activeAppointmentId.value = appt.id;
    selectedDay.value = appt.dayOfMonth;
    showToast(`${appt.title} · ${appt.subtitle} (${appt.time} ${appt.period})`);
}

function handleCalendarDaySelect(day: number): void {
    selectedDay.value = day;
    const match = PATIENT_UPCOMING_APPOINTMENTS.find(
        (appt) => appt.dayOfMonth === day,
    );
    if (match) {
        activeAppointmentId.value = match.id;
        showToast(`Día ${day}: ${match.title} con ${match.subtitle}`);
    } else if (PATIENT_CALENDAR_EVENT_DAYS.includes(day)) {
        activeAppointmentId.value = null;
        showToast(`Día ${day}: Recordatorio médico programado`);
    } else {
        activeAppointmentId.value = null;
    }
}

function togglePreference(
    key: keyof typeof preferences,
    label: string,
): void {
    preferences[key] = !preferences[key];
    showToast(`${label}: ${preferences[key] ? 'Activado' : 'Desactivado'}`);
}
</script>

<template>
    <div class="crud-page" :class="preferences.compactLayout ? 'space-y-4' : ''">
        <Head title="Dashboard Pacientes" />

        <!-- Cabecera + Pestañas de vista -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Pacientes"
                description="Resumen integral de citas médicas, exámenes realizados, adherencia al tratamiento y calendario personal."
            >
                <template v-if="activeTab === 'dashboard'" #title-aside>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                type="button"
                                :aria-expanded="showWelcomeBanner"
                                aria-controls="patient-welcome-banner"
                                :aria-label="
                                    showWelcomeBanner
                                        ? 'Ocultar resumen de bienvenida'
                                        : 'Mostrar resumen de bienvenida'
                                "
                                class="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full border transition-[color,background-color,border-color,transform] duration-150 ease-out active:scale-95 focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                :class="
                                    showWelcomeBanner
                                        ? 'border-primary/40 bg-primary/10 text-primary'
                                        : 'border-border/80 bg-card/80 text-muted-foreground hover:border-primary/35 hover:bg-primary/5 hover:text-primary'
                                "
                                @click="showWelcomeBanner = !showWelcomeBanner"
                            >
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                >
                                    <path d="M12 7h.01" />
                                    <path d="M12 11.5v5.5" />
                                </svg>
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="right">
                            {{
                                showWelcomeBanner
                                    ? 'Ocultar información'
                                    : 'Mostrar información'
                            }}
                        </TooltipContent>
                    </Tooltip>
                </template>
            </Heading>

            <div
                role="tablist"
                aria-label="Secciones del panel de pacientes"
                class="inline-flex items-center rounded-lg border border-border bg-muted/60 p-1"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'dashboard'"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors"
                    :class="
                        activeTab === 'dashboard'
                            ? 'bg-primary text-primary-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'dashboard'"
                >
                    <LayoutGrid class="h-3.5 w-3.5" />
                    Resumen
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'perfil'"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors"
                    :class="
                        activeTab === 'perfil'
                            ? 'bg-primary text-primary-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'perfil'"
                >
                    <User class="h-3.5 w-3.5" />
                    Mi Perfil
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'preferencias'"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors"
                    :class="
                        activeTab === 'preferencias'
                            ? 'bg-primary text-primary-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'preferencias'"
                >
                    <Settings class="h-3.5 w-3.5" />
                    Preferencias
                </button>
            </div>
        </div>

        <!-- SECCIÓN 1: RESUMEN DEL DASHBOARD -->
        <div
            v-if="activeTab === 'dashboard'"
            class="pb-6"
        >
            <!-- Banner de Bienvenida (sin formas decorativas, contraste AAA en modo claro y oscuro) -->
            <div
                id="patient-welcome-banner"
                class="banner-collapse grid"
                :class="showWelcomeBanner ? 'banner-collapse--open' : ''"
                :aria-hidden="!showWelcomeBanner"
                :inert="!showWelcomeBanner"
            >
                <div class="min-h-0 overflow-hidden">
                    <div class="pb-6">
                        <section
                            class="clinical-banner-surface rounded-xl px-6 py-5 shadow-xs sm:px-7"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="max-w-2xl">
                                    <h2
                                        class="text-lg font-semibold tracking-tight sm:text-xl"
                                    >
                                        {{ greeting }}, {{ userFirstName }}
                                    </h2>
                                    <p
                                        class="mt-1 text-sm leading-relaxed text-white/85"
                                    >
                                        {{ PATIENT_DASHBOARD_SUMMARY }}
                                    </p>
                                </div>
                                <div
                                    class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-medium text-white/90 sm:self-center"
                                >
                                    <Calendar class="h-3.5 w-3.5" />
                                    <span>{{ formattedToday }}</span>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            <div class="space-y-6">
            <!-- Acciones Rápidas -->
            <section
                aria-label="Acciones rápidas"
                class="grid grid-cols-2 gap-3.5 lg:grid-cols-4"
            >
                <template v-for="action in PATIENT_QUICK_ACTIONS" :key="action.id">
                    <Link
                        v-if="
                            action.id === 'book-appointment' &&
                            canBookAppointment
                        "
                        :href="newAppointmentIndexRoute().url"
                        class="app-surface-card group flex flex-col items-center gap-2 px-4 py-4 text-center transition-colors hover:border-primary/50 hover:bg-primary/[0.03] active:scale-[0.98]"
                    >
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                        >
                            <component
                                :is="QUICK_ACTION_ICONS[action.icon]"
                                class="h-4 w-4"
                            />
                        </div>
                        <span class="text-xs font-semibold text-foreground">
                            {{ action.label }}
                        </span>
                    </Link>

                    <Link
                        v-else-if="action.id === 'consult-doctor'"
                        :href="patientHomeCareIndexRoute().url"
                        class="app-surface-card group flex flex-col items-center gap-2 px-4 py-4 text-center transition-colors hover:border-primary/50 hover:bg-primary/[0.03] active:scale-[0.98]"
                    >
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                        >
                            <component
                                :is="QUICK_ACTION_ICONS[action.icon]"
                                class="h-4 w-4"
                            />
                        </div>
                        <span class="text-xs font-semibold text-foreground">
                            {{ action.label }}
                        </span>
                    </Link>

                    <button
                        v-else
                        type="button"
                        class="app-surface-card group flex flex-col items-center gap-2 px-4 py-4 text-center transition-colors hover:border-primary/50 hover:bg-primary/[0.03] active:scale-[0.98]"
                        @click="
                            showToast(`${action.label} — ${action.description}`)
                        "
                    >
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                        >
                            <component
                                :is="QUICK_ACTION_ICONS[action.icon]"
                                class="h-4 w-4"
                            />
                        </div>
                        <span class="text-xs font-semibold text-foreground">
                            {{ action.label }}
                        </span>
                    </button>
                </template>
            </section>

            <!-- Tarjetas KPI -->
            <section
                aria-label="Indicadores del paciente"
                class="grid grid-cols-2 gap-3.5 xl:grid-cols-4"
            >
                <article
                    v-for="stat in PATIENT_DASHBOARD_STATS"
                    :key="stat.id"
                    class="app-surface-card p-4 sm:p-5"
                >
                    <div class="mb-3 flex items-center justify-between">
                        <div
                            class="flex h-9 w-9 items-center justify-center rounded-lg"
                            :class="iconToneClass(stat.tone)"
                        >
                            <component
                                :is="STAT_ICONS[stat.icon]"
                                class="h-4 w-4"
                            />
                        </div>

                        <span
                            class="inline-flex items-center gap-1 text-xs font-semibold tabular-nums"
                            :class="
                                stat.trend === 'up'
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : 'text-rose-600 dark:text-rose-400'
                            "
                        >
                            <TrendingUp
                                v-if="stat.trend === 'up'"
                                class="h-3.5 w-3.5"
                            />
                            <TrendingDown v-else class="h-3.5 w-3.5" />
                            {{ stat.trendText }}
                        </span>
                    </div>

                    <div
                        class="text-2xl font-bold leading-none tracking-tight text-foreground tabular-nums sm:text-3xl"
                    >
                        {{ stat.value }}
                    </div>
                    <div class="mt-1.5 text-xs font-medium text-muted-foreground">
                        {{ stat.label }}
                    </div>
                </article>
            </section>

            <!-- Próximas Citas + Calendario -->
            <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
                <!-- Próximas Citas -->
                <section
                    class="app-surface-card overflow-hidden lg:col-span-7"
                >
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <h2 class="text-sm font-semibold text-foreground">
                            Próximas Citas
                        </h2>
                        <button
                            type="button"
                            class="text-xs font-semibold text-primary hover:underline"
                            @click="
                                showToast(
                                    'Mostrando tus 3 próximas citas programadas',
                                )
                            "
                        >
                            Ver todas
                        </button>
                    </div>

                    <div class="divide-y divide-border/60 py-1">
                        <button
                            v-for="appt in PATIENT_UPCOMING_APPOINTMENTS"
                            :key="appt.id"
                            type="button"
                            class="flex w-full items-start gap-3.5 px-5 py-4 text-left transition-colors hover:bg-muted/40 sm:items-center sm:gap-4"
                            :class="
                                activeAppointmentId === appt.id
                                    ? 'bg-primary/[0.06]'
                                    : ''
                            "
                            @click="handleAppointmentClick(appt)"
                        >
                            <div
                                class="flex min-w-[52px] flex-col items-center tabular-nums"
                            >
                                <span class="text-sm font-bold text-foreground">
                                    {{ appt.time }}
                                </span>
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    {{ appt.period }}
                                </span>
                            </div>

                            <span
                                class="mt-0.5 h-9 w-1 shrink-0 rounded-full sm:mt-0"
                                :class="dividerToneClass(appt.tone)"
                            />

                            <div class="min-w-0 flex-1">
                                <div
                                    class="text-sm font-semibold leading-snug text-foreground"
                                >
                                    {{ appt.title }}
                                </div>
                                <div
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    {{ appt.subtitle }} · Día {{ appt.dayOfMonth }}
                                </div>
                            </div>

                            <span
                                class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="appointmentStatusClass(appt.status)"
                            >
                                {{ appt.statusText }}
                            </span>
                        </button>
                    </div>
                </section>

                <!-- Calendario interactivo -->
                <div class="lg:col-span-5">
                    <PatientCalendarCard
                        :event-days="PATIENT_CALENDAR_EVENT_DAYS"
                        :selected-day="selectedDay"
                        @select-day="handleCalendarDaySelect"
                    />
                </div>
            </div>

            <!-- Servicios del Portal de Salud -->
            <section
                class="app-surface-card p-5 sm:p-6"
            >
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h2 class="text-sm font-semibold text-foreground">
                        Servicios disponibles en tu portal
                    </h2>
                    <span class="text-xs text-muted-foreground">
                        Accesos directos a tu historia y controles médicos
                    </span>
                </div>

                <div
                    class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <button
                        v-for="feature in PATIENT_FEATURES"
                        :key="feature.id"
                        type="button"
                        class="flex items-start gap-3 rounded-lg border border-border bg-muted/25 px-3.5 py-3 text-left transition-colors hover:border-primary/40 hover:bg-primary/[0.04]"
                        @click="
                            showToast(
                                `${feature.label}: ${feature.description}`,
                            )
                        "
                    >
                        <div
                            class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
                            :class="iconToneClass(feature.tone)"
                        >
                            <component
                                :is="FEATURE_ICONS[feature.icon]"
                                class="h-4 w-4"
                            />
                        </div>
                        <div class="min-w-0">
                            <div
                                class="text-xs font-semibold text-foreground"
                            >
                                {{ feature.label }}
                            </div>
                            <div
                                class="mt-0.5 text-[11px] leading-snug text-muted-foreground"
                            >
                                {{ feature.description }}
                            </div>
                        </div>
                    </button>
                </div>
            </section>
            </div>
        </div>

        <!-- SECCIÓN 2: MI PERFIL -->
        <div
            v-else-if="activeTab === 'perfil'"
            class="max-w-3xl pb-6"
        >
            <section
                class="app-surface-card overflow-hidden"
            >
                <div class="clinical-banner-surface h-24" />

                <div
                    class="relative z-10 -mt-10 flex flex-col items-center gap-4 px-6 sm:flex-row sm:items-end"
                >
                    <div
                        class="flex h-20 w-20 items-center justify-center rounded-xl border-4 border-card bg-card text-2xl font-bold text-primary shadow-xs"
                    >
                        {{ userInitials }}
                    </div>
                    <div class="pb-1 text-center sm:text-left">
                        <h2 class="text-xl font-extrabold text-foreground">
                            {{ userName }}
                        </h2>
                        <p class="text-xs font-medium text-muted-foreground">
                            Paciente · Portal de Salud MedicalApp
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5 p-6 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <span
                            class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Nombre completo
                        </span>
                        <div
                            class="rounded-lg border border-border/60 bg-muted/40 px-3.5 py-2.5 text-sm font-medium text-foreground"
                        >
                            {{ userName }}
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <span
                            class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Correo electrónico
                        </span>
                        <div
                            class="rounded-lg border border-border/60 bg-muted/40 px-3.5 py-2.5 text-sm font-medium text-foreground"
                        >
                            {{ userEmail }}
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <span
                            class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Teléfono
                        </span>
                        <div
                            class="rounded-lg border border-border/60 bg-muted/40 px-3.5 py-2.5 text-sm font-medium text-foreground"
                        >
                            +58 412 123 4567
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <span
                            class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Rol actual
                        </span>
                        <div
                            class="rounded-lg border border-border/60 bg-muted/40 px-3.5 py-2.5 text-sm font-medium text-foreground"
                        >
                            Paciente
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <span
                            class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Último acceso
                        </span>
                        <div
                            class="rounded-lg border border-border/60 bg-muted/40 px-3.5 py-2.5 text-sm font-medium text-foreground"
                        >
                            Hoy, 09:30 AM
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <span
                            class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            ID de paciente
                        </span>
                        <div
                            class="rounded-lg border border-border/60 bg-muted/40 px-3.5 py-2.5 text-sm font-medium text-foreground tabular-nums"
                        >
                            {{ userCode }}
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- SECCIÓN 3: PREFERENCIAS -->
        <div
            v-else
            class="max-w-2xl space-y-5"
        >
            <!-- Notificaciones -->
            <section
                class="app-surface-card overflow-hidden"
            >
                <div class="border-b border-border px-5 py-4">
                    <h2 class="text-sm font-bold text-foreground">
                        Notificaciones
                    </h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Configura cómo recibes las alertas médicas
                    </p>
                </div>

                <div class="divide-y divide-border/60">
                    <div
                        class="flex items-center justify-between gap-4 px-5 py-4"
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/12 text-primary"
                            >
                                <Bell class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-foreground">
                                    Notificaciones push
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    Recibe alertas de citas en tiempo real
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            role="switch"
                            :aria-checked="preferences.pushNotifications"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors"
                            :class="
                                preferences.pushNotifications
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="
                                togglePreference(
                                    'pushNotifications',
                                    'Notificaciones push',
                                )
                            "
                        >
                            <span
                                class="inline-block h-4 w-4 rounded-full bg-card shadow-xs transition-transform"
                                :class="
                                    preferences.pushNotifications
                                        ? 'translate-x-6'
                                        : 'translate-x-1'
                                "
                            />
                        </button>
                    </div>

                    <div
                        class="flex items-center justify-between gap-4 px-5 py-4"
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-500/12 text-sky-600 dark:text-sky-400"
                            >
                                <Mail class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-foreground">
                                    Notificaciones por email
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    Confirmaciones y recordatorios por correo
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            role="switch"
                            :aria-checked="preferences.emailNotifications"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors"
                            :class="
                                preferences.emailNotifications
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="
                                togglePreference(
                                    'emailNotifications',
                                    'Notificaciones por email',
                                )
                            "
                        >
                            <span
                                class="inline-block h-4 w-4 rounded-full bg-card shadow-xs transition-transform"
                                :class="
                                    preferences.emailNotifications
                                        ? 'translate-x-6'
                                        : 'translate-x-1'
                                "
                            />
                        </button>
                    </div>

                    <div
                        class="flex items-center justify-between gap-4 px-5 py-4"
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400"
                            >
                                <FileText class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-foreground">
                                    Resumen semanal
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    Informe cada lunes con tu agenda de salud
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            role="switch"
                            :aria-checked="preferences.weeklySummary"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors"
                            :class="
                                preferences.weeklySummary
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="
                                togglePreference(
                                    'weeklySummary',
                                    'Resumen semanal',
                                )
                            "
                        >
                            <span
                                class="inline-block h-4 w-4 rounded-full bg-card shadow-xs transition-transform"
                                :class="
                                    preferences.weeklySummary
                                        ? 'translate-x-6'
                                        : 'translate-x-1'
                                "
                            />
                        </button>
                    </div>
                </div>
            </section>

            <!-- Seguridad y Densidad -->
            <section
                class="app-surface-card overflow-hidden"
            >
                <div class="border-b border-border px-5 py-4">
                    <h2 class="text-sm font-bold text-foreground">
                        Seguridad y Visualización
                    </h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Protege tu cuenta y ajusta la densidad del tablero
                    </p>
                </div>

                <div class="divide-y divide-border/60">
                    <div
                        class="flex items-center justify-between gap-4 px-5 py-4"
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/12 text-primary"
                            >
                                <LayoutGrid class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-foreground">
                                    Diseño compacto
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    Reduce el espaciado entre tarjetas
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            role="switch"
                            :aria-checked="preferences.compactLayout"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors"
                            :class="
                                preferences.compactLayout
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="
                                togglePreference(
                                    'compactLayout',
                                    'Diseño compacto',
                                )
                            "
                        >
                            <span
                                class="inline-block h-4 w-4 rounded-full bg-card shadow-xs transition-transform"
                                :class="
                                    preferences.compactLayout
                                        ? 'translate-x-6'
                                        : 'translate-x-1'
                                "
                            />
                        </button>
                    </div>

                    <div
                        class="flex items-center justify-between gap-4 px-5 py-4"
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-500/12 text-rose-600 dark:text-rose-400"
                            >
                                <Lock class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-foreground">
                                    Autenticación de dos pasos
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    Añade una capa extra de protección a tu historial
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            role="switch"
                            :aria-checked="preferences.twoFactor"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors"
                            :class="
                                preferences.twoFactor
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="
                                togglePreference(
                                    'twoFactor',
                                    'Autenticación de dos pasos',
                                )
                            "
                        >
                            <span
                                class="inline-block h-4 w-4 rounded-full bg-card shadow-xs transition-transform"
                                :class="
                                    preferences.twoFactor
                                        ? 'translate-x-6'
                                        : 'translate-x-1'
                                "
                            />
                        </button>
                    </div>

                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left transition-colors hover:bg-primary/5"
                        @click="
                            showToast(
                                'Puedes actualizar tu contraseña desde Configuración > Seguridad',
                            )
                        "
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400"
                            >
                                <Shield class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-foreground">
                                    Cambiar contraseña
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    Actualiza tu contraseña regularmente
                                </div>
                            </div>
                        </div>
                        <ChevronRight class="h-4 w-4 text-muted-foreground" />
                    </button>
                </div>
            </section>
        </div>

        <!-- Toast flotante -->
        <Transition name="toast-pop">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed bottom-6 left-1/2 z-50 flex -translate-x-1/2 items-center gap-2 rounded-xl bg-foreground px-4 py-2.5 text-xs font-semibold text-background shadow-lg"
            >
                <Check class="h-4 w-4 text-primary" />
                <span>{{ toastText }}</span>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.banner-collapse {
    grid-template-rows: 0fr;
    opacity: 0;
    transform: translateY(-4px);
    pointer-events: none;
    transition:
        grid-template-rows 220ms cubic-bezier(0.22, 1, 0.36, 1),
        opacity 180ms ease-out,
        transform 220ms cubic-bezier(0.22, 1, 0.36, 1);
}

.banner-collapse--open {
    grid-template-rows: 1fr;
    opacity: 1;
    transform: translateY(0);
    pointer-events: auto;
}

.toast-pop-enter-active,
.toast-pop-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.toast-pop-enter-from,
.toast-pop-leave-to {
    opacity: 0;
    transform: translate(-50%, 16px);
}

@media (prefers-reduced-motion: reduce) {
    .banner-collapse,
    .toast-pop-enter-active,
    .toast-pop-leave-active {
        transition: none;
    }
}
</style>
