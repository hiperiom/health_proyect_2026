<script setup lang="ts">
import {
    AlertTriangle,
    Briefcase,
    Check,
    CheckSquare,
    Clock,
    CreditCard,
    FileText,
    FlaskConical,
    History,
    Info,
    MapPin,
    MessageCircle,
    Minus,
    Printer,
    Save,
    SquarePen,
    Star,
    Stethoscope,
    User,
} from '@lucide/vue';
import { ref } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type {
    DetailSectionKey,
    ModuleIndicatorStatus,
    RiskLevel,
    TrackedPatient,
} from '@/types/patient_tracking';

const props = defineProps<{
    patient: TrackedPatient;
    isHighlighted?: boolean;
}>();

const emit = defineEmits<{
    openSection: [payload: { patient: TrackedPatient; section: DetailSectionKey }];
    toggleVip: [patientId: number];
    cycleRisk: [patientId: number];
    saveRow: [patient: TrackedPatient];
    printRow: [patient: TrackedPatient];
}>();

const justSaved = ref(false);

function handleSave(): void {
    emit('saveRow', props.patient);
    justSaved.value = true;
    setTimeout(() => {
        justSaved.value = false;
    }, 1500);
}

function riskConfig(level: RiskLevel): { label: string; badgeClass: string } {
    switch (level) {
        case 'high':
            return {
                label: 'ALTO',
                badgeClass:
                    'bg-rose-500/12 text-rose-700 border-rose-500/20 dark:bg-rose-500/18 dark:text-rose-300',
            };
        case 'medium':
            return {
                label: 'MEDIO',
                badgeClass:
                    'bg-amber-500/12 text-amber-700 border-amber-500/20 dark:bg-amber-500/18 dark:text-amber-300',
            };
        default:
            return {
                label: 'BAJO',
                badgeClass:
                    'bg-emerald-500/12 text-emerald-700 border-emerald-500/20 dark:bg-emerald-500/18 dark:text-emerald-300',
            };
    }
}

function dotClass(status: ModuleIndicatorStatus): string {
    if (status === 'done') {
        return 'bg-emerald-600 text-white';
    }
    if (status === 'pending') {
        return 'bg-amber-500 text-white';
    }

    return 'bg-muted-foreground/30 text-transparent';
}
</script>

<template>
    <div
        class="flex flex-col gap-3 px-4 py-3.5 transition-colors lg:flex-row lg:items-center lg:justify-between"
        :class="
            isHighlighted
                ? 'bg-primary/[0.04] hover:bg-primary/[0.06]'
                : 'hover:bg-muted/25'
        "
    >
        <!-- Left Group: Location/Timer + Fluid Patient Clinical Card -->
        <div class="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-stretch">
            <!-- Zone A: Location & Elapsed Stay Time -->
            <div
                class="flex shrink-0 flex-row gap-2 sm:w-[104px] sm:flex-col sm:justify-between"
            >
                <div
                    class="flex flex-1 flex-col items-center justify-center rounded-lg border border-border bg-muted/25 px-2 py-2 text-center"
                >
                    <MapPin class="mb-1 size-3.5 text-muted-foreground" />
                    <span
                        class="text-[10px] leading-tight font-bold tracking-tight text-foreground uppercase"
                    >
                        {{ patient.locationCode }}
                    </span>
                </div>

                <div
                    class="flex flex-1 flex-col items-center justify-center rounded-lg border border-primary/25 bg-primary/10 px-2 py-2 text-center text-primary"
                >
                    <span
                        class="text-[9px] font-semibold tracking-wide uppercase opacity-85"
                    >
                        Estancia
                    </span>
                    <span
                        class="mt-0.5 text-[11px] leading-tight font-bold tabular-nums"
                    >
                        {{ patient.elapsedLabel }}
                    </span>
                </div>
            </div>

            <!-- Zone B: Clinical Patient Details (Fluid, zero horizontal void) -->
            <div
                class="min-w-0 flex-1 rounded-lg border border-border/80 bg-muted/15 p-3.5"
            >
                <!-- Card Top: Identity + Metadata + Risk/VIP -->
                <div
                    class="flex flex-wrap items-start justify-between gap-3 border-b border-border/70 pb-3"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                        >
                            <User class="size-5 stroke-[1.75]" />
                        </div>

                        <div class="min-w-0">
                            <p
                                class="truncate text-sm font-semibold text-foreground"
                                :title="patient.fullName"
                            >
                                {{ patient.fullName }}
                            </p>

                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground tabular-nums">
                                <span class="inline-flex items-center gap-1 font-medium text-foreground/85">
                                    <CreditCard class="size-3 shrink-0 text-muted-foreground" />
                                    {{ patient.documentId }}
                                </span>

                                <span class="inline-flex items-center gap-1">
                                    <Clock class="size-3 shrink-0 text-muted-foreground" />
                                    {{ patient.age }} años
                                </span>

                                <span class="font-medium">
                                    {{ patient.gender === 'M' ? 'Masculino' : 'Femenino' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Right side of card top: Risk/VIP pills + quick toggles -->
                    <div class="flex shrink-0 flex-col items-end gap-2">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold tracking-wide uppercase"
                                :class="riskConfig(patient.riskLevel).badgeClass"
                            >
                                <AlertTriangle class="size-3" />
                                {{ riskConfig(patient.riskLevel).label }}
                            </span>

                            <span
                                v-if="patient.isVip"
                                class="inline-flex items-center gap-1 rounded-md border border-amber-500/25 bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold tracking-wide text-amber-700 uppercase dark:text-amber-300"
                            >
                                <Star class="size-3 fill-current" />
                                VIP
                            </span>
                        </div>

                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                :aria-label="`Editar ficha de ${patient.fullName}`"
                                class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'patient_info',
                                    })
                                "
                            >
                                <SquarePen class="size-3.5" />
                            </button>

                            <button
                                type="button"
                                :aria-label="`Cambiar nivel de riesgo de ${patient.fullName}`"
                                title="Alternar nivel de riesgo (Bajo / Medio / Alto)"
                                class="rounded-md p-1 transition-colors hover:bg-muted"
                                :class="
                                    patient.riskLevel === 'high'
                                        ? 'text-rose-600 dark:text-rose-400'
                                        : patient.riskLevel === 'medium'
                                          ? 'text-amber-600 dark:text-amber-400'
                                          : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="emit('cycleRisk', patient.id)"
                            >
                                <AlertTriangle class="size-3.5" />
                            </button>

                            <button
                                type="button"
                                :aria-label="
                                    patient.isVip
                                        ? `Quitar estado VIP de ${patient.fullName}`
                                        : `Marcar como VIP a ${patient.fullName}`
                                "
                                title="Alternar paciente VIP"
                                class="rounded-md p-1 transition-colors hover:bg-muted"
                                :class="
                                    patient.isVip
                                        ? 'text-amber-500'
                                        : 'text-muted-foreground hover:text-amber-500'
                                "
                                @click="emit('toggleVip', patient.id)"
                            >
                                <Star
                                    class="size-3.5"
                                    :class="{ 'fill-current': patient.isVip }"
                                />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Card Bottom: 5 Clinical Action Icon Buttons with clear labels -->
                <div class="flex flex-wrap items-center gap-2 pt-3">
                    <!-- 1. Info (i) -->
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                :aria-label="`Información y datos administrativos de ${patient.fullName}`"
                                class="relative inline-flex h-9 items-center gap-1.5 rounded-lg bg-primary px-2.5 text-xs font-medium text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <Info class="size-3.5" />
                                <span>Ficha</span>
                                <span
                                    class="absolute -top-1 -right-1 flex size-3.5 items-center justify-center rounded-full ring-2 ring-card"
                                    :class="dotClass(patient.indicators.info)"
                                >
                                    <Check
                                        v-if="patient.indicators.info === 'done'"
                                        class="size-2.5 stroke-[3]"
                                    />
                                    <Minus
                                        v-else-if="
                                            patient.indicators.info === 'pending'
                                        "
                                        class="size-2.5 stroke-[3]"
                                    />
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" class="w-56">
                            <DropdownMenuItem
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'patient_info',
                                    })
                                "
                            >
                                <User class="size-4 text-muted-foreground" />
                                Información del paciente
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'admin_data',
                                    })
                                "
                            >
                                <Briefcase class="size-4 text-muted-foreground" />
                                Datos administrativos
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <!-- 2. Historia Clínica (H) -->
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                :aria-label="`Historia clínica y episodios de ${patient.fullName}`"
                                class="relative inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:border-primary/50 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <FileText class="size-3.5 text-muted-foreground" />
                                <span>Historia</span>
                                <span
                                    class="absolute -top-1 -right-1 flex size-3.5 items-center justify-center rounded-full ring-2 ring-card"
                                    :class="dotClass(patient.indicators.history)"
                                >
                                    <Check
                                        v-if="
                                            patient.indicators.history === 'done'
                                        "
                                        class="size-2.5 stroke-[3]"
                                    />
                                    <Minus
                                        v-else-if="
                                            patient.indicators.history ===
                                            'pending'
                                        "
                                        class="size-2.5 stroke-[3]"
                                    />
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" class="w-52">
                            <DropdownMenuItem
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'current_episode',
                                    })
                                "
                            >
                                <FileText class="size-4 text-muted-foreground" />
                                Episodio actual
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'past_episodes',
                                    })
                                "
                            >
                                <History class="size-4 text-muted-foreground" />
                                Episodios anteriores
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <!-- 3. Estudios / Exámenes (e) -->
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                :aria-label="`Estudios y exámenes de ${patient.fullName}`"
                                class="relative inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:border-primary/50 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <FlaskConical class="size-3.5 text-muted-foreground" />
                                <span>Estudios</span>
                                <span
                                    class="absolute -top-1 -right-1 flex size-3.5 items-center justify-center rounded-full ring-2 ring-card"
                                    :class="dotClass(patient.indicators.studies)"
                                >
                                    <Check
                                        v-if="
                                            patient.indicators.studies === 'done'
                                        "
                                        class="size-2.5 stroke-[3]"
                                    />
                                    <Minus
                                        v-else-if="
                                            patient.indicators.studies ===
                                            'pending'
                                        "
                                        class="size-2.5 stroke-[3]"
                                    />
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" class="w-52">
                            <DropdownMenuItem
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'studies',
                                    })
                                "
                            >
                                <FlaskConical
                                    class="size-4 text-muted-foreground"
                                />
                                Laboratorios e imágenes
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <!-- 4. Evolución / Tareas pendientes -->
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                :aria-label="`Evolución e indicaciones de ${patient.fullName}`"
                                class="relative inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:border-primary/50 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <CheckSquare class="size-3.5 text-primary" />
                                <span>Evolución</span>
                                <span
                                    class="absolute -top-1 -right-1 flex size-3.5 items-center justify-center rounded-full ring-2 ring-card"
                                    :class="dotClass(patient.indicators.tasks)"
                                >
                                    <Check
                                        v-if="patient.indicators.tasks === 'done'"
                                        class="size-2.5 stroke-[3]"
                                    />
                                    <Minus
                                        v-else-if="
                                            patient.indicators.tasks ===
                                            'pending'
                                        "
                                        class="size-2.5 stroke-[3]"
                                    />
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" class="w-56">
                            <DropdownMenuItem
                                @click="
                                    emit('openSection', {
                                        patient,
                                        section: 'evolution',
                                    })
                                "
                            >
                                <Stethoscope
                                    class="size-4 text-muted-foreground"
                                />
                                Evolución e indicaciones
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <!-- 5. WhatsApp / Contacto (when available) -->
                    <button
                        v-if="patient.hasWhatsapp"
                        type="button"
                        :aria-label="`Contacto directo con ${patient.fullName}`"
                        class="flex size-9 items-center justify-center rounded-lg border border-emerald-500/55 bg-emerald-500/10 text-emerald-600 shadow-2xs transition-colors hover:bg-emerald-500/20 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-emerald-400"
                        @click="
                            emit('openSection', {
                                patient,
                                section: 'contact',
                            })
                        "
                    >
                        <MessageCircle class="size-4" />
                    </button>
                </div>
            </div>
        </div>

        <!-- Right Group: Stacked Guardar & Imprimir Buttons -->
        <div
            class="flex shrink-0 flex-row gap-2 lg:w-[120px] lg:flex-col lg:justify-center"
        >
            <button
                type="button"
                class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-colors active:scale-[0.98] lg:flex-none"
                :class="
                    justSaved
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-primary/45 bg-primary/10 text-primary hover:bg-primary/15'
                "
                @click="handleSave"
            >
                <Check v-if="justSaved" class="size-3.5" />
                <Save v-else class="size-3.5" />
                {{ justSaved ? 'Guardado' : 'Guardar' }}
            </button>

            <button
                type="button"
                class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/60 active:scale-[0.98] lg:flex-none"
                @click="emit('printRow', patient)"
            >
                <Printer class="size-3.5 text-muted-foreground" />
                Imprimir
            </button>
        </div>
    </div>
</template>
