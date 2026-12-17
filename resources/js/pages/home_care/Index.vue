<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    MessageSquare,
    Plus,
    RotateCcw,
    Search,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EpisodeWorkspaceSheet from '@/components/home_care/EpisodeWorkspaceSheet.vue';
import HomeCareCard from '@/components/home_care/HomeCareCard.vue';
import HomeCareConversationCard from '@/components/home_care/HomeCareConversationCard.vue';
import NewHomeCareEpisodeDialog from '@/components/home_care/NewHomeCareEpisodeDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { richTextToPlainText } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    calculateNews2,
    HOME_CARE_STAGES,
    INITIAL_HOME_CARE_EPISODES,
} from '@/data/homeCareMock';
import { dashboard } from '@/routes';
import { index as homeCareIndexRoute } from '@/routes/home-care';
import type {
    HomeCareAcuity,
    HomeCareConversationSummary,
    HomeCareDiagnosis,
    HomeCareEpisode,
    HomeCareMessageTag,
    HomeCarePrescription,
    HomeCarePrescriptionItem,
    HomeCareStage,
    HomeCareVitals,
} from '@/types/home_care';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Atención Domiciliaria',
                href: homeCareIndexRoute().url,
            },
        ],
    }),
});

type AuthPageProps = {
    auth?: {
        user?: {
            name?: string | null;
        } | null;
    };
    activeConversations?: HomeCareConversationSummary[];
};

const page = usePage<AuthPageProps>();
const clinicianName = computed(
    () => page.props.auth?.user?.name || 'Dr. Alejandro Vargas',
);
const activeConversations = computed(
    () => page.props.activeConversations ?? [],
);

const episodes = ref<HomeCareEpisode[]>(
    INITIAL_HOME_CARE_EPISODES.map((ep) => ({
        ...ep,
        vitals: { ...ep.vitals },
        allergies: [...ep.allergies],
        chronicConditions: [...ep.chronicConditions],
        surgicalHistory: [...ep.surgicalHistory],
        dailyMedications: [...ep.dailyMedications],
        messages: ep.messages.map((m) => ({ ...m })),
        diagnoses: ep.diagnoses.map((d) => ({ ...d })),
        prescriptions: ep.prescriptions.map((rx) => ({
            ...rx,
            items: rx.items.map((item) => ({ ...item })),
        })),
        medicalHistory: ep.medicalHistory.map((h) => ({ ...h })),
    })),
);

const searchQuery = ref('');
const acuityFilter = ref<'all' | HomeCareAcuity>('all');
const unreadOnly = ref(false);

const selectedEpisodeId = ref<string | null>(null);
const workspaceOpen = ref(false);
const newEpisodeOpen = ref(false);

const draggingEpisodeId = ref<string | null>(null);
const dragOverStage = ref<HomeCareStage | null>(null);

const nextEpisodeSeq = ref(208);
const nextRxSeq = ref(90);

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function formatNowTime(): string {
    const now = new Date();
    const hours = now.getHours();
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    return `${hours % 12 || 12}:${minutes} ${ampm}`;
}

function showToast(title: string, message: string): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3200);
}

const selectedEpisode = computed<HomeCareEpisode | null>(
    () =>
        episodes.value.find((ep) => ep.id === selectedEpisodeId.value) ?? null,
);

const filteredEpisodes = computed<HomeCareEpisode[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return episodes.value.filter((ep) => {
        if (unreadOnly.value && ep.unreadCount === 0) {
            return false;
        }

        if (acuityFilter.value !== 'all') {
            const news2 = calculateNews2(ep.vitals);
            if (news2.acuity !== acuityFilter.value) {
                return false;
            }
        }

        if (!q) {
            return true;
        }

        return (
            ep.patientName.toLowerCase().includes(q) ||
            ep.documentId.toLowerCase().includes(q) ||
            ep.code.toLowerCase().includes(q) ||
            richTextToPlainText(ep.chiefComplaint).toLowerCase().includes(q) ||
            ep.parish.toLowerCase().includes(q) ||
            ep.diagnoses.some(
                (d) =>
                    d.name.toLowerCase().includes(q) ||
                    d.cie11Code.toLowerCase().includes(q),
            )
        );
    });
});

function episodesForStage(stage: HomeCareStage): HomeCareEpisode[] {
    return filteredEpisodes.value
        .filter((ep) => ep.stage === stage)
        .sort((a, b) => {
            const scoreDiff =
                calculateNews2(b.vitals).score - calculateNews2(a.vitals).score;
            if (scoreDiff !== 0) {
                return scoreDiff;
            }
            return b.unreadCount - a.unreadCount;
        });
}

const activeEpisodesCount = computed(
    () => episodes.value.filter((ep) => ep.stage !== 'discharged').length,
);

const highAcuityCount = computed(
    () =>
        episodes.value.filter(
            (ep) =>
                ep.stage !== 'discharged' &&
                calculateNews2(ep.vitals).acuity === 'high',
        ).length,
);

const totalUnreadCount = computed(() =>
    episodes.value.reduce((acc, ep) => acc + ep.unreadCount, 0),
);

const totalPrescriptionsCount = computed(() =>
    episodes.value.reduce((acc, ep) => acc + ep.prescriptions.length, 0),
);

const hasActiveFilters = computed(
    () =>
        Boolean(searchQuery.value.trim()) ||
        acuityFilter.value !== 'all' ||
        unreadOnly.value,
);

function resetFilters(): void {
    searchQuery.value = '';
    acuityFilter.value = 'all';
    unreadOnly.value = false;
}

function openEpisode(episode: HomeCareEpisode): void {
    selectedEpisodeId.value = episode.id;
    episode.unreadCount = 0;
    workspaceOpen.value = true;
}

function moveEpisodeToStage(episodeId: string, stage: HomeCareStage): void {
    const target = episodes.value.find((ep) => ep.id === episodeId);
    if (!target || target.stage === stage) {
        return;
    }

    const stageMeta = HOME_CARE_STAGES.find((s) => s.key === stage);
    target.stage = stage;
    target.lastActivityLabel = 'Ahora';
    target.messages.push({
        id: `msg-sys-${Date.now()}`,
        sender: 'system',
        senderName: 'Cambio de etapa',
        text: `Episodio movido a "${stageMeta?.title ?? stage}" por ${clinicianName.value}.`,
        timestamp: formatNowTime(),
    });

    showToast(
        `${target.code} actualizado`,
        `${target.patientName} pasó a ${stageMeta?.title ?? stage}.`,
    );
}

function handleDragStart(episodeId: string, event: DragEvent): void {
    draggingEpisodeId.value = episodeId;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', episodeId);
    }
}

function handleDragEnd(): void {
    draggingEpisodeId.value = null;
    dragOverStage.value = null;
}

function handleColumnDragOver(stage: HomeCareStage, event: DragEvent): void {
    event.preventDefault();
    if (event.dataTransfer) {
        event.dataTransfer.dropEffect = 'move';
    }
    dragOverStage.value = stage;
}

function handleColumnDrop(stage: HomeCareStage, event: DragEvent): void {
    event.preventDefault();
    const id =
        draggingEpisodeId.value || event.dataTransfer?.getData('text/plain');
    if (id) {
        moveEpisodeToStage(id, stage);
    }
    draggingEpisodeId.value = null;
    dragOverStage.value = null;
}

function handleToggleVisit(episodeId: string): void {
    const target = episodes.value.find((ep) => ep.id === episodeId);
    if (!target) {
        return;
    }
    target.homeVisitDispatched = !target.homeVisitDispatched;
    target.lastActivityLabel = 'Ahora';
    target.messages.push({
        id: `msg-visit-${Date.now()}`,
        sender: 'system',
        senderName: 'Logística domiciliaria',
        text: target.homeVisitDispatched
            ? `Visita de enfermería domiciliaria despachada hacia ${target.address}.`
            : 'Solicitud de visita domiciliaria cancelada / finalizada.',
        timestamp: formatNowTime(),
    });

    showToast(
        target.homeVisitDispatched
            ? 'Visita domiciliaria despachada'
            : 'Estado de visita actualizado',
        `${target.patientName} · ${target.parish}`,
    );
}

function handleSendMessage(payload: {
    episodeId: string;
    text: string;
    tag: HomeCareMessageTag;
}): void {
    const target = episodes.value.find((ep) => ep.id === payload.episodeId);
    if (!target) {
        return;
    }

    target.messages.push({
        id: `msg-${Date.now()}`,
        sender: 'clinician',
        senderName: clinicianName.value,
        tag: payload.tag,
        text: payload.text,
        timestamp: formatNowTime(),
    });
    target.lastActivityLabel = 'Ahora';

    if (target.stage === 'intake') {
        target.stage = 'active_chat';
    }
}

function handleUpdateVitals(payload: {
    episodeId: string;
    vitals: HomeCareVitals;
}): void {
    const target = episodes.value.find((ep) => ep.id === payload.episodeId);
    if (!target) {
        return;
    }

    const nowTime = formatNowTime();
    target.vitals = {
        ...payload.vitals,
        recordedAt: nowTime,
    };
    target.lastActivityLabel = 'Ahora';

    const news2 = calculateNews2(target.vitals);
    target.messages.push({
        id: `msg-vit-${Date.now()}`,
        sender: 'system',
        senderName:
            news2.acuity === 'high'
                ? 'Alerta Clínica NEWS2'
                : 'Signos vitales registrados',
        tag: news2.acuity === 'high' ? 'alerta' : undefined,
        text: `SpO2 ${target.vitals.spo2}% · TA ${target.vitals.systolicBp}/${target.vitals.diastolicBp} mmHg · FC ${target.vitals.heartRate} lpm · FR ${target.vitals.respiratoryRate} rpm · Temp ${target.vitals.temperature.toFixed(1)} °C — NEWS2 ${news2.score} (${news2.label}).`,
        timestamp: nowTime,
    });

    if (news2.acuity === 'high' && target.stage !== 'escalation') {
        target.stage = 'escalation';
        showToast(
            `Alerta NEWS2 ${news2.score} en ${target.code}`,
            `${target.patientName} fue escalado automáticamente a Alerta / Seguimiento.`,
        );
        return;
    }

    showToast(
        'Signos vitales actualizados',
        `${target.code} · NEWS2 ${news2.score} (${news2.label}).`,
    );
}

function handleAddDiagnosis(payload: {
    episodeId: string;
    diagnosis: Omit<HomeCareDiagnosis, 'id' | 'createdAt' | 'author'>;
    shareInChat: boolean;
}): void {
    const target = episodes.value.find((ep) => ep.id === payload.episodeId);
    if (!target) {
        return;
    }

    const nowTime = formatNowTime();
    const record: HomeCareDiagnosis = {
        ...payload.diagnosis,
        id: `diag-${Date.now()}`,
        createdAt: nowTime,
        author: clinicianName.value,
    };

    target.diagnoses.unshift(record);
    target.lastActivityLabel = 'Ahora';

    if (payload.shareInChat) {
        target.messages.push({
            id: `msg-diag-${Date.now()}`,
            sender: 'clinician',
            senderName: clinicianName.value,
            tag: 'diagnostico',
            text: `Impresión diagnóstica (${record.certainty}): [${record.cie11Code}] ${record.name}${record.notes ? ` — ${record.notes}` : ''}`,
            timestamp: nowTime,
        });
    }

    showToast(
        'Diagnóstico CIE-11 guardado',
        `${record.cie11Code} · ${record.name}`,
    );
}

function handleRemoveDiagnosis(payload: {
    episodeId: string;
    diagnosisId: string;
}): void {
    const target = episodes.value.find((ep) => ep.id === payload.episodeId);
    if (!target) {
        return;
    }
    target.diagnoses = target.diagnoses.filter(
        (d) => d.id !== payload.diagnosisId,
    );
    showToast('Diagnóstico eliminado', `${target.code} actualizado.`);
}

function handleIssuePrescription(payload: {
    episodeId: string;
    deliveryMode: 'domicilio' | 'retiro';
    notes: string;
    items: Omit<HomeCarePrescriptionItem, 'id'>[];
}): void {
    const target = episodes.value.find((ep) => ep.id === payload.episodeId);
    if (!target) {
        return;
    }

    const nowTime = formatNowTime();
    const rxCode = `RX-2026-${String(nextRxSeq.value).padStart(3, '0')}`;
    nextRxSeq.value += 1;

    const prescription: HomeCarePrescription = {
        id: `rx-${Date.now()}`,
        code: rxCode,
        issuedAt: nowTime,
        author: clinicianName.value,
        deliveryMode: payload.deliveryMode,
        deliveryAddress: target.address,
        notes: payload.notes,
        items: payload.items.map((item, index) => ({
            ...item,
            id: `rxi-${Date.now()}-${index}`,
        })),
    };

    target.prescriptions.unshift(prescription);
    target.lastActivityLabel = 'Ahora';

    const summary = prescription.items
        .map((item) => `${item.drug} (${item.dosage}, ${item.frequency} x ${item.duration})`)
        .join('; ');

    target.messages.push({
        id: `msg-rx-${Date.now()}`,
        sender: 'clinician',
        senderName: clinicianName.value,
        tag: 'recipe',
        text: `Récipe ${rxCode} (${payload.deliveryMode === 'domicilio' ? 'Farmacia a domicilio' : 'Retiro en farmacia'}): ${summary}.${payload.notes ? ` Indicaciones: ${payload.notes}` : ''}`,
        timestamp: nowTime,
    });

    showToast(
        `Récipe ${rxCode} emitido`,
        `Enviado al chat de ${target.patientName}.`,
    );
}

function handlePrintPrescription(prescription: HomeCarePrescription): void {
    showToast(
        `Preparando impresión ${prescription.code}`,
        'Abriendo diálogo de impresión del récipe electrónico.',
    );
    window.print();
}

function handleCreateEpisode(payload: {
    stage: HomeCareStage;
    patientName: string;
    documentId: string;
    age: number;
    gender: 'Masculino' | 'Femenino';
    address: string;
    parish: string;
    caregiverName: string;
    caregiverPhone: string;
    chiefComplaint: string;
    allergiesText: string;
    systolicBp: number;
    diastolicBp: number;
    heartRate: number;
    respiratoryRate: number;
    spo2: number;
    temperature: number;
}): void {
    const nowTime = formatNowTime();
    const code = `DOM-${nextEpisodeSeq.value}`;
    nextEpisodeSeq.value += 1;

    const allergies = payload.allergiesText
        ? payload.allergiesText
              .split(',')
              .map((item) => item.trim())
              .filter(Boolean)
        : [];

    const vitals: HomeCareVitals = {
        systolicBp: payload.systolicBp,
        diastolicBp: payload.diastolicBp,
        heartRate: payload.heartRate,
        respiratoryRate: payload.respiratoryRate,
        spo2: payload.spo2,
        temperature: payload.temperature,
        glycemia: null,
        consciousness: 'A',
        recordedAt: nowTime,
    };

    const news2 = calculateNews2(vitals);
    const created: HomeCareEpisode = {
        id: `hc-${Date.now()}`,
        code,
        stage: news2.acuity === 'high' ? 'escalation' : payload.stage,
        patientName: payload.patientName,
        documentId: payload.documentId,
        age: payload.age,
        gender: payload.gender,
        bloodType: 'O+',
        address: payload.address,
        parish: payload.parish,
        caregiverName: payload.caregiverName,
        caregiverPhone: payload.caregiverPhone,
        assignedClinician: clinicianName.value,
        chiefComplaint: payload.chiefComplaint,
        lastActivityLabel: 'Ahora',
        unreadCount: 1,
        homeVisitDispatched: false,
        allergies,
        chronicConditions: ['Sin antecedentes crónicos cargados'],
        surgicalHistory: ['Ninguna'],
        dailyMedications: ['Sin medicación fija registrada'],
        vitals,
        messages: [
            {
                id: `msg-init-${Date.now()}`,
                sender: 'caregiver',
                senderName: payload.caregiverName,
                text: payload.chiefComplaint,
                timestamp: nowTime,
            },
        ],
        diagnoses: [],
        prescriptions: [],
        medicalHistory: [
            {
                id: `hist-init-${Date.now()}`,
                date: 'Hoy',
                type: 'Ingreso Atención Domiciliaria',
                summary: payload.chiefComplaint,
                clinician: clinicianName.value,
            },
        ],
    };

    episodes.value.unshift(created);
    showToast(
        `Episodio ${code} creado`,
        `${created.patientName} · NEWS2 ${news2.score} (${news2.label}).`,
    );
}
</script>

<template>
    <div class="crud-page pb-6">
        <Head title="Atención Domiciliaria" />

        <!-- Cabecera con un único CTA primario -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Atención Domiciliaria"
                description="Tablero Kanban clínico para seguimiento domiciliario vía chat, puntuación NEWS2, diagnósticos CIE-11, historia médica y récipes."
            />

            <Button
                type="button"
                class="gap-1.5 self-start sm:self-auto"
                @click="newEpisodeOpen = true"
            >
                <Plus class="size-4" />
                <span>Nuevo episodio</span>
            </Button>
        </div>

        <section
            aria-label="Chats domiciliarios activos"
            class="space-y-3"
        >
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-foreground">
                    Chats domiciliarios activos
                </h2>
                <span
                    class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold tabular-nums text-muted-foreground"
                >
                    {{ activeConversations.length }}
                </span>
            </div>

            <div
                v-if="activeConversations.length > 0"
                class="grid grid-cols-1 gap-3 xl:grid-cols-2"
            >
                <HomeCareConversationCard
                    v-for="conversation in activeConversations"
                    :key="conversation.id"
                    :conversation="conversation"
                    viewer-role="doctor"
                />
            </div>
            <p
                v-else
                class="rounded-lg border border-dashed border-border bg-card/40 px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No hay chats activados asignados a tu perfil médico.
            </p>
        </section>

        <!-- Franja compacta de pulso clínico (bordes limpios 2x2 móvil y 4 cols desktop) -->
        <section
            aria-label="Indicadores de atención domiciliaria"
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border bg-border shadow-2xs sm:grid-cols-4"
        >
            <div
                class="flex items-center justify-between gap-2 bg-card px-4 py-3"
            >
                <span class="text-xs font-medium text-muted-foreground">
                    Episodios activos
                </span>
                <span
                    class="text-lg font-bold tracking-tight text-foreground tabular-nums"
                >
                    {{ activeEpisodesCount }}
                </span>
            </div>

            <div
                class="flex items-center justify-between gap-2 bg-card px-4 py-3"
            >
                <span
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                >
                    <AlertTriangle
                        v-if="highAcuityCount > 0"
                        class="size-3.5 shrink-0 text-rose-600 dark:text-rose-400"
                    />
                    Alertas NEWS2 ≥ 5
                </span>
                <span
                    class="text-lg font-bold tracking-tight tabular-nums"
                    :class="
                        highAcuityCount > 0
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-foreground'
                    "
                >
                    {{ highAcuityCount }}
                </span>
            </div>

            <div
                class="flex items-center justify-between gap-2 bg-card px-4 py-3"
            >
                <span class="text-xs font-medium text-muted-foreground">
                    Mensajes sin leer
                </span>
                <span
                    class="text-lg font-bold tracking-tight text-primary tabular-nums"
                >
                    {{ totalUnreadCount }}
                </span>
            </div>

            <div
                class="flex items-center justify-between gap-2 bg-card px-4 py-3"
            >
                <span class="text-xs font-medium text-muted-foreground">
                    Récipes emitidos
                </span>
                <span
                    class="text-lg font-bold tracking-tight text-foreground tabular-nums"
                >
                    {{ totalPrescriptionsCount }}
                </span>
            </div>
        </section>

        <!-- Barra de filtros del tablero Kanban -->
        <div
            class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
        >
            <div class="flex flex-1 flex-col gap-2.5 sm:flex-row sm:items-center">
                <div class="relative w-full sm:max-w-xs">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="home-care-search"
                        name="home_care_search"
                        v-model="searchQuery"
                        type="text"
                        placeholder="Buscar paciente, cédula, CIE-11 o zona..."
                        aria-label="Buscar episodio domiciliario"
                        class="h-9 bg-card pr-8 pl-9 text-xs"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        aria-label="Limpiar búsqueda"
                        class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                        @click="searchQuery = ''"
                    >
                        <X class="size-3.5" />
                    </button>
                </div>

                <div class="w-full sm:w-[190px]">
                    <Select v-model="acuityFilter">
                        <SelectTrigger
                            id="home-care-acuity-filter"
                            aria-label="Filtrar por severidad NEWS2"
                            class="h-9 w-full bg-card text-xs"
                        >
                            <SelectValue placeholder="Todas las severidades" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todas las severidades
                            </SelectItem>
                            <SelectItem value="high">
                                Alerta crítica (NEWS2 ≥ 5)
                            </SelectItem>
                            <SelectItem value="medium">
                                Riesgo moderado (NEWS2 3–4)
                            </SelectItem>
                            <SelectItem value="low">
                                Estable (NEWS2 0–2)
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Button
                    type="button"
                    :variant="unreadOnly ? 'default' : 'outline'"
                    size="sm"
                    class="h-9 gap-1.5 text-xs"
                    :class="!unreadOnly ? 'bg-card' : ''"
                    @click="unreadOnly = !unreadOnly"
                >
                    <MessageSquare class="size-3.5" />
                    <span>Sin leer</span>
                </Button>

                <Button
                    v-if="hasActiveFilters"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-9 gap-1.5 text-xs text-muted-foreground"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-3.5" />
                    Limpiar
                </Button>
            </div>

            <p class="text-xs text-muted-foreground">
                Arrastra las tarjetas entre columnas o haz clic para abrir el
                chat clínico.
            </p>
        </div>

        <!-- TABLERO KANBAN DE 4 COLUMNAS -->
        <section
            aria-label="Tablero Kanban de episodios domiciliarios"
            class="grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-4"
        >
            <div
                v-for="stage in HOME_CARE_STAGES"
                :key="stage.key"
                class="flex min-h-[380px] flex-col rounded-xl border border-border bg-muted/30 p-3 transition-[border-color,background-color,box-shadow] duration-150"
                :class="
                    dragOverStage === stage.key
                        ? 'border-primary bg-primary/[0.04] ring-2 ring-primary/30'
                        : ''
                "
                @dragover="handleColumnDragOver(stage.key, $event)"
                @dragleave="
                    dragOverStage === stage.key && (dragOverStage = null)
                "
                @drop="handleColumnDrop(stage.key, $event)"
            >
                <!-- Cabecera de Columna Kanban -->
                <div
                    class="mb-3 flex items-start justify-between gap-2 px-1"
                >
                    <div class="min-w-0">
                        <h2
                            class="truncate text-sm font-semibold tracking-tight text-foreground"
                        >
                            {{ stage.title }}
                        </h2>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            {{ stage.subtitle }}
                        </p>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <span
                            class="inline-flex h-6 min-w-6 items-center justify-center rounded-full px-2 text-xs font-semibold tabular-nums"
                            :class="
                                stage.wipLimit &&
                                episodesForStage(stage.key).length >=
                                    stage.wipLimit
                                    ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                    : 'bg-card text-foreground ring-1 ring-border'
                            "
                        >
                            {{ episodesForStage(stage.key).length }}
                            <template v-if="stage.wipLimit">
                                /{{ stage.wipLimit }}
                            </template>
                        </span>
                    </div>
                </div>

                <!-- Lista de tarjetas de la columna -->
                <div class="flex flex-1 flex-col gap-3">
                    <HomeCareCard
                        v-for="episode in episodesForStage(stage.key)"
                        :key="episode.id"
                        :episode="episode"
                        :is-dragging="draggingEpisodeId === episode.id"
                        @open="openEpisode"
                        @dragstart="handleDragStart"
                        @dragend="handleDragEnd"
                    />

                    <div
                        v-if="episodesForStage(stage.key).length === 0"
                        class="flex flex-1 flex-col items-center justify-center rounded-lg border border-dashed border-border bg-card/40 px-4 py-10 text-center text-xs text-muted-foreground"
                    >
                        <p>Sin episodios en esta etapa</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Estación Clínica Integrada (Chat + NEWS2 + CIE-11 + Historia + Récipes) -->
        <EpisodeWorkspaceSheet
            v-model:open="workspaceOpen"
            :episode="selectedEpisode"
            :clinician-name="clinicianName"
            @change-stage="moveEpisodeToStage($event.episodeId, $event.stage)"
            @toggle-visit="handleToggleVisit"
            @send-message="handleSendMessage"
            @update-vitals="handleUpdateVitals"
            @add-diagnosis="handleAddDiagnosis"
            @remove-diagnosis="handleRemoveDiagnosis"
            @issue-prescription="handleIssuePrescription"
            @print-prescription="handlePrintPrescription"
        />

        <!-- Modal de Admisión de Nuevo Episodio -->
        <NewHomeCareEpisodeDialog
            v-model:open="newEpisodeOpen"
            @create="handleCreateEpisode"
        />

        <!-- Toast flotante sobrio -->
        <Transition name="hc-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-lg"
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
.hc-toast-enter-active,
.hc-toast-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.hc-toast-enter-from,
.hc-toast-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

@media (prefers-reduced-motion: reduce) {
    .hc-toast-enter-active,
    .hc-toast-leave-active {
        transition: none;
    }
}
</style>
