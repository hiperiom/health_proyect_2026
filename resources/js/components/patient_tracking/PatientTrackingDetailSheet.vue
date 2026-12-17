<script setup lang="ts">
import {
    Activity,
    AlertTriangle,
    Briefcase,
    CheckCircle2,
    Clock,
    FileText,
    FlaskConical,
    History,
    LogOut,
    MapPin,
    MessageCircle,
    Printer,
    Star,
    Stethoscope,
    User,
} from '@lucide/vue';
import { ref, watch } from 'vue';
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
import type {
    DetailSectionKey,
    TrackedPatient,
} from '@/types/patient_tracking';

const props = defineProps<{
    open: boolean;
    patient: TrackedPatient | null;
    initialSection: DetailSectionKey;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    discharge: [patientId: number];
    print: [patient: TrackedPatient];
}>();

const activeTab = ref<DetailSectionKey>(props.initialSection);

watch(
    () => [props.open, props.initialSection] as const,
    ([isOpen, nextSection]) => {
        if (isOpen) {
            activeTab.value = nextSection;
        }
    },
);

const TABS: Array<{ key: DetailSectionKey; label: string }> = [
    { key: 'patient_info', label: 'Paciente' },
    { key: 'admin_data', label: 'Administrativo' },
    { key: 'current_episode', label: 'Episodio actual' },
    { key: 'past_episodes', label: 'Anteriores' },
    { key: 'studies', label: 'Estudios' },
    { key: 'evolution', label: 'Evolución' },
];

function riskLabel(level: TrackedPatient['riskLevel']): string {
    if (level === 'high') return 'Alto riesgo';
    if (level === 'medium') return 'Riesgo medio';

    return 'Bajo riesgo';
}
</script>

<template>
    <Sheet :open="open" @update:open="(val) => emit('update:open', val)">
        <SheetContent class="overflow-y-auto sm:max-w-xl">
            <template v-if="patient">
                <SheetHeader>
                    <div class="flex flex-wrap items-center gap-2">
                        <SheetTitle>{{ patient.fullName }}</SheetTitle>
                        <span
                            v-if="patient.isVip"
                            class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300"
                        >
                            <Star class="size-3 fill-current" />
                            VIP
                        </span>
                    </div>
                    <SheetDescription class="flex flex-wrap items-center gap-2">
                        <span class="tabular-nums">{{ patient.documentId }}</span>
                        <span>·</span>
                        <span>{{ patient.age }} años</span>
                        <span>·</span>
                        <span class="inline-flex items-center gap-1 font-medium text-foreground">
                            <MapPin class="size-3.5 text-primary" />
                            {{ patient.locationCode }} ({{ patient.serviceArea }})
                        </span>
                    </SheetDescription>
                </SheetHeader>

                <!-- Tab Switcher -->
                <div class="mt-4 flex flex-wrap gap-1.5 border-b border-border px-4 pb-3">
                    <button
                        v-for="tab in TABS"
                        :key="tab.key"
                        type="button"
                        class="rounded-md px-2.5 py-1.5 text-xs font-medium transition-colors"
                        :class="
                            activeTab === tab.key
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted/60 text-muted-foreground hover:text-foreground'
                        "
                        @click="activeTab = tab.key"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div class="space-y-4 px-4 py-4 text-sm">
                    <!-- 1. Información del paciente -->
                    <div v-if="activeTab === 'patient_info'" class="space-y-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">
                                    Cédula / Documento
                                </p>
                                <p class="mt-0.5 font-semibold text-foreground tabular-nums">
                                    {{ patient.documentId }}
                                </p>
                            </div>
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">
                                    Edad y Género
                                </p>
                                <p class="mt-0.5 font-semibold text-foreground">
                                    {{ patient.age }} años ·
                                    {{
                                        patient.gender === 'M'
                                            ? 'Masculino'
                                            : 'Femenino'
                                    }}
                                </p>
                            </div>
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">
                                    Nivel de riesgo
                                </p>
                                <p class="mt-0.5 inline-flex items-center gap-1.5 font-semibold text-foreground">
                                    <AlertTriangle class="size-4 text-amber-500" />
                                    {{ riskLabel(patient.riskLevel) }}
                                </p>
                            </div>
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">
                                    Tiempo de estancia
                                </p>
                                <p class="mt-0.5 inline-flex items-center gap-1.5 font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                    <Clock class="size-4" />
                                    {{ patient.elapsedLabel }}
                                </p>
                            </div>
                        </div>

                        <div class="rounded-lg border border-border bg-card p-3.5">
                            <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                <Activity class="size-4 text-primary" />
                                Signos vitales recientes
                            </div>
                            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                <div class="rounded-md bg-muted/40 p-2 text-center">
                                    <p class="text-[11px] text-muted-foreground">T.A.</p>
                                    <p class="text-xs font-semibold tabular-nums">{{ patient.vitals.bp }}</p>
                                </div>
                                <div class="rounded-md bg-muted/40 p-2 text-center">
                                    <p class="text-[11px] text-muted-foreground">F.C.</p>
                                    <p class="text-xs font-semibold tabular-nums">{{ patient.vitals.hr }}</p>
                                </div>
                                <div class="rounded-md bg-muted/40 p-2 text-center">
                                    <p class="text-[11px] text-muted-foreground">Temp.</p>
                                    <p class="text-xs font-semibold tabular-nums">{{ patient.vitals.temp }}</p>
                                </div>
                                <div class="rounded-md bg-muted/40 p-2 text-center">
                                    <p class="text-[11px] text-muted-foreground">SpO₂</p>
                                    <p class="text-xs font-semibold tabular-nums">{{ patient.vitals.spo2 }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Datos administrativos -->
                    <div v-else-if="activeTab === 'admin_data'" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <Briefcase class="size-4 text-primary" />
                            Cobertura y Admisión
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">Aseguradora / Convenio</p>
                                <p class="mt-0.5 font-medium text-foreground">{{ patient.insurer }}</p>
                            </div>
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">Tipo de ingreso</p>
                                <p class="mt-0.5 font-medium text-foreground">{{ patient.admissionType }}</p>
                            </div>
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">Fecha y hora de ingreso</p>
                                <p class="mt-0.5 font-medium text-foreground">{{ patient.admissionDate }}</p>
                            </div>
                            <div class="rounded-lg border border-border bg-muted/20 p-3">
                                <p class="text-xs text-muted-foreground">Teléfono / WhatsApp</p>
                                <p class="mt-0.5 font-medium text-foreground tabular-nums">
                                    {{ patient.phone ?? 'No registrado' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Episodio actual -->
                    <div v-else-if="activeTab === 'current_episode'" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <FileText class="size-4 text-primary" />
                            Resumen del episodio activo
                        </div>
                        <div class="space-y-3 rounded-lg border border-border bg-muted/20 p-3.5">
                            <div>
                                <p class="text-xs text-muted-foreground">Médico tratante</p>
                                <p class="mt-0.5 font-semibold text-foreground">{{ patient.attendingDoctor }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-muted-foreground">Motivo de consulta</p>
                                <div class="mt-0.5 text-foreground">
                                    <RichTextContent :content="patient.chiefComplaint" compact />
                                </div>
                            </div>
                            <div>
                                <p class="text-xs text-muted-foreground">Impresión diagnóstica</p>
                                <p class="mt-0.5 font-medium text-foreground">{{ patient.diagnosis }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-muted-foreground">Nota clínica</p>
                                <p class="mt-0.5 text-muted-foreground">{{ patient.notes }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Episodios anteriores -->
                    <div v-else-if="activeTab === 'past_episodes'" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <History class="size-4 text-primary" />
                            Historial de episodios previos
                        </div>
                        <div v-if="patient.pastEpisodes.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            No registra episodios previos en la institución.
                        </div>
                        <div
                            v-for="(ep, idx) in patient.pastEpisodes"
                            :key="idx"
                            class="rounded-lg border border-border bg-muted/20 p-3"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-foreground">{{ ep.area }}</span>
                                <span class="text-xs text-muted-foreground tabular-nums">{{ ep.date }}</span>
                            </div>
                            <p class="mt-1 text-xs text-foreground">{{ ep.diagnosis }}</p>
                            <p class="mt-1 text-[11px] text-muted-foreground">Atendido por: {{ ep.doctor }}</p>
                        </div>
                    </div>

                    <!-- 5. Estudios -->
                    <div v-else-if="activeTab === 'studies'" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <FlaskConical class="size-4 text-primary" />
                            Laboratorios e imágenes solicitadas
                        </div>
                        <div v-if="patient.studiesList.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            No hay estudios solicitados en este episodio.
                        </div>
                        <div
                            v-for="(study, idx) in patient.studiesList"
                            :key="idx"
                            class="flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/20 p-3"
                        >
                            <div>
                                <p class="text-xs font-semibold text-foreground">{{ study.name }}</p>
                                <p class="text-[11px] text-muted-foreground">Solicitado: {{ study.requestedAt }}</p>
                            </div>
                            <span
                                class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                :class="
                                    study.status === 'Completado'
                                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                        : study.status === 'En proceso'
                                          ? 'bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                          : 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                "
                            >
                                {{ study.status }}
                            </span>
                        </div>
                    </div>

                    <!-- 6. Evolución / Tareas -->
                    <div v-else-if="activeTab === 'evolution'" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <Stethoscope class="size-4 text-primary" />
                            Pendientes clínicos e indicaciones
                        </div>
                        <div v-if="patient.pendingTasks.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Sin indicaciones pendientes por ejecutar.
                        </div>
                        <ul v-else class="space-y-2">
                            <li
                                v-for="(task, idx) in patient.pendingTasks"
                                :key="idx"
                                class="flex items-start gap-2 rounded-lg border border-border bg-muted/20 p-3 text-xs text-foreground"
                            >
                                <CheckCircle2 class="mt-0.5 size-4 shrink-0 text-primary" />
                                <span>{{ task }}</span>
                            </li>
                        </ul>
                    </div>

                    <!-- 7. Contacto / WhatsApp -->
                    <div v-else-if="activeTab === 'contact'" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <MessageCircle class="size-4 text-emerald-600" />
                            Comunicación con paciente / familiar
                        </div>
                        <div class="rounded-lg border border-border bg-muted/20 p-4">
                            <p class="text-xs text-muted-foreground">Número registrado</p>
                            <p class="mt-1 text-base font-semibold text-foreground tabular-nums">
                                {{ patient.phone ?? 'Sin número de contacto' }}
                            </p>
                            <p class="mt-2 text-xs text-muted-foreground">
                                Esta vista previa de mensajería se conectará al canal de notificaciones clínicas en la siguiente fase backend.
                            </p>
                        </div>
                    </div>
                </div>

                <SheetFooter
                    class="flex-row items-center justify-between gap-2 border-t border-border px-4 pt-4"
                >
                    <Button
                        type="button"
                        variant="outline"
                        class="text-destructive hover:text-destructive"
                        @click="emit('discharge', patient.id)"
                    >
                        <LogOut class="size-4" />
                        Registrar egreso
                    </Button>

                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="emit('print', patient)"
                        >
                            <Printer class="size-4" />
                            Imprimir
                        </Button>
                        <SheetClose as-child>
                            <Button type="button">Cerrar</Button>
                        </SheetClose>
                    </div>
                </SheetFooter>
            </template>
        </SheetContent>
    </Sheet>
</template>
