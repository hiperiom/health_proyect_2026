<script setup lang="ts">
import {
    Activity,
    AlertTriangle,
    Check,
    FileText,
    HeartPulse,
    MapPin,
    MessageSquare,
    Paperclip,
    Phone,
    Pill,
    Plus,
    Printer,
    Send,
    ShieldAlert,
    Stethoscope,
    Trash2,
    Truck,
    User,
} from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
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
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    calculateNews2,
    COMMON_CIE11_DIAGNOSES,
    HOME_CARE_CHAT_MACROS,
    HOME_CARE_STAGES,
} from '@/data/homeCareMock';
import type {
    HomeCareConsciousness,
    HomeCareDiagnosis,
    HomeCareEpisode,
    HomeCareMessageTag,
    HomeCarePrescription,
    HomeCarePrescriptionItem,
    HomeCareStage,
    HomeCareVitals,
} from '@/types/home_care';

const props = defineProps<{
    open: boolean;
    episode: HomeCareEpisode | null;
    clinicianName: string;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    'change-stage': [payload: { episodeId: string; stage: HomeCareStage }];
    'toggle-visit': [episodeId: string];
    'send-message': [
        payload: {
            episodeId: string;
            text: string;
            tag: HomeCareMessageTag;
        },
    ];
    'update-vitals': [payload: { episodeId: string; vitals: HomeCareVitals }];
    'add-diagnosis': [
        payload: {
            episodeId: string;
            diagnosis: Omit<HomeCareDiagnosis, 'id' | 'createdAt' | 'author'>;
            shareInChat: boolean;
        },
    ];
    'remove-diagnosis': [payload: { episodeId: string; diagnosisId: string }];
    'issue-prescription': [
        payload: {
            episodeId: string;
            deliveryMode: 'domicilio' | 'retiro';
            notes: string;
            items: Omit<HomeCarePrescriptionItem, 'id'>[];
        },
    ];
    'print-prescription': [prescription: HomeCarePrescription];
}>();

type ClinicalTab = 'vitals' | 'diagnoses' | 'history' | 'prescriptions';
type MobilePane = 'chat' | 'clinical';

const activeTab = ref<ClinicalTab>('vitals');
const mobilePane = ref<MobilePane>('chat');
const chatScrollRef = ref<HTMLElement | null>(null);

// Chat composer state
const messageDraft = ref('');
const messageTag = ref<HomeCareMessageTag>('clinico');

// Vitals form state
const vitalsForm = reactive<HomeCareVitals>({
    systolicBp: 120,
    diastolicBp: 80,
    heartRate: 76,
    respiratoryRate: 16,
    spo2: 98,
    temperature: 36.6,
    glycemia: 96,
    consciousness: 'A',
    recordedAt: '',
});

// Diagnosis form state
const ciePresetValue = ref('');
const diagnosisForm = reactive({
    name: '',
    cie11Code: '',
    certainty: 'presuntivo' as 'presuntivo' | 'definitivo',
    notes: '',
    shareInChat: true,
});

// Prescription builder state
const rxDeliveryMode = ref<'domicilio' | 'retiro'>('domicilio');
const rxNotes = ref('');
const rxDraftItems = ref<Array<Omit<HomeCarePrescriptionItem, 'id'>>>([]);
const rxItemForm = reactive({
    drug: '',
    dosage: '',
    route: 'Vía oral',
    frequency: 'Cada 8 horas',
    duration: '5 días',
    instructions: '',
});

watch(
    () => props.episode,
    (ep) => {
        if (!ep) {
            return;
        }
        vitalsForm.systolicBp = ep.vitals.systolicBp;
        vitalsForm.diastolicBp = ep.vitals.diastolicBp;
        vitalsForm.heartRate = ep.vitals.heartRate;
        vitalsForm.respiratoryRate = ep.vitals.respiratoryRate;
        vitalsForm.spo2 = ep.vitals.spo2;
        vitalsForm.temperature = ep.vitals.temperature;
        vitalsForm.glycemia = ep.vitals.glycemia;
        vitalsForm.consciousness = ep.vitals.consciousness;
        vitalsForm.recordedAt = ep.vitals.recordedAt;

        messageDraft.value = '';
        ciePresetValue.value = '';
        diagnosisForm.name = '';
        diagnosisForm.cie11Code = '';
        diagnosisForm.notes = '';
        rxDraftItems.value = [];
        rxNotes.value = '';
        scrollChatToBottom();
    },
    { immediate: true },
);

watch(
    () => props.episode?.messages.length,
    () => {
        scrollChatToBottom();
    },
);

function scrollChatToBottom(): void {
    nextTick(() => {
        if (chatScrollRef.value) {
            chatScrollRef.value.scrollTop = chatScrollRef.value.scrollHeight;
        }
    });
}

const currentNews2 = computed(() =>
    props.episode ? calculateNews2(props.episode.vitals) : null,
);

const previewVitalsNews2 = computed(() => calculateNews2(vitalsForm));

const allergyConflict = computed<string | null>(() => {
    if (!props.episode || props.episode.allergies.length === 0) {
        return null;
    }

    const candidateDrugs = [
        rxItemForm.drug,
        ...rxDraftItems.value.map((item) => item.drug),
    ]
        .join(' ')
        .toLowerCase();

    if (!candidateDrugs.trim()) {
        return null;
    }

    for (const allergy of props.episode.allergies) {
        const normalized = allergy.toLowerCase();
        const keywords = [normalized];
        if (normalized.includes('penicilina')) {
            keywords.push('amoxicilina', 'ampicilina', 'augmentin', 'sultamicilina');
        }
        if (normalized.includes('ibuprofeno') || normalized.includes('aine')) {
            keywords.push('ibuprofeno', 'diclofenac', 'ketoprofeno', 'naproxeno');
        }
        if (normalized.includes('ácido acetilsalicílico') || normalized.includes('aas')) {
            keywords.push('aspirina', 'aas', 'acetilsalicilico');
        }

        if (keywords.some((kw) => candidateDrugs.includes(kw))) {
            return allergy;
        }
    }

    return null;
});

function acuityPillClass(acuity: 'low' | 'medium' | 'high'): string {
    if (acuity === 'high') {
        return 'bg-rose-500/15 text-rose-700 ring-1 ring-rose-500/30 dark:bg-rose-500/20 dark:text-rose-300';
    }
    if (acuity === 'medium') {
        return 'bg-amber-500/15 text-amber-700 ring-1 ring-amber-500/30 dark:bg-amber-500/20 dark:text-amber-300';
    }
    return 'bg-primary/10 text-primary';
}

function handleSendMessage(): void {
    if (!props.episode || !messageDraft.value.trim()) {
        return;
    }
    emit('send-message', {
        episodeId: props.episode.id,
        text: messageDraft.value.trim(),
        tag: messageTag.value,
    });
    messageDraft.value = '';
}

function insertMacro(text: string): void {
    messageDraft.value = text;
}

function handleSaveVitals(): void {
    if (!props.episode) {
        return;
    }
    emit('update-vitals', {
        episodeId: props.episode.id,
        vitals: { ...vitalsForm },
    });
}

function selectCiePreset(code: string): void {
    ciePresetValue.value = code;
    const match = COMMON_CIE11_DIAGNOSES.find((item) => item.code === code);
    if (match) {
        diagnosisForm.cie11Code = match.code;
        diagnosisForm.name = match.name;
    }
}

function handleAddDiagnosis(): void {
    if (!props.episode || !diagnosisForm.name.trim()) {
        return;
    }
    emit('add-diagnosis', {
        episodeId: props.episode.id,
        diagnosis: {
            name: diagnosisForm.name.trim(),
            cie11Code: diagnosisForm.cie11Code.trim().toUpperCase() || 'SIN-COD',
            certainty: diagnosisForm.certainty,
            notes: diagnosisForm.notes.trim(),
        },
        shareInChat: diagnosisForm.shareInChat,
    });
    ciePresetValue.value = '';
    diagnosisForm.name = '';
    diagnosisForm.cie11Code = '';
    diagnosisForm.notes = '';
}

function addRxDraftItem(): void {
    if (!rxItemForm.drug.trim()) {
        return;
    }
    rxDraftItems.value.push({
        drug: rxItemForm.drug.trim(),
        dosage: rxItemForm.dosage.trim() || 'Según indicación',
        route: rxItemForm.route,
        frequency: rxItemForm.frequency.trim() || 'Cada 8 horas',
        duration: rxItemForm.duration.trim() || '5 días',
        instructions: rxItemForm.instructions.trim(),
    });
    rxItemForm.drug = '';
    rxItemForm.dosage = '';
    rxItemForm.instructions = '';
}

function removeRxDraftItem(index: number): void {
    rxDraftItems.value.splice(index, 1);
}

function handleIssuePrescription(): void {
    if (!props.episode) {
        return;
    }

    if (rxItemForm.drug.trim()) {
        addRxDraftItem();
    }

    if (rxDraftItems.value.length === 0) {
        return;
    }

    emit('issue-prescription', {
        episodeId: props.episode.id,
        deliveryMode: rxDeliveryMode.value,
        notes: rxNotes.value.trim(),
        items: rxDraftItems.value.map((item) => ({ ...item })),
    });

    rxDraftItems.value = [];
    rxNotes.value = '';
}

function messageTagLabel(tag?: HomeCareMessageTag): string | null {
    switch (tag) {
        case 'indicaciones':
            return 'Indicaciones';
        case 'nota_interna':
            return 'Nota interna';
        case 'alerta':
            return 'Alerta NEWS2';
        case 'diagnostico':
            return 'Diagnóstico CIE-11';
        case 'recipe':
            return 'Récipe emitido';
        default:
            return null;
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="flex h-full w-full flex-col gap-0 p-0 sm:max-w-[1140px] md:max-w-[1140px] lg:max-w-[1140px] xl:max-w-[1140px] 2xl:max-w-[1200px]"
        >
            <template v-if="episode && currentNews2">
                <!-- Cabecera Clínica Persistente -->
                <SheetHeader
                    class="border-b border-border bg-card px-5 py-3.5 pr-12 text-left"
                >
                    <div
                        class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-md bg-muted px-2 py-0.5 font-mono text-[11px] font-semibold text-muted-foreground tabular-nums"
                                >
                                    {{ episode.code }}
                                </span>
                                <SheetTitle
                                    class="text-base font-semibold text-foreground sm:text-lg"
                                >
                                    {{ episode.patientName }}
                                </SheetTitle>
                                <span
                                    class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap tabular-nums"
                                    :class="acuityPillClass(currentNews2.acuity)"
                                >
                                    <AlertTriangle
                                        v-if="currentNews2.acuity === 'high'"
                                        class="size-3"
                                    />
                                    NEWS2 {{ currentNews2.score }} ·
                                    {{ currentNews2.label }}
                                </span>
                            </div>

                            <SheetDescription
                                class="mt-1 space-y-1 text-xs text-muted-foreground tabular-nums"
                            >
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span>{{ episode.documentId }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>
                                        {{ episode.age }} años ·
                                        {{ episode.gender }}
                                    </span>
                                    <span aria-hidden="true">·</span>
                                    <span>Grupo {{ episode.bloodType }}</span>
                                </span>
                                <span class="flex items-start gap-1.5">
                                    <MapPin class="mt-0.5 size-3 shrink-0 text-muted-foreground" />
                                    <span>
                                        {{ episode.address }} ({{ episode.parish }})
                                    </span>
                                </span>
                            </SheetDescription>

                            <!-- Cuidador + Alergias visibles en todo momento -->
                            <div
                                class="mt-2 flex flex-wrap items-center gap-2 text-xs"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-md bg-muted/60 px-2 py-0.5 text-muted-foreground"
                                >
                                    <Phone class="size-3 shrink-0 text-primary" />
                                    <span>
                                        {{ episode.caregiverName }} ·
                                        {{ episode.caregiverPhone }}
                                    </span>
                                </span>

                                <span
                                    v-if="episode.allergies.length > 0"
                                    class="inline-flex items-center gap-1 rounded-md bg-rose-500/12 px-2 py-0.5 font-semibold text-rose-700 dark:text-rose-300"
                                >
                                    <ShieldAlert class="size-3 shrink-0" />
                                    Alergias: {{ episode.allergies.join(', ') }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-md bg-muted/50 px-2 py-0.5 text-muted-foreground"
                                >
                                    Sin alergias medicamentosas registradas
                                </span>
                            </div>
                        </div>

                        <!-- Controles de etapa y visita domiciliaria -->
                        <div
                            class="flex shrink-0 items-center gap-2 lg:pr-2"
                        >
                            <div class="min-w-0 flex-1 sm:w-[192px] sm:flex-none">
                                <Select
                                    :model-value="episode.stage"
                                    @update:model-value="
                                        emit('change-stage', {
                                            episodeId: episode.id,
                                            stage: $event as HomeCareStage,
                                        })
                                    "
                                >
                                    <SelectTrigger
                                        id="workspace-stage-select"
                                        aria-label="Etapa del episodio"
                                        class="h-9 w-full text-xs"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="stage in HOME_CARE_STAGES"
                                            :key="stage.key"
                                            :value="stage.key"
                                        >
                                            {{ stage.title }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <Button
                                type="button"
                                :variant="
                                    episode.homeVisitDispatched
                                        ? 'default'
                                        : 'outline'
                                "
                                size="sm"
                                class="h-9 shrink-0 gap-1.5 text-xs whitespace-nowrap"
                                @click="emit('toggle-visit', episode.id)"
                            >
                                <Truck class="size-3.5" />
                                <span>
                                    {{
                                        episode.homeVisitDispatched
                                            ? 'Visita en ruta'
                                            : 'Despachar visita'
                                    }}
                                </span>
                            </Button>
                        </div>
                    </div>

                    <!-- Switcher móvil Chat / Panel Clínico -->
                    <div
                        class="mt-3 grid grid-cols-2 rounded-lg border border-border bg-muted/50 p-1 lg:hidden"
                    >
                        <button
                            type="button"
                            class="inline-flex min-h-8 items-center justify-center gap-1.5 rounded-md text-xs font-semibold transition-colors"
                            :class="
                                mobilePane === 'chat'
                                    ? 'bg-primary text-primary-foreground shadow-2xs'
                                    : 'text-muted-foreground'
                            "
                            @click="mobilePane = 'chat'"
                        >
                            <MessageSquare class="size-3.5" />
                            Chat clínico
                        </button>
                        <button
                            type="button"
                            class="inline-flex min-h-8 items-center justify-center gap-1.5 rounded-md text-xs font-semibold transition-colors"
                            :class="
                                mobilePane === 'clinical'
                                    ? 'bg-primary text-primary-foreground shadow-2xs'
                                    : 'text-muted-foreground'
                            "
                            @click="mobilePane = 'clinical'"
                        >
                            <Stethoscope class="size-3.5" />
                            Ficha y Récipes
                        </button>
                    </div>
                </SheetHeader>

                <!-- Cuerpo Split: Chat Izquierda | Herramientas Clínicas Derecha -->
                <div
                    class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-12"
                >
                    <!-- PANEL IZQUIERDO: Chat Clínico Domiciliario -->
                    <section
                        class="flex min-h-0 flex-col border-border bg-background/60 lg:col-span-6 lg:border-r"
                        :class="mobilePane === 'chat' ? 'flex' : 'hidden lg:flex'"
                    >
                        <div
                            class="flex items-center justify-between border-b border-border bg-muted/25 px-4 py-2.5 text-xs"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold text-foreground"
                            >
                                <MessageSquare class="size-3.5 text-primary" />
                                Canal clínico con domicilio
                            </span>
                            <span class="text-muted-foreground tabular-nums">
                                {{ episode.messages.length }} mensajes ·
                                Trazabilidad activa
                            </span>
                        </div>

                        <!-- Mensajes -->
                        <div
                            ref="chatScrollRef"
                            class="flex-1 space-y-3 overflow-y-auto p-4"
                        >
                            <div
                                v-for="msg in episode.messages"
                                :key="msg.id"
                                class="flex flex-col"
                                :class="
                                    msg.sender === 'clinician'
                                        ? 'items-end'
                                        : msg.sender === 'system'
                                          ? 'items-center'
                                          : 'items-start'
                                "
                            >
                                <!-- Evento clínico / Alerta NEWS2 -->
                                <div
                                    v-if="msg.sender === 'system'"
                                    class="w-full rounded-lg border px-3.5 py-2.5 text-xs"
                                    :class="
                                        msg.tag === 'alerta'
                                            ? 'border-rose-500/30 bg-rose-500/[0.08] text-rose-800 dark:text-rose-200'
                                            : 'border-border bg-muted/50 text-foreground'
                                    "
                                >
                                    <div
                                        class="flex items-center justify-between gap-2 font-semibold"
                                    >
                                        <span class="inline-flex items-center gap-1.5">
                                            <AlertTriangle
                                                v-if="msg.tag === 'alerta'"
                                                class="size-3.5 text-rose-600 dark:text-rose-400"
                                            />
                                            <Activity
                                                v-else
                                                class="size-3.5 text-primary"
                                            />
                                            {{ msg.senderName }}
                                        </span>
                                        <span
                                            class="text-[10px] font-normal opacity-75 tabular-nums"
                                        >
                                            {{ msg.timestamp }}
                                        </span>
                                    </div>
                                    <p class="mt-1 leading-relaxed">
                                        {{ msg.text }}
                                    </p>
                                </div>

                                <!-- Burbuja Paciente / Cuidador / Clínico -->
                                <div
                                    v-else
                                    class="max-w-[88%] rounded-xl border px-3.5 py-2.5 text-xs shadow-2xs"
                                    :class="[
                                        msg.tag === 'nota_interna'
                                            ? 'border-amber-500/35 bg-amber-500/10 text-foreground'
                                            : msg.sender === 'clinician'
                                              ? 'border-primary/25 bg-primary/10 text-foreground'
                                              : 'border-border bg-card text-foreground',
                                    ]"
                                >
                                    <div
                                        class="mb-1 flex items-center justify-between gap-3 text-[11px]"
                                    >
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ msg.senderName }}
                                        </span>
                                        <span
                                            class="text-[10px] text-muted-foreground tabular-nums"
                                        >
                                            {{ msg.timestamp }}
                                        </span>
                                    </div>

                                    <span
                                        v-if="messageTagLabel(msg.tag)"
                                        class="mb-1.5 inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-semibold"
                                        :class="
                                            msg.tag === 'nota_interna'
                                                ? 'bg-amber-500/20 text-amber-800 dark:text-amber-300'
                                                : 'bg-primary/15 text-primary'
                                        "
                                    >
                                        {{ messageTagLabel(msg.tag) }}
                                    </span>

                                    <p class="leading-relaxed whitespace-pre-line">
                                        {{ msg.text }}
                                    </p>

                                    <div
                                        v-if="msg.attachmentLabel"
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-md border border-border bg-muted/50 px-2 py-1 text-[11px] font-medium text-muted-foreground"
                                    >
                                        <Paperclip class="size-3 text-primary" />
                                        <span>{{ msg.attachmentLabel }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Macros clínicas rápidas + Composer -->
                        <div
                            class="space-y-2.5 border-t border-border bg-card p-3.5"
                        >
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    Macros:
                                </span>
                                <button
                                    v-for="macro in HOME_CARE_CHAT_MACROS"
                                    :key="macro.id"
                                    type="button"
                                    class="rounded-md border border-border bg-muted/40 px-2 py-1 text-[11px] font-medium text-muted-foreground transition-colors hover:border-primary/40 hover:bg-primary/10 hover:text-primary"
                                    @click="insertMacro(macro.text)"
                                >
                                    {{ macro.label }}
                                </button>
                            </div>

                            <form
                                class="space-y-2"
                                @submit.prevent="handleSendMessage"
                            >
                                <textarea
                                    id="home-care-chat-input"
                                    name="chat_message"
                                    v-model="messageDraft"
                                    rows="2"
                                    placeholder="Escribe indicaciones clínicas, preguntas de seguimiento o nota interna..."
                                    aria-label="Mensaje para el chat clínico domiciliario"
                                    class="crud-textarea min-h-[68px] resize-none bg-background text-xs"
                                    @keydown.enter.exact.prevent="
                                        handleSendMessage
                                    "
                                />

                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <div class="w-[155px]">
                                        <Select v-model="messageTag">
                                            <SelectTrigger
                                                id="home-care-msg-tag"
                                                aria-label="Tipo de mensaje"
                                                class="h-8 w-full text-xs"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="clinico">
                                                    Mensaje clínico
                                                </SelectItem>
                                                <SelectItem value="indicaciones">
                                                    Indicaciones
                                                </SelectItem>
                                                <SelectItem value="nota_interna">
                                                    Nota interna
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <Button
                                        type="submit"
                                        size="sm"
                                        class="h-8 gap-1.5"
                                        :disabled="!messageDraft.trim()"
                                    >
                                        <Send class="size-3.5" />
                                        Enviar
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- PANEL DERECHO: Estado NEWS2 | Diagnósticos | Historia | Récipes -->
                    <section
                        class="flex min-h-0 flex-col bg-card lg:col-span-6"
                        :class="
                            mobilePane === 'clinical' ? 'flex' : 'hidden lg:flex'
                        "
                    >
                        <!-- Navegación de 4 pestañas clínicas -->
                        <div
                            role="tablist"
                            aria-label="Herramientas clínicas del episodio"
                            class="grid grid-cols-4 border-b border-border bg-muted/20"
                        >
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'vitals'"
                                class="inline-flex min-h-10 items-center justify-center gap-1.5 border-b-2 px-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'vitals'
                                        ? 'border-primary text-primary'
                                        : 'border-transparent text-muted-foreground hover:text-foreground'
                                "
                                @click="activeTab = 'vitals'"
                            >
                                <HeartPulse class="size-3.5 shrink-0" />
                                <span class="truncate">Estado</span>
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'diagnoses'"
                                class="inline-flex min-h-10 items-center justify-center gap-1.5 border-b-2 px-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'diagnoses'
                                        ? 'border-primary text-primary'
                                        : 'border-transparent text-muted-foreground hover:text-foreground'
                                "
                                @click="activeTab = 'diagnoses'"
                            >
                                <Stethoscope class="size-3.5 shrink-0" />
                                <span class="truncate">CIE-11</span>
                                <span
                                    v-if="episode.diagnoses.length > 0"
                                    class="rounded-full bg-primary/15 px-1.5 text-[10px] font-bold text-primary tabular-nums"
                                >
                                    {{ episode.diagnoses.length }}
                                </span>
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'history'"
                                class="inline-flex min-h-10 items-center justify-center gap-1.5 border-b-2 px-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'history'
                                        ? 'border-primary text-primary'
                                        : 'border-transparent text-muted-foreground hover:text-foreground'
                                "
                                @click="activeTab = 'history'"
                            >
                                <FileText class="size-3.5 shrink-0" />
                                <span class="truncate">Historia</span>
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'prescriptions'"
                                class="inline-flex min-h-10 items-center justify-center gap-1.5 border-b-2 px-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'prescriptions'
                                        ? 'border-primary text-primary'
                                        : 'border-transparent text-muted-foreground hover:text-foreground'
                                "
                                @click="activeTab = 'prescriptions'"
                            >
                                <Pill class="size-3.5 shrink-0" />
                                <span class="truncate">Récipes</span>
                                <span
                                    v-if="episode.prescriptions.length > 0"
                                    class="rounded-full bg-primary/15 px-1.5 text-[10px] font-bold text-primary tabular-nums"
                                >
                                    {{ episode.prescriptions.length }}
                                </span>
                            </button>
                        </div>

                        <!-- Contenido scrollable de la pestaña activa -->
                        <div class="flex-1 overflow-y-auto p-4 sm:p-5">
                            <!-- TAB 1: ESTADO DE SALUD Y SIGNOS VITALES (NEWS2) -->
                            <div
                                v-if="activeTab === 'vitals'"
                                class="space-y-4"
                            >
                                <div
                                    class="rounded-lg border p-3.5"
                                    :class="
                                        previewVitalsNews2.acuity === 'high'
                                            ? 'border-rose-500/35 bg-rose-500/[0.06]'
                                            : previewVitalsNews2.acuity ===
                                                'medium'
                                              ? 'border-amber-500/35 bg-amber-500/[0.06]'
                                              : 'border-border bg-muted/30'
                                    "
                                >
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <div>
                                            <p
                                                class="text-xs font-semibold text-foreground"
                                            >
                                                Puntuación clínica NEWS2
                                            </p>
                                            <p
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                Evaluación objetiva de deterioro
                                                en domicilio
                                            </p>
                                        </div>
                                        <span
                                            class="shrink-0 rounded-full px-3 py-1 text-xs font-bold whitespace-nowrap tabular-nums"
                                            :class="
                                                acuityPillClass(
                                                    previewVitalsNews2.acuity,
                                                )
                                            "
                                        >
                                            NEWS2 {{ previewVitalsNews2.score }}
                                            · {{ previewVitalsNews2.label }}
                                        </span>
                                    </div>

                                    <div
                                        v-if="
                                            previewVitalsNews2.triggers.length >
                                            0
                                        "
                                        class="mt-2.5 flex flex-wrap gap-1.5"
                                    >
                                        <span
                                            v-for="trigger in previewVitalsNews2.triggers"
                                            :key="trigger"
                                            class="rounded-md bg-background/80 px-2 py-0.5 text-[11px] font-medium text-foreground ring-1 ring-border"
                                        >
                                            {{ trigger }}
                                        </span>
                                    </div>
                                </div>

                                <form
                                    class="space-y-4"
                                    @submit.prevent="handleSaveVitals"
                                >
                                    <div
                                        class="grid grid-cols-2 items-end gap-3 sm:grid-cols-3"
                                    >
                                        <div class="space-y-1">
                                            <Label
                                                for="ws-spo2"
                                                class="text-xs"
                                            >
                                                SpO2 (%)
                                            </Label>
                                            <Input
                                                id="ws-spo2"
                                                name="ws_spo2"
                                                v-model.number="vitalsForm.spo2"
                                                type="number"
                                                class="h-9 text-xs tabular-nums"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="ws-sbp"
                                                class="text-xs"
                                            >
                                                TA Sistólica (mmHg)
                                            </Label>
                                            <Input
                                                id="ws-sbp"
                                                name="ws_sbp"
                                                v-model.number="
                                                    vitalsForm.systolicBp
                                                "
                                                type="number"
                                                class="h-9 text-xs tabular-nums"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="ws-dbp"
                                                class="text-xs"
                                            >
                                                TA Diastólica (mmHg)
                                            </Label>
                                            <Input
                                                id="ws-dbp"
                                                name="ws_dbp"
                                                v-model.number="
                                                    vitalsForm.diastolicBp
                                                "
                                                type="number"
                                                class="h-9 text-xs tabular-nums"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label for="ws-hr" class="text-xs">
                                                FC (lpm)
                                            </Label>
                                            <Input
                                                id="ws-hr"
                                                name="ws_hr"
                                                v-model.number="
                                                    vitalsForm.heartRate
                                                "
                                                type="number"
                                                class="h-9 text-xs tabular-nums"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label for="ws-rr" class="text-xs">
                                                FR (rpm)
                                            </Label>
                                            <Input
                                                id="ws-rr"
                                                name="ws_rr"
                                                v-model.number="
                                                    vitalsForm.respiratoryRate
                                                "
                                                type="number"
                                                class="h-9 text-xs tabular-nums"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="ws-temp"
                                                class="text-xs"
                                            >
                                                Temperatura (°C)
                                            </Label>
                                            <Input
                                                id="ws-temp"
                                                name="ws_temp"
                                                v-model.number="
                                                    vitalsForm.temperature
                                                "
                                                type="number"
                                                step="0.1"
                                                class="h-9 text-xs tabular-nums"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="ws-glic"
                                                class="text-xs"
                                            >
                                                Glicemia (mg/dL)
                                            </Label>
                                            <Input
                                                id="ws-glic"
                                                name="ws_glic"
                                                :model-value="
                                                    vitalsForm.glycemia ?? ''
                                                "
                                                type="number"
                                                placeholder="—"
                                                class="h-9 text-xs tabular-nums"
                                                @update:model-value="
                                                    (val) =>
                                                        (vitalsForm.glycemia =
                                                            val === ''
                                                                ? null
                                                                : Number(val))
                                                "
                                            />
                                        </div>

                                        <div class="col-span-2 space-y-1">
                                            <Label
                                                for="ws-acvpu"
                                                class="text-xs"
                                            >
                                                Estado de conciencia (ACVPU)
                                            </Label>
                                            <Select
                                                :model-value="
                                                    vitalsForm.consciousness
                                                "
                                                @update:model-value="
                                                    vitalsForm.consciousness =
                                                        $event as HomeCareConsciousness
                                                "
                                            >
                                                <SelectTrigger
                                                    id="ws-acvpu"
                                                    class="h-9 w-full text-xs"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="A">
                                                        A — Alerta y orientado
                                                    </SelectItem>
                                                    <SelectItem value="C">
                                                        C — Confusión aguda
                                                    </SelectItem>
                                                    <SelectItem value="V">
                                                        V — Responde a la voz
                                                    </SelectItem>
                                                    <SelectItem value="P">
                                                        P — Responde al dolor
                                                    </SelectItem>
                                                    <SelectItem value="U">
                                                        U — Sin respuesta
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>

                                    <div class="flex justify-end">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            class="gap-1.5"
                                        >
                                            <Check class="size-3.5" />
                                            Guardar signos y registrar en chat
                                        </Button>
                                    </div>
                                </form>
                            </div>

                            <!-- TAB 2: DIAGNÓSTICOS CIE-11 -->
                            <div
                                v-else-if="activeTab === 'diagnoses'"
                                class="space-y-4"
                            >
                                <form
                                    class="space-y-3 rounded-lg border border-border bg-muted/25 p-3.5"
                                    @submit.prevent="handleAddDiagnosis"
                                >
                                    <div class="space-y-1">
                                        <Label
                                            for="ws-cie-preset"
                                            class="text-xs"
                                        >
                                            Diagnósticos frecuentes en domicilio
                                        </Label>
                                        <Select
                                            :model-value="ciePresetValue"
                                            @update:model-value="
                                                selectCiePreset(String($event))
                                            "
                                        >
                                            <SelectTrigger
                                                id="ws-cie-preset"
                                                class="h-9 w-full bg-background text-xs"
                                            >
                                                <SelectValue
                                                    placeholder="Seleccionar plantilla CIE-11 (opcional)"
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem
                                                    v-for="item in COMMON_CIE11_DIAGNOSES"
                                                    :key="item.code"
                                                    :value="item.code"
                                                >
                                                    {{ item.code }} —
                                                    {{ item.name }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div
                                        class="grid grid-cols-1 gap-2.5 sm:grid-cols-3"
                                    >
                                        <div class="space-y-1 sm:col-span-2">
                                            <Label
                                                for="ws-diag-name"
                                                class="text-xs"
                                            >
                                                Impresión diagnóstica *
                                            </Label>
                                            <Input
                                                id="ws-diag-name"
                                                name="diag_name"
                                                v-model="diagnosisForm.name"
                                                placeholder="Nombre del diagnóstico"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="ws-diag-code"
                                                class="text-xs"
                                            >
                                                Código CIE-11
                                            </Label>
                                            <Input
                                                id="ws-diag-code"
                                                name="diag_code"
                                                v-model="
                                                    diagnosisForm.cie11Code
                                                "
                                                placeholder="Ej. BA00"
                                                class="h-9 bg-background font-mono text-xs uppercase"
                                            />
                                        </div>
                                    </div>

                                    <div
                                        class="grid grid-cols-1 items-end gap-2.5 sm:grid-cols-2"
                                    >
                                        <div class="space-y-1">
                                            <Label
                                                for="ws-diag-certainty"
                                                class="text-xs"
                                            >
                                                Certeza diagnóstica
                                            </Label>
                                            <Select
                                                v-model="
                                                    diagnosisForm.certainty
                                                "
                                            >
                                                <SelectTrigger
                                                    id="ws-diag-certainty"
                                                    class="h-9 w-full bg-background text-xs"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem
                                                        value="presuntivo"
                                                    >
                                                        Presuntivo
                                                    </SelectItem>
                                                    <SelectItem
                                                        value="definitivo"
                                                    >
                                                        Definitivo
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="ws-diag-notes"
                                                class="text-xs"
                                            >
                                                Nota clínica breve
                                            </Label>
                                            <Input
                                                id="ws-diag-notes"
                                                name="diag_notes"
                                                v-model="diagnosisForm.notes"
                                                placeholder="Criterio o hallazgo clave"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>
                                    </div>

                                    <div
                                        class="flex flex-wrap items-center justify-between gap-2 pt-1"
                                    >
                                        <label
                                            for="ws-diag-share"
                                            class="inline-flex items-center gap-2 text-xs text-muted-foreground"
                                        >
                                            <input
                                                id="ws-diag-share"
                                                name="share_in_chat"
                                                v-model="
                                                    diagnosisForm.shareInChat
                                                "
                                                type="checkbox"
                                                class="size-4 rounded border-input accent-primary"
                                            />
                                            <span>
                                                Registrar resumen en el chat
                                            </span>
                                        </label>

                                        <Button
                                            type="submit"
                                            size="sm"
                                            class="gap-1.5"
                                            :disabled="
                                                !diagnosisForm.name.trim()
                                            "
                                        >
                                            <Plus class="size-3.5" />
                                            Agregar diagnóstico
                                        </Button>
                                    </div>
                                </form>

                                <!-- Lista de diagnósticos del episodio -->
                                <div class="space-y-2.5">
                                    <p
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        Diagnósticos registrados ({{
                                            episode.diagnoses.length
                                        }})
                                    </p>

                                    <div
                                        v-if="episode.diagnoses.length === 0"
                                        class="rounded-lg border border-dashed border-border py-8 text-center text-xs text-muted-foreground"
                                    >
                                        Aún no se han registrado diagnósticos
                                        para este episodio domiciliario.
                                    </div>

                                    <div v-else class="space-y-2">
                                        <div
                                            v-for="diag in episode.diagnoses"
                                            :key="diag.id"
                                            class="rounded-lg border border-border bg-background/60 p-3 text-xs"
                                        >
                                            <div
                                                class="flex items-start justify-between gap-2"
                                            >
                                                <div class="min-w-0">
                                                    <div
                                                        class="flex flex-wrap items-center gap-1.5"
                                                    >
                                                        <span
                                                            class="rounded bg-primary/10 px-1.5 py-0.5 font-mono text-[10px] font-bold text-primary"
                                                        >
                                                            {{ diag.cie11Code }}
                                                        </span>
                                                        <span
                                                            class="font-semibold text-foreground"
                                                        >
                                                            {{ diag.name }}
                                                        </span>
                                                        <Badge
                                                            variant="secondary"
                                                            class="text-[10px] capitalize"
                                                        >
                                                            {{ diag.certainty }}
                                                        </Badge>
                                                    </div>
                                                    <p
                                                        v-if="diag.notes"
                                                        class="mt-1 text-muted-foreground"
                                                    >
                                                        {{ diag.notes }}
                                                    </p>
                                                    <p
                                                        class="mt-1 text-[10px] text-muted-foreground tabular-nums"
                                                    >
                                                        {{ diag.author }} ·
                                                        {{ diag.createdAt }}
                                                    </p>
                                                </div>

                                                <button
                                                    type="button"
                                                    aria-label="Eliminar diagnóstico"
                                                    class="rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                                                    @click="
                                                        emit(
                                                            'remove-diagnosis',
                                                            {
                                                                episodeId:
                                                                    episode.id,
                                                                diagnosisId:
                                                                    diag.id,
                                                            },
                                                        )
                                                    "
                                                >
                                                    <Trash2 class="size-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB 3: HISTORIA MÉDICA -->
                            <div
                                v-else-if="activeTab === 'history'"
                                class="space-y-4 text-xs"
                            >
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div
                                        class="rounded-lg border border-border bg-muted/25 p-3"
                                    >
                                        <p
                                            class="font-semibold text-foreground"
                                        >
                                            Antecedentes patológicos
                                        </p>
                                        <ul
                                            class="mt-1.5 list-disc space-y-1 pl-4 text-muted-foreground"
                                        >
                                            <li
                                                v-for="item in episode.chronicConditions"
                                                :key="item"
                                            >
                                                {{ item }}
                                            </li>
                                        </ul>
                                    </div>

                                    <div
                                        class="rounded-lg border border-border bg-muted/25 p-3"
                                    >
                                        <p
                                            class="font-semibold text-foreground"
                                        >
                                            Medicación crónica habitual
                                        </p>
                                        <ul
                                            class="mt-1.5 list-disc space-y-1 pl-4 text-muted-foreground"
                                        >
                                            <li
                                                v-for="med in episode.dailyMedications"
                                                :key="med"
                                            >
                                                {{ med }}
                                            </li>
                                        </ul>
                                    </div>
                                </div>

                                <div
                                    class="rounded-lg border border-border bg-muted/25 p-3"
                                >
                                    <p class="font-semibold text-foreground">
                                        Antecedentes quirúrgicos
                                    </p>
                                    <p class="mt-1 text-muted-foreground">
                                        {{ episode.surgicalHistory.join(' · ') }}
                                    </p>
                                </div>

                                <div class="space-y-2">
                                    <p class="font-semibold text-foreground">
                                        Cronología clínica previa
                                    </p>
                                    <div
                                        v-for="record in episode.medicalHistory"
                                        :key="record.id"
                                        class="rounded-lg border border-border bg-background/60 p-3"
                                    >
                                        <div
                                            class="flex items-center justify-between gap-2"
                                        >
                                            <span
                                                class="font-semibold text-foreground"
                                            >
                                                {{ record.type }}
                                            </span>
                                            <span
                                                class="text-[11px] text-muted-foreground tabular-nums"
                                            >
                                                {{ record.date }}
                                            </span>
                                        </div>
                                        <p
                                            class="mt-1 leading-relaxed text-muted-foreground"
                                        >
                                            {{ record.summary }}
                                        </p>
                                        <p
                                            class="mt-1 inline-flex items-center gap-1 text-[10px] text-muted-foreground"
                                        >
                                            <User class="size-3" />
                                            {{ record.clinician }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB 4: RÉCIPES Y PRESCRIPCIÓN DOMICILIARIA -->
                            <div v-else class="space-y-4">
                                <!-- Alerta automática de alergia cruzada -->
                                <div
                                    v-if="allergyConflict"
                                    role="alert"
                                    class="flex items-start gap-2.5 rounded-lg border border-rose-500/35 bg-rose-500/10 p-3 text-xs text-rose-800 dark:text-rose-200"
                                >
                                    <ShieldAlert
                                        class="mt-0.5 size-4 shrink-0 text-rose-600 dark:text-rose-400"
                                    />
                                    <div>
                                        <p class="font-semibold">
                                            Alerta de alergia registrada ({{
                                                allergyConflict
                                            }})
                                        </p>
                                        <p class="mt-0.5 opacity-90">
                                            El medicamento ingresado coincide
                                            con una alergia documentada en la
                                            historia médica del paciente.
                                            Verifica alternativa terapéutica.
                                        </p>
                                    </div>
                                </div>

                                <!-- Constructor de medicamento -->
                                <div
                                    class="space-y-3 rounded-lg border border-border bg-muted/25 p-3.5"
                                >
                                    <p
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        Nuevo récipe electrónico
                                    </p>

                                    <div
                                        class="grid grid-cols-1 items-end gap-2.5 sm:grid-cols-2"
                                    >
                                        <div class="space-y-1">
                                            <Label
                                                for="rx-drug"
                                                class="text-xs"
                                            >
                                                Principio activo y concentración
                                            </Label>
                                            <Input
                                                id="rx-drug"
                                                name="rx_drug"
                                                v-model="rxItemForm.drug"
                                                placeholder="Ej. Acetaminofén 500 mg"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="rx-dosage"
                                                class="text-xs"
                                            >
                                                Dosis
                                            </Label>
                                            <Input
                                                id="rx-dosage"
                                                name="rx_dosage"
                                                v-model="rxItemForm.dosage"
                                                placeholder="Ej. 1 tableta"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="rx-frequency"
                                                class="text-xs"
                                            >
                                                Frecuencia
                                            </Label>
                                            <Input
                                                id="rx-frequency"
                                                name="rx_frequency"
                                                v-model="rxItemForm.frequency"
                                                placeholder="Cada 8 horas"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="rx-duration"
                                                class="text-xs"
                                            >
                                                Duración
                                            </Label>
                                            <Input
                                                id="rx-duration"
                                                name="rx_duration"
                                                v-model="rxItemForm.duration"
                                                placeholder="5 días"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>
                                    </div>

                                    <div
                                        class="flex flex-col gap-2 sm:flex-row sm:items-end"
                                    >
                                        <div class="flex-1 space-y-1">
                                            <Label
                                                for="rx-instructions"
                                                class="text-xs"
                                            >
                                                Indicaciones para el paciente
                                            </Label>
                                            <Input
                                                id="rx-instructions"
                                                name="rx_instructions"
                                                v-model="
                                                    rxItemForm.instructions
                                                "
                                                placeholder="Ej. Tomar después de las comidas"
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>

                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            class="h-9 shrink-0 gap-1 bg-card"
                                            :disabled="!rxItemForm.drug.trim()"
                                            @click="addRxDraftItem"
                                        >
                                            <Plus class="size-3.5" />
                                            Añadir fármaco
                                        </Button>
                                    </div>

                                    <!-- Lista borrador del récipe -->
                                    <div
                                        v-if="rxDraftItems.length > 0"
                                        class="space-y-1.5 border-t border-border pt-2.5"
                                    >
                                        <div
                                            v-for="(item, idx) in rxDraftItems"
                                            :key="`${item.drug}-${idx}`"
                                            class="flex items-center justify-between gap-2 rounded-md border border-border bg-card px-3 py-2 text-xs"
                                        >
                                            <div class="min-w-0">
                                                <p
                                                    class="truncate font-semibold text-foreground"
                                                >
                                                    {{ item.drug }} —
                                                    {{ item.dosage }}
                                                </p>
                                                <p
                                                    class="truncate text-[11px] text-muted-foreground"
                                                >
                                                    {{ item.route }} ·
                                                    {{ item.frequency }} ·
                                                    {{ item.duration }}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                aria-label="Quitar medicamento del récipe"
                                                class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                @click="removeRxDraftItem(idx)"
                                            >
                                                <Trash2 class="size-3.5" />
                                            </button>
                                        </div>
                                    </div>

                                    <div
                                        class="grid grid-cols-1 gap-2.5 border-t border-border pt-3 sm:grid-cols-2"
                                    >
                                        <div class="space-y-1">
                                            <Label
                                                for="rx-delivery"
                                                class="text-xs"
                                            >
                                                Modalidad de despacho
                                            </Label>
                                            <Select v-model="rxDeliveryMode">
                                                <SelectTrigger
                                                    id="rx-delivery"
                                                    class="h-9 w-full bg-background text-xs"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="domicilio">
                                                        Farmacia a domicilio
                                                    </SelectItem>
                                                    <SelectItem value="retiro">
                                                        Retiro en farmacia
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div class="space-y-1">
                                            <Label
                                                for="rx-notes"
                                                class="text-xs"
                                            >
                                                Recomendaciones generales
                                            </Label>
                                            <Input
                                                id="rx-notes"
                                                name="rx_notes"
                                                v-model="rxNotes"
                                                placeholder="Hidratación, control de signos..."
                                                class="h-9 bg-background text-xs"
                                            />
                                        </div>
                                    </div>

                                    <div class="flex justify-end">
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="gap-1.5"
                                            :disabled="
                                                rxDraftItems.length === 0 &&
                                                !rxItemForm.drug.trim()
                                            "
                                            @click="handleIssuePrescription"
                                        >
                                            <Pill class="size-3.5" />
                                            Emitir récipe y enviar al chat
                                        </Button>
                                    </div>
                                </div>

                                <!-- Récipes emitidos -->
                                <div class="space-y-2.5">
                                    <p
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        Récipes emitidos en este episodio ({{
                                            episode.prescriptions.length
                                        }})
                                    </p>

                                    <div
                                        v-if="
                                            episode.prescriptions.length === 0
                                        "
                                        class="rounded-lg border border-dashed border-border py-7 text-center text-xs text-muted-foreground"
                                    >
                                        Aún no se han emitido récipes para este
                                        episodio.
                                    </div>

                                    <div v-else class="space-y-2.5">
                                        <article
                                            v-for="rx in episode.prescriptions"
                                            :key="rx.id"
                                            class="rounded-lg border border-border bg-background/60 p-3 text-xs"
                                        >
                                            <div
                                                class="flex items-center justify-between gap-2 border-b border-border/70 pb-2"
                                            >
                                                <div>
                                                    <span
                                                        class="font-mono font-bold text-primary"
                                                    >
                                                        {{ rx.code }}
                                                    </span>
                                                    <span
                                                        class="ml-2 text-[11px] text-muted-foreground tabular-nums"
                                                    >
                                                        {{ rx.issuedAt }} ·
                                                        {{
                                                            rx.deliveryMode ===
                                                            'domicilio'
                                                                ? 'Entrega a domicilio'
                                                                : 'Retiro en farmacia'
                                                        }}
                                                    </span>
                                                </div>

                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    class="h-7 gap-1 px-2 text-[11px]"
                                                    @click="
                                                        emit(
                                                            'print-prescription',
                                                            rx,
                                                        )
                                                    "
                                                >
                                                    <Printer class="size-3" />
                                                    Imprimir
                                                </Button>
                                            </div>

                                            <ul class="mt-2 space-y-1.5">
                                                <li
                                                    v-for="item in rx.items"
                                                    :key="item.id"
                                                    class="text-foreground"
                                                >
                                                    <strong class="font-semibold">
                                                        {{ item.drug }}
                                                    </strong>
                                                    ({{ item.dosage }}) ·
                                                    {{ item.frequency }} por
                                                    {{ item.duration }}
                                                    <span
                                                        v-if="item.instructions"
                                                        class="block text-[11px] text-muted-foreground"
                                                    >
                                                        {{ item.instructions }}
                                                    </span>
                                                </li>
                                            </ul>

                                            <p
                                                v-if="rx.notes"
                                                class="mt-2 border-t border-border/60 pt-1.5 text-[11px] text-muted-foreground"
                                            >
                                                {{ rx.notes }}
                                            </p>
                                        </article>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </template>
        </SheetContent>
    </Sheet>
</template>
