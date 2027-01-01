<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ClipboardList, CheckCircle2, Video } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import TelemedicineClinicalPanel from '@/components/telemedicine/TelemedicineClinicalPanel.vue';
import TelemedicineDocumentPreviewDialog from '@/components/telemedicine/TelemedicineDocumentPreviewDialog.vue';
import TelemedicineVideoStage from '@/components/telemedicine/TelemedicineVideoStage.vue';
import { Badge } from '@/components/ui/badge';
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
import { dashboard } from '@/routes';
import { index as telemedicineIndexRoute } from '@/routes/telemedicine';
import type {
    TelemedicineCertificate,
    TelemedicineLabOrder,
    TelemedicinePrescription,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Telemedicina', href: telemedicineIndexRoute().url },
        ],
    }),
});

const props = defineProps<{
    sessions: TelemedicineSessionDto[];
    initialSessionId?: number | null;
    openviduConfigured: boolean;
}>();

const localSessions = ref<TelemedicineSessionDto[]>(
    props.sessions.map((s) => ({
        ...s,
        prescriptions: [...(s.prescriptions ?? [])],
        lab_orders: [...(s.lab_orders ?? [])],
        certificates: [...(s.certificates ?? [])],
    })),
);

function resolveInitialSessionId(preferredId?: number | null): string {
    if (
        preferredId !== null &&
        preferredId !== undefined &&
        localSessions.value.some((s) => s.id === preferredId)
    ) {
        return String(preferredId);
    }

    return localSessions.value[0] ? String(localSessions.value[0].id) : '';
}

const activeSessionId = ref<string>(
    resolveInitialSessionId(props.initialSessionId),
);

watch(
    () => props.initialSessionId,
    (nextId) => {
        if (
            nextId !== null &&
            nextId !== undefined &&
            localSessions.value.some((s) => s.id === nextId)
        ) {
            activeSessionId.value = String(nextId);
        }
    },
);
const clinicalPanelOpen = ref(true);
const isMobileViewport = ref(false);
const mobilePanelOpen = ref(false);
let mediaQuery: MediaQueryList | null = null;

function syncViewport(): void {
    isMobileViewport.value = mediaQuery?.matches ?? false;
    if (!isMobileViewport.value) {
        mobilePanelOpen.value = false;
    }
}

onMounted(() => {
    if (typeof window === 'undefined' || !window.matchMedia) {
        return;
    }
    mediaQuery = window.matchMedia('(max-width: 1023.98px)');
    syncViewport();
    mediaQuery.addEventListener('change', syncViewport);
});

const activeSession = computed<TelemedicineSessionDto | null>(
    () =>
        localSessions.value.find(
            (s) => String(s.id) === activeSessionId.value,
        ) ?? null,
);

const effectivePanelOpen = computed(() =>
    isMobileViewport.value ? mobilePanelOpen.value : clinicalPanelOpen.value,
);

const clinicalItemsCount = computed(() => {
    if (!activeSession.value) {
        return 0;
    }
    return (
        activeSession.value.prescriptions.length +
        activeSession.value.lab_orders.length +
        activeSession.value.certificates.length
    );
});

function handleTogglePanel(): void {
    if (isMobileViewport.value) {
        mobilePanelOpen.value = !mobilePanelOpen.value;
        return;
    }
    clinicalPanelOpen.value = !clinicalPanelOpen.value;
}

const previewOpen = ref(false);
const previewPrescription = ref<TelemedicinePrescription | null>(null);
const previewCertificate = ref<TelemedicineCertificate | null>(null);

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (mediaQuery) {
        mediaQuery.removeEventListener('change', syncViewport);
    }
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(payload: { title: string; message: string }): void {
    toastTitle.value = payload.title;
    toastMessage.value = payload.message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3200);
}

function openPrescriptionPreview(prescription: TelemedicinePrescription): void {
    previewCertificate.value = null;
    previewPrescription.value = prescription;
    previewOpen.value = true;
}

function openCertificatePreview(certificate: TelemedicineCertificate): void {
    previewPrescription.value = null;
    previewCertificate.value = certificate;
    previewOpen.value = true;
}

function handleSessionEnded(payload: {
    status: string;
    ended_at: string | null;
}): void {
    if (!activeSession.value) {
        return;
    }
    activeSession.value.status =
        payload.status as TelemedicineSessionDto['status'];
    activeSession.value.ended_at = payload.ended_at;
}

function handleSessionReopened(payload: {
    status: string;
    started_at: string | null;
    ended_at: string | null;
}): void {
    if (!activeSession.value) {
        return;
    }
    activeSession.value.status =
        payload.status as TelemedicineSessionDto['status'];
    activeSession.value.started_at = payload.started_at;
    activeSession.value.ended_at = payload.ended_at;
}
</script>

<template>
    <div class="crud-page pb-6">
        <Head title="Telemedicina" />

        <!-- Cabecera compacta de Telemedicina -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Telemedicina"
                description="Videoconsulta clínica con OpenVidu y documentación asistencial en tiempo real."
            />

            <div class="flex flex-wrap items-center gap-2">
                <div
                    v-if="localSessions.length > 1"
                    class="w-full sm:w-[240px]"
                >
                    <Select v-model="activeSessionId">
                        <SelectTrigger
                            id="tlm-session-select"
                            aria-label="Seleccionar teleconsulta"
                            class="min-h-11 sm:min-h-9 w-full bg-card text-base sm:text-xs"
                        >
                            <SelectValue placeholder="Seleccionar consulta" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="item in localSessions"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.code }} · {{ item.patient.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Badge
                    v-if="activeSession"
                    :variant="
                        activeSession.status === 'completed'
                            ? 'secondary'
                            : 'outline'
                    "
                    class="h-7 px-2.5 text-xs"
                >
                    {{
                        activeSession.status === 'completed'
                            ? 'Consulta finalizada'
                            : activeSession.status === 'active'
                              ? 'Consulta en curso'
                              : 'Programada'
                    }}
                </Badge>
            </div>
        </div>

        <!-- Estado vacío cuando el usuario no tiene teleconsultas asignadas -->
        <section
            v-if="!activeSession"
            class="app-surface-card flex flex-col items-center justify-center px-6 py-16 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Video class="size-6" />
            </div>
            <h2 class="mt-4 text-base font-semibold text-foreground">
                No tienes teleconsultas asignadas en este momento
            </h2>
            <p class="mt-1 max-w-md text-xs text-muted-foreground">
                Solo el médico y el paciente asignados a una sesión activa
                pueden acceder a la sala de videollamada de OpenVidu.
            </p>
        </section>

        <!-- LAYOUT SPLIT-SCREEN (Izquierda 68% OpenVidu | Derecha 32% Panel Clínico Colapsable / Bottom Sheet móvil) -->
        <div
            v-else
            class="flex flex-col gap-4 lg:flex-row lg:items-stretch"
        >
            <div
                class="min-w-0"
                :class="
                    clinicalPanelOpen
                        ? 'w-full lg:w-[66%] xl:w-[68%]'
                        : 'w-full'
                "
            >
                <TelemedicineVideoStage
                    :key="activeSession.id"
                    :session="activeSession"
                    :panel-open="effectivePanelOpen"
                    @toggle-panel="handleTogglePanel"
                    @session-ended="handleSessionEnded"
                    @session-reopened="handleSessionReopened"
                    @notify="showToast"
                />
            </div>

            <!-- Disparador rápido en móvil (< 1024px) para abrir el Panel Clínico en Bottom Sheet -->
            <button
                type="button"
                class="btn btn-outline-primary d-flex d-lg-none align-items-center justify-content-between gap-2 w-100"
                style="min-height: 2.75rem"
                @click="mobilePanelOpen = true"
            >
                <span class="d-inline-flex align-items-center gap-2 text-start">
                    <ClipboardList :size="16" aria-hidden="true" />
                    <span>Panel clínico (Historia, Récipes, Labs)</span>
                </span>
                <span
                    v-if="clinicalItemsCount > 0"
                    class="clinic-mobile-filter-badge clinic-tabular"
                >
                    {{ clinicalItemsCount }}
                </span>
            </button>

            <div
                v-if="!isMobileViewport"
                v-show="clinicalPanelOpen"
                class="d-none d-lg-block w-full min-w-0 lg:w-[34%] xl:w-[32%]"
            >
                <TelemedicineClinicalPanel
                    :session="activeSession"
                    @notes-saved="activeSession.clinical_notes = $event"
                    @prescriptions-updated="
                        activeSession.prescriptions =
                            $event as TelemedicinePrescription[]
                    "
                    @lab-orders-updated="
                        activeSession.lab_orders =
                            $event as TelemedicineLabOrder[]
                    "
                    @certificates-updated="
                        activeSession.certificates =
                            $event as TelemedicineCertificate[]
                    "
                    @preview-prescription="openPrescriptionPreview"
                    @preview-certificate="openCertificatePreview"
                    @notify="showToast"
                />
            </div>

            <!-- Bottom Sheet del Panel Clínico en móvil/tablet (< 1024px) -->
            <Sheet v-if="isMobileViewport" v-model:open="mobilePanelOpen">
                <SheetContent
                    side="right"
                    class="d-flex flex-column p-0 overflow-hidden"
                >
                    <SheetHeader class="px-3 pt-2 pb-2 border-bottom">
                        <SheetTitle>Panel clínico</SheetTitle>
                        <SheetDescription>
                            {{ activeSession.code }} · {{ activeSession.patient.name }}
                        </SheetDescription>
                    </SheetHeader>
                    <div class="clinic-tlm-panel-sheet">
                        <TelemedicineClinicalPanel
                            :session="activeSession"
                            :in-sheet="true"
                            @notes-saved="activeSession.clinical_notes = $event"
                            @prescriptions-updated="
                                activeSession.prescriptions =
                                    $event as TelemedicinePrescription[]
                            "
                            @lab-orders-updated="
                                activeSession.lab_orders =
                                    $event as TelemedicineLabOrder[]
                            "
                            @certificates-updated="
                                activeSession.certificates =
                                    $event as TelemedicineCertificate[]
                            "
                            @preview-prescription="openPrescriptionPreview"
                            @preview-certificate="openCertificatePreview"
                            @notify="showToast"
                        />
                    </div>
                </SheetContent>
            </Sheet>
        </div>

        <!-- Visor imprimible / PDF para Récipes y Constancias -->
        <TelemedicineDocumentPreviewDialog
            v-if="activeSession"
            v-model:open="previewOpen"
            :session="activeSession"
            :prescription="previewPrescription"
            :certificate="previewCertificate"
        />

        <!-- Toast flotante -->
        <Transition name="tlm-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="clinic-tlm-toast fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-lg"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/12 text-primary"
                >
                    <CheckCircle2 class="size-4" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-foreground">
                        {{ toastTitle }}
                    </p>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        {{ toastMessage }}
                    </p>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.tlm-toast-enter-active,
.tlm-toast-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.tlm-toast-enter-from,
.tlm-toast-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

@media (prefers-reduced-motion: reduce) {
    .tlm-toast-enter-active,
    .tlm-toast-leave-active {
        transition: none;
    }
}
</style>
