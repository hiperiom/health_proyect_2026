<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    Baby,
    Bone,
    Building2,
    CalendarDays,
    Check,
    CheckCircle2,
    Clock,
    Eye,
    FileText,
    FlaskConical,
    Heart,
    HeartPulse,
    Plus,
    RotateCcw,
    Search,
    ShieldPlus,
    Sparkles,
    Star,
    Stethoscope,
    Upload,
    Users,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import AppointmentHorizontalCarousel from '@/components/new_appointment/AppointmentHorizontalCarousel.vue';
import AppointmentSummaryDialog from '@/components/new_appointment/AppointmentSummaryDialog.vue';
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
import { dashboard } from '@/routes';
import {
    index as newAppointmentIndexRoute,
    store as newAppointmentStoreRoute,
} from '@/routes/new-appointment';
import type {
    AppointmentDoctorOption,
    AppointmentSpecialtyOption,
    AppointmentSummaryPayload,
    AppointmentTimeSlotOption,
    LabExamDraft,
    OutpatientCenterOption,
    RecentAppointmentBooking,
} from '@/types/new_appointment';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Nueva Cita', href: newAppointmentIndexRoute().url },
        ],
    }),
});

const props = defineProps<{
    outpatientCenters: OutpatientCenterOption[];
    specialties: AppointmentSpecialtyOption[];
    doctors: AppointmentDoctorOption[];
    timeSlots: AppointmentTimeSlotOption[];
    consultationReasons: string[];
    recentBookings: RecentAppointmentBooking[];
    today: string;
    canCreate: boolean;
}>();

const selectedCenterId = ref<string>('');
const selectedSpecialtyKey = ref<string>('');
const selectedDoctorKey = ref<string>('');
const showAllDoctors = ref(false);
const appointmentDate = ref<string>('');
const appointmentTime = ref<string>('');
const consultationReason = ref<string>('');
const exams = ref<LabExamDraft[]>([]);

const failedImages = reactive<Record<string, boolean>>({});
const validationErrors = ref<Record<string, string>>({});
const summaryOpen = ref(false);
const isSubmitting = ref(false);

// Autocomplete state
const autocompleteOpen = ref(false);
const highlightedReasonIndex = ref(-1);
let blurCloseTimer: ReturnType<typeof setTimeout> | null = null;
let resetTimer: ReturnType<typeof setTimeout> | null = null;

const SPECIALTY_ICONS: Record<string, Component> = {
    heart: Heart,
    sparkles: Sparkles,
    baby: Baby,
    bone: Bone,
    eye: Eye,
    brain: Activity,
    'heart-pulse': HeartPulse,
    'shield-plus': ShieldPlus,
    activity: Activity,
    stethoscope: Stethoscope,
};

const SPECIALTY_TONE_CLASSES: Record<string, string> = {
    rose: 'bg-rose-500/10 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400',
    amber: 'bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400',
    sky: 'bg-sky-500/10 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400',
    purple: 'bg-purple-500/10 text-purple-600 dark:bg-purple-500/15 dark:text-purple-400',
    teal: 'bg-primary/12 text-primary',
    indigo: 'bg-indigo-500/10 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-400',
    pink: 'bg-pink-500/10 text-pink-600 dark:bg-pink-500/15 dark:text-pink-400',
    blue: 'bg-blue-500/10 text-blue-600 dark:bg-blue-500/15 dark:text-blue-400',
    emerald: 'bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400',
};

const selectedCenter = computed(
    () =>
        props.outpatientCenters.find((c) => c.id === selectedCenterId.value) ??
        null,
);

const selectedSpecialty = computed(
    () =>
        props.specialties.find((s) => s.key === selectedSpecialtyKey.value) ??
        null,
);

const selectedDoctor = computed(
    () =>
        props.doctors.find((d) => d.key === selectedDoctorKey.value) ?? null,
);

const matchingDoctorsCount = computed(() => {
    if (!selectedSpecialty.value) {
        return props.doctors.length;
    }

    const specLower = selectedSpecialty.value.name.toLowerCase();
    return props.doctors.filter((doc) =>
        doc.specialtyNames.some((s) => s.toLowerCase() === specLower),
    ).length;
});

const displayedDoctors = computed(() => {
    if (
        !selectedSpecialty.value ||
        showAllDoctors.value ||
        matchingDoctorsCount.value === 0
    ) {
        return props.doctors;
    }

    const specLower = selectedSpecialty.value.name.toLowerCase();
    return props.doctors.filter((doc) =>
        doc.specialtyNames.some((s) => s.toLowerCase() === specLower),
    );
});

const selectedTimeSlotLabel = computed(() => {
    const slot = props.timeSlots.find((s) => s.value === appointmentTime.value);
    return slot?.label ?? appointmentTime.value;
});

const completedRequiredSteps = computed(() => {
    let count = 0;
    if (selectedCenter.value) {
        count += 1;
    }
    if (selectedSpecialty.value) {
        count += 1;
    }
    if (selectedDoctor.value) {
        count += 1;
    }
    if (appointmentDate.value && appointmentTime.value) {
        count += 1;
    }
    if (consultationReason.value.trim().length >= 3) {
        count += 1;
    }
    return count;
});

const hasDraftData = computed(
    () =>
        selectedCenterId.value !== '' ||
        selectedSpecialtyKey.value !== '' ||
        selectedDoctorKey.value !== '' ||
        appointmentDate.value !== '' ||
        appointmentTime.value !== '' ||
        consultationReason.value.trim() !== '' ||
        exams.value.length > 0,
);

const filteredReasons = computed(() => {
    const query = consultationReason.value.trim().toLowerCase();
    if (query === '') {
        return props.consultationReasons.slice(0, 8);
    }

    return props.consultationReasons.filter((reason) =>
        reason.toLowerCase().includes(query),
    );
});

const summaryPayload = computed<AppointmentSummaryPayload>(() => ({
    outpatientCenter: selectedCenter.value,
    specialty: selectedSpecialty.value,
    doctor: selectedDoctor.value,
    appointmentDate: appointmentDate.value,
    appointmentTime: appointmentTime.value,
    appointmentTimeLabel: selectedTimeSlotLabel.value,
    consultationReason: consultationReason.value.trim(),
    exams: exams.value,
}));

watch(selectedSpecialtyKey, () => {
    showAllDoctors.value = false;
    delete validationErrors.value.specialty_name;
});

onBeforeUnmount(() => {
    if (blurCloseTimer) {
        clearTimeout(blurCloseTimer);
    }
    if (resetTimer) {
        clearTimeout(resetTimer);
    }
});

function showErrorToast(title: string, message: string): void {
    toast.error(title, { description: message });
}

function specialtyIcon(iconKey: string): Component {
    return SPECIALTY_ICONS[iconKey] ?? Stethoscope;
}

function specialtyToneClass(tone: string): string {
    return SPECIALTY_TONE_CLASSES[tone] ?? 'bg-primary/12 text-primary';
}

function selectCenter(center: OutpatientCenterOption): void {
    selectedCenterId.value = center.id;
    delete validationErrors.value.outpatient_center;
}

function selectSpecialty(specialty: AppointmentSpecialtyOption): void {
    selectedSpecialtyKey.value = specialty.key;
    delete validationErrors.value.specialty_name;
}

function selectDoctor(doctor: AppointmentDoctorOption): void {
    selectedDoctorKey.value = doctor.key;
    delete validationErrors.value.doctor_name;
}

function splitHighlight(
    text: string,
    query: string,
): Array<{ text: string; match: boolean }> {
    const trimmed = query.trim();
    if (!trimmed) {
        return [{ text, match: false }];
    }

    const escaped = trimmed.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const regex = new RegExp(`(${escaped})`, 'ig');
    const parts = text.split(regex).filter((part) => part.length > 0);

    return parts.map((part) => ({
        text: part,
        match: part.toLowerCase() === trimmed.toLowerCase(),
    }));
}

function handleReasonInput(): void {
    delete validationErrors.value.consultation_reason;
    autocompleteOpen.value = true;
    highlightedReasonIndex.value = -1;
}

function handleReasonFocus(): void {
    if (blurCloseTimer) {
        clearTimeout(blurCloseTimer);
    }
    autocompleteOpen.value = true;
}

function handleReasonBlur(): void {
    blurCloseTimer = setTimeout(() => {
        autocompleteOpen.value = false;
        highlightedReasonIndex.value = -1;
    }, 180);
}

function selectReasonOption(reason: string): void {
    consultationReason.value = reason;
    delete validationErrors.value.consultation_reason;
    autocompleteOpen.value = false;
    highlightedReasonIndex.value = -1;
}

function handleReasonKeydown(event: KeyboardEvent): void {
    if (!autocompleteOpen.value && event.key === 'ArrowDown') {
        autocompleteOpen.value = true;
        return;
    }

    if (!autocompleteOpen.value || filteredReasons.value.length === 0) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        highlightedReasonIndex.value =
            (highlightedReasonIndex.value + 1) % filteredReasons.value.length;
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        highlightedReasonIndex.value =
            (highlightedReasonIndex.value - 1 + filteredReasons.value.length) %
            filteredReasons.value.length;
    } else if (
        event.key === 'Enter' &&
        highlightedReasonIndex.value >= 0 &&
        filteredReasons.value[highlightedReasonIndex.value]
    ) {
        event.preventDefault();
        selectReasonOption(
            filteredReasons.value[highlightedReasonIndex.value],
        );
    } else if (event.key === 'Escape') {
        autocompleteOpen.value = false;
        highlightedReasonIndex.value = -1;
    }
}

function addExam(): void {
    if (exams.value.length >= 10) {
        showErrorToast(
            'Límite alcanzado',
            'Puedes adjuntar hasta 10 exámenes por cita.',
        );
        return;
    }

    exams.value.push({
        uid: `exam-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
        exam_date: '',
        title: '',
        observations: '',
        file: null,
        file_name: '',
        file_size_label: '',
    });
}

function removeExam(uid: string): void {
    exams.value = exams.value.filter((item) => item.uid !== uid);
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function handleExamFileChange(event: Event, exam: LabExamDraft): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) {
        return;
    }

    const isPdf =
        file.type === 'application/pdf' ||
        file.name.toLowerCase().endsWith('.pdf');
    if (!isPdf) {
        showErrorToast(
            'Archivo no permitido',
            'Solo se permiten archivos en formato PDF.',
        );
        input.value = '';
        return;
    }

    if (file.size > 10 * 1024 * 1024) {
        showErrorToast(
            'Archivo demasiado grande',
            'El archivo PDF no debe superar los 10 MB.',
        );
        input.value = '';
        return;
    }

    exam.file = file;
    exam.file_name = file.name;
    exam.file_size_label = formatFileSize(file.size);
}

function clearExamFile(exam: LabExamDraft): void {
    exam.file = null;
    exam.file_name = '';
    exam.file_size_label = '';
}

function triggerFileInput(uid: string): void {
    const input = document.getElementById(
        `exam-file-${uid}`,
    ) as HTMLInputElement | null;
    input?.click();
}

function validateBeforeSummary(): boolean {
    const errors: Record<string, string> = {};

    if (!selectedCenter.value) {
        errors.outpatient_center = 'Selecciona un ambulatorio.';
    }
    if (!selectedSpecialty.value) {
        errors.specialty_name = 'Selecciona una especialidad médica.';
    }
    if (!selectedDoctor.value) {
        errors.doctor_name = 'Selecciona un médico para tu consulta.';
    }
    if (!appointmentDate.value) {
        errors.appointment_date = 'Selecciona la fecha de la cita.';
    } else if (appointmentDate.value < props.today) {
        errors.appointment_date =
            'La fecha de la cita no puede ser anterior a hoy.';
    }
    if (!appointmentTime.value) {
        errors.appointment_time = 'Selecciona la hora de la cita.';
    }
    if (consultationReason.value.trim().length < 3) {
        errors.consultation_reason =
            'Escribe el motivo principal de consulta (mínimo 3 caracteres).';
    }

    validationErrors.value = errors;

    if (Object.keys(errors).length > 0) {
        showErrorToast(
            'Faltan datos obligatorios',
            'Completa los pasos marcados antes de confirmar tu cita.',
        );

        const sectionByKey: Record<string, string> = {
            outpatient_center: 'step-ambulatorio',
            specialty_name: 'step-especialidad',
            doctor_name: 'step-medico',
            appointment_date: 'step-horario',
            appointment_time: 'step-horario',
            consultation_reason: 'step-motivo',
        };
        const firstErrorKey = Object.keys(errors)[0];
        const targetId = sectionByKey[firstErrorKey];
        if (targetId) {
            document
                .getElementById(targetId)
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        return false;
    }

    return true;
}

function openSummary(): void {
    if (!validateBeforeSummary()) {
        return;
    }
    summaryOpen.value = true;
}

function resetWizard(): void {
    selectedCenterId.value = '';
    selectedSpecialtyKey.value = '';
    selectedDoctorKey.value = '';
    showAllDoctors.value = false;
    appointmentDate.value = '';
    appointmentTime.value = '';
    consultationReason.value = '';
    exams.value = [];
    validationErrors.value = {};
}

function confirmAppointment(): void {
    if (
        !selectedCenter.value ||
        !selectedSpecialty.value ||
        !selectedDoctor.value
    ) {
        return;
    }

    isSubmitting.value = true;

    const formData = new FormData();
    formData.append('outpatient_center', selectedCenter.value.name);
    formData.append('outpatient_location', selectedCenter.value.subtitle);
    if (selectedSpecialty.value.id !== null) {
        formData.append(
            'medical_specialty_id',
            String(selectedSpecialty.value.id),
        );
    }
    formData.append('specialty_name', selectedSpecialty.value.name);
    if (selectedDoctor.value.id !== null) {
        formData.append('doctor_id', String(selectedDoctor.value.id));
    }
    formData.append('doctor_name', selectedDoctor.value.name);
    formData.append('doctor_specialty_label', selectedDoctor.value.subtitle);
    formData.append('appointment_date', appointmentDate.value);
    formData.append('appointment_time', appointmentTime.value);
    formData.append('consultation_reason', consultationReason.value.trim());

    exams.value.forEach((exam, idx) => {
        if (exam.exam_date) {
            formData.append(`exams[${idx}][exam_date]`, exam.exam_date);
        }
        if (exam.title.trim()) {
            formData.append(`exams[${idx}][title]`, exam.title.trim());
        }
        if (exam.observations.trim()) {
            formData.append(
                `exams[${idx}][observations]`,
                exam.observations.trim(),
            );
        }
        if (exam.file) {
            formData.append(`exams[${idx}][file]`, exam.file);
        }
    });

    router.post(newAppointmentStoreRoute.url(), formData, {
        preserveScroll: true,
        onSuccess: () => {
            summaryOpen.value = false;
            if (resetTimer) {
                clearTimeout(resetTimer);
            }
            resetTimer = setTimeout(() => {
                resetWizard();
            }, 220);
        },
        onError: (errors) => {
            summaryOpen.value = false;
            validationErrors.value = errors;
            const firstMessage =
                Object.values(errors)[0] ??
                'Revisa los campos del formulario.';
            showErrorToast('No se pudo agendar la cita', firstMessage);
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
}

function formatTime12h(value: string): string {
    const slot = props.timeSlots.find((s) => s.value === value);
    return slot?.label ?? value;
}
</script>

<template>
    <div class="crud-page pb-10">
        <Head title="Nueva Cita" />

        <!-- Cabecera alineada al mismo eje que el asistente -->
        <div
            class="mx-auto flex w-full max-w-[840px] flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="page"
                title="Nueva Cita"
                description="Agenda tu consulta médica en 6 pasos: centro, especialidad, médico, horario, motivo y exámenes previos."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    variant="outline"
                    class="h-8 gap-1.5 px-3 text-xs tabular-nums"
                >
                    <CheckCircle2 class="size-3.5 text-primary" />
                    <span>{{ completedRequiredSteps }} de 5 pasos obligatorios</span>
                </Badge>

                <Button
                    v-if="hasDraftData"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-8 gap-1.5 text-xs text-muted-foreground"
                    @click="resetWizard"
                >
                    <RotateCcw class="size-3.5" />
                    <span>Limpiar</span>
                </Button>
            </div>
        </div>

        <!-- Contenedor centrado del asistente (fiel al flujo vertical de 6 secciones) -->
        <div class="mx-auto w-full max-w-[840px] space-y-5">
            <!-- =============================================================== -->
            <!-- SECCIÓN 1: AMBULATORIO (1 de 6)                                -->
            <!-- =============================================================== -->
            <section
                id="step-ambulatorio"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.outpatient_center
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Building2 class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        1. Ambulatorio
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (1 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona un ambulatorio
                            <span class="text-destructive">*</span>
                        </p>
                        <span
                            v-if="selectedCenter"
                            class="text-xs font-medium text-primary"
                        >
                            {{ selectedCenter.name }}
                        </span>
                    </div>

                    <AppointmentHorizontalCarousel
                        label="Seleccionar ambulatorio"
                    >
                        <button
                            v-for="center in outpatientCenters"
                            :key="center.id"
                            type="button"
                            role="option"
                            :aria-selected="selectedCenterId === center.id"
                            class="relative flex w-[132px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border-2 text-left transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedCenterId === center.id
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectCenter(center)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedCenterId === center.id
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[72px] w-full items-center justify-center overflow-hidden bg-muted"
                            >
                                <img
                                    v-if="!failedImages[center.id]"
                                    :src="center.image"
                                    :alt="center.name"
                                    loading="lazy"
                                    class="size-full object-cover"
                                    @error="failedImages[center.id] = true"
                                />
                                <Building2
                                    v-else
                                    class="size-7 text-muted-foreground/60"
                                />
                            </div>

                            <div class="w-full px-2.5 py-2.5 text-center">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ center.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{ center.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <p
                        v-if="validationErrors.outpatient_center"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.outpatient_center }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- SECCIÓN 2: ESPECIALIDAD (2 de 6)                               -->
            <!-- =============================================================== -->
            <section
                id="step-especialidad"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.specialty_name
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Activity class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        2. Especialidad
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (2 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona especialidad
                            <span class="text-destructive">*</span>
                        </p>
                        <span
                            v-if="selectedSpecialty"
                            class="text-xs font-medium text-primary"
                        >
                            {{ selectedSpecialty.name }}
                        </span>
                    </div>

                    <AppointmentHorizontalCarousel
                        label="Seleccionar especialidad médica"
                    >
                        <button
                            v-for="spec in specialties"
                            :key="spec.key"
                            type="button"
                            role="option"
                            :aria-selected="selectedSpecialtyKey === spec.key"
                            class="relative flex w-[124px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border-2 text-left transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedSpecialtyKey === spec.key
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectSpecialty(spec)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedSpecialtyKey === spec.key
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[68px] w-full items-center justify-center border-b border-border/60"
                                :class="specialtyToneClass(spec.tone)"
                            >
                                <component
                                    :is="specialtyIcon(spec.icon)"
                                    class="size-7"
                                />
                            </div>

                            <div class="w-full px-2 py-2.5 text-center">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ spec.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{ spec.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <p
                        v-if="validationErrors.specialty_name"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.specialty_name }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- SECCIÓN 3: MÉDICO (3 de 6)                                     -->
            <!-- =============================================================== -->
            <section
                id="step-medico"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.doctor_name ? 'border-destructive/60' : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Users class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">3. Médico</h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (3 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona médico
                            <span class="text-destructive">*</span>
                        </p>

                        <button
                            v-if="
                                selectedSpecialty &&
                                matchingDoctorsCount > 0 &&
                                matchingDoctorsCount < doctors.length
                            "
                            type="button"
                            class="text-xs font-medium text-primary hover:underline"
                            @click="showAllDoctors = !showAllDoctors"
                        >
                            {{
                                showAllDoctors
                                    ? `Filtrar por ${selectedSpecialty.name}`
                                    : `Ver todos los médicos (${doctors.length})`
                            }}
                        </button>
                    </div>

                    <div
                        role="listbox"
                        aria-label="Seleccionar médico"
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5"
                    >
                        <button
                            v-for="doc in displayedDoctors"
                            :key="doc.key"
                            type="button"
                            role="option"
                            :aria-selected="selectedDoctorKey === doc.key"
                            class="relative flex flex-col overflow-hidden rounded-xl border-2 text-center transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedDoctorKey === doc.key
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectDoctor(doc)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedDoctorKey === doc.key
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[82px] w-full items-center justify-center overflow-hidden bg-muted"
                            >
                                <img
                                    v-if="doc.avatar && !failedImages[doc.key]"
                                    :src="doc.avatar"
                                    :alt="doc.name"
                                    loading="lazy"
                                    class="size-full object-cover"
                                    @error="failedImages[doc.key] = true"
                                />
                                <span
                                    v-else
                                    class="flex size-12 items-center justify-center rounded-full bg-primary/15 text-sm font-bold text-primary"
                                >
                                    {{ doc.initials }}
                                </span>
                            </div>

                            <div class="w-full px-2 py-2.5">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ doc.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{ doc.subtitle }}
                                </p>
                                <div
                                    class="mt-1.5 inline-flex items-center justify-center gap-1 text-[10px] text-muted-foreground tabular-nums"
                                >
                                    <Star
                                        class="size-3 fill-amber-400 text-amber-400"
                                    />
                                    <span class="font-semibold text-foreground">
                                        {{ doc.rating.toFixed(1) }}
                                    </span>
                                    <span>({{ doc.reviews }})</span>
                                </div>
                            </div>
                        </button>
                    </div>

                    <p
                        v-if="validationErrors.doctor_name"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.doctor_name }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- SECCIÓN 4: FECHA Y HORA DE LA CITA (4 de 6)                    -->
            <!-- =============================================================== -->
            <section
                id="step-horario"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.appointment_date ||
                    validationErrors.appointment_time
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <CalendarDays class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        4. Fecha y Hora de la Cita
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (4 de 6)
                    </span>
                </header>

                <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label
                            for="new-appointment-date"
                            class="text-xs font-semibold text-foreground"
                        >
                            Fecha <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="new-appointment-date"
                            name="appointment_date"
                            v-model="appointmentDate"
                            type="date"
                            :min="today"
                            class="h-10 bg-muted/40 text-sm focus:bg-background"
                            @input="delete validationErrors.appointment_date"
                        />
                        <p
                            v-if="validationErrors.appointment_date"
                            class="text-xs text-destructive"
                        >
                            {{ validationErrors.appointment_date }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label
                            for="new-appointment-time"
                            class="text-xs font-semibold text-foreground"
                        >
                            Hora <span class="text-destructive">*</span>
                        </Label>
                        <Select
                            v-model="appointmentTime"
                            @update:model-value="
                                delete validationErrors.appointment_time
                            "
                        >
                            <SelectTrigger
                                id="new-appointment-time"
                                aria-label="Seleccionar hora de la cita"
                                class="!h-10 w-full bg-muted/40 text-sm"
                            >
                                <SelectValue
                                    placeholder="Seleccionar hora..."
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="slot in timeSlots"
                                    :key="slot.value"
                                    :value="slot.value"
                                    class="tabular-nums"
                                >
                                    {{ slot.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="validationErrors.appointment_time"
                            class="text-xs text-destructive"
                        >
                            {{ validationErrors.appointment_time }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- SECCIÓN 5: MOTIVO DE CONSULTA CON AUTOCOMPLETADO (5 de 6)      -->
            <!-- =============================================================== -->
            <section
                id="step-motivo"
                class="app-surface-card transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.consultation_reason
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 rounded-t-xl border-b border-border bg-card px-5 py-4"
                >
                    <FileText class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        5. Motivo de Consulta
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (5 de 6)
                    </span>
                </header>

                <div class="space-y-1.5 p-5">
                    <Label
                        for="new-appointment-reason"
                        class="text-xs font-semibold text-foreground"
                    >
                        Motivo principal <span class="text-destructive">*</span>
                    </Label>

                    <div class="relative">
                        <Input
                            id="new-appointment-reason"
                            name="consultation_reason"
                            v-model="consultationReason"
                            type="text"
                            autocomplete="off"
                            placeholder="Escribe el motivo de tu consulta..."
                            class="h-11 bg-muted/40 text-sm focus:bg-background"
                            @input="handleReasonInput"
                            @focus="handleReasonFocus"
                            @blur="handleReasonBlur"
                            @keydown="handleReasonKeydown"
                        />

                        <!-- Menú de autocompletado -->
                        <div
                            v-if="autocompleteOpen"
                            role="listbox"
                            aria-label="Sugerencias de motivo de consulta"
                            class="absolute right-0 left-0 z-30 mt-1.5 max-h-56 overflow-y-auto rounded-lg border border-border bg-popover py-1 shadow-lg"
                        >
                            <template v-if="filteredReasons.length > 0">
                                <button
                                    v-for="(reason, idx) in filteredReasons"
                                    :key="reason"
                                    type="button"
                                    role="option"
                                    :aria-selected="
                                        idx === highlightedReasonIndex
                                    "
                                    class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs transition-colors"
                                    :class="
                                        idx === highlightedReasonIndex
                                            ? 'bg-primary/12 text-primary'
                                            : 'text-foreground hover:bg-primary/10 hover:text-primary'
                                    "
                                    @mousedown.prevent="
                                        selectReasonOption(reason)
                                    "
                                >
                                    <Search
                                        class="size-3.5 shrink-0 text-muted-foreground"
                                    />
                                    <span>
                                        <template
                                            v-for="(seg, sIdx) in splitHighlight(
                                                reason,
                                                consultationReason,
                                            )"
                                            :key="sIdx"
                                        >
                                            <strong
                                                v-if="seg.match"
                                                class="font-semibold text-primary"
                                            >
                                                {{ seg.text }}
                                            </strong>
                                            <template v-else>{{
                                                seg.text
                                            }}</template>
                                        </template>
                                    </span>
                                </button>
                            </template>
                            <div
                                v-else
                                class="flex items-center gap-2 px-3.5 py-2.5 text-xs text-muted-foreground"
                            >
                                <AlertCircle class="size-3.5 shrink-0" />
                                <span>
                                    Sin coincidencias en sugerencias — puedes
                                    usar tu motivo personalizado.
                                </span>
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="validationErrors.consultation_reason"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.consultation_reason }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- SECCIÓN 6: EXÁMENES DE LABORATORIO (6 de 6)                    -->
            <!-- =============================================================== -->
            <section
                id="step-examenes"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <FlaskConical class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        6. Exámenes de Laboratorio
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (6 de 6)
                    </span>
                </header>

                <div class="space-y-4 p-5">
                    <div class="flex items-center gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Adjuntar exámenes previos
                        </p>
                        <span
                            class="inline-flex items-center rounded-full bg-primary/12 px-2.5 py-0.5 text-[11px] font-semibold text-primary tabular-nums"
                        >
                            {{ exams.length }}
                            {{ exams.length === 1 ? 'archivo' : 'archivos' }}
                        </span>
                    </div>

                    <!-- Tarjetas de exámenes -->
                    <div v-if="exams.length > 0" class="space-y-3">
                        <article
                            v-for="(exam, index) in exams"
                            :key="exam.uid"
                            class="space-y-3 rounded-xl border border-border bg-muted/40 p-4 transition-colors hover:border-primary/40"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <div
                                    class="flex items-center gap-2 text-xs font-semibold text-foreground"
                                >
                                    <span
                                        class="flex size-5 items-center justify-center rounded-md bg-primary/15 text-[11px] font-bold text-primary tabular-nums"
                                    >
                                        {{ index + 1 }}
                                    </span>
                                    <span>Examen #{{ index + 1 }}</span>
                                </div>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-7 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    :aria-label="`Eliminar examen ${index + 1}`"
                                    @click="removeExam(exam.uid)"
                                >
                                    <X class="size-4" />
                                </Button>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <Label
                                        :for="`exam-date-${exam.uid}`"
                                        class="text-xs font-medium text-foreground"
                                    >
                                        Fecha de Realización
                                    </Label>
                                    <Input
                                        :id="`exam-date-${exam.uid}`"
                                        :name="`exams[${index}][exam_date]`"
                                        v-model="exam.exam_date"
                                        type="date"
                                        :max="today"
                                        class="h-10 bg-background text-xs"
                                    />
                                </div>

                                <div class="space-y-1">
                                    <Label
                                        :for="`exam-title-${exam.uid}`"
                                        class="text-xs font-medium text-foreground"
                                    >
                                        Título del Examen
                                    </Label>
                                    <Input
                                        :id="`exam-title-${exam.uid}`"
                                        :name="`exams[${index}][title]`"
                                        v-model="exam.title"
                                        type="text"
                                        placeholder="Ej: Hemograma completo"
                                        class="h-10 bg-background text-xs"
                                    />
                                </div>
                            </div>

                            <!-- Zona de archivo PDF (sin controles interactivos anidados) -->
                            <div class="space-y-1">
                                <Label
                                    :for="`exam-file-${exam.uid}`"
                                    class="text-xs font-medium text-foreground"
                                >
                                    Archivo PDF
                                </Label>

                                <input
                                    :id="`exam-file-${exam.uid}`"
                                    :name="`exams[${index}][file]`"
                                    type="file"
                                    accept=".pdf,application/pdf"
                                    class="sr-only"
                                    @change="
                                        handleExamFileChange($event, exam)
                                    "
                                />

                                <button
                                    v-if="!exam.file"
                                    type="button"
                                    class="flex min-h-[84px] w-full cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-border bg-card px-4 py-3 text-center transition-colors hover:border-primary hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click="triggerFileInput(exam.uid)"
                                >
                                    <Upload
                                        class="mb-1.5 size-5 text-muted-foreground"
                                    />
                                    <span
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        Subir PDF
                                    </span>
                                    <span
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Máximo 10 MB · Formato .pdf
                                    </span>
                                </button>

                                <div
                                    v-else
                                    class="flex min-h-[84px] flex-col items-center justify-center rounded-lg border-2 border-solid border-primary bg-primary/10 px-4 py-3 text-center"
                                >
                                    <FileText
                                        class="mb-1 size-5 text-primary"
                                    />
                                    <p
                                        class="max-w-full truncate text-xs font-semibold text-primary"
                                    >
                                        {{ exam.file_name }}
                                    </p>
                                    <div
                                        class="mt-1 flex items-center gap-3 text-[11px] text-muted-foreground"
                                    >
                                        <span class="tabular-nums">
                                            {{ exam.file_size_label }}
                                        </span>
                                        <button
                                            type="button"
                                            class="font-medium text-primary hover:underline"
                                            @click="triggerFileInput(exam.uid)"
                                        >
                                            Cambiar PDF
                                        </button>
                                        <button
                                            type="button"
                                            class="font-medium text-destructive hover:underline"
                                            @click="clearExamFile(exam)"
                                        >
                                            Quitar archivo
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <Label
                                    :for="`exam-obs-${exam.uid}`"
                                    class="text-xs font-medium text-foreground"
                                >
                                    Observaciones
                                </Label>
                                <textarea
                                    :id="`exam-obs-${exam.uid}`"
                                    :name="`exams[${index}][observations]`"
                                    v-model="exam.observations"
                                    rows="2"
                                    placeholder="Agrega observaciones relevantes del resultado..."
                                    class="crud-textarea min-h-[64px] bg-background text-xs"
                                />
                            </div>
                        </article>
                    </div>

                    <button
                        type="button"
                        class="flex w-full items-center justify-center gap-2 rounded-lg border-2 border-dashed border-primary px-4 py-2.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="addExam"
                    >
                        <Plus class="size-4" />
                        <span>Agregar Examen</span>
                    </button>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- ACCIÓN FINAL: CONFIRMAR CITA                                   -->
            <!-- =============================================================== -->
            <div class="pt-1">
                <Button
                    type="button"
                    size="lg"
                    class="h-12 w-full gap-2 text-sm font-semibold shadow-sm"
                    :disabled="!canCreate || isSubmitting"
                    @click="openSummary"
                >
                    <Check class="size-4" />
                    <span>Confirmar Cita</span>
                </Button>
            </div>

            <!-- =============================================================== -->
            <!-- CITAS AGENDADAS RECIENTEMENTE                                  -->
            <!-- =============================================================== -->
            <section
                v-if="recentBookings.length > 0"
                class="app-surface-card overflow-hidden"
            >
                <header
                    class="flex items-center justify-between gap-2 border-b border-border bg-muted/30 px-5 py-3.5"
                >
                    <div class="flex items-center gap-2">
                        <Clock class="size-4 text-primary" />
                        <h2 class="text-xs font-bold text-foreground">
                            Citas agendadas recientemente
                        </h2>
                    </div>
                    <Badge variant="secondary" class="text-[11px] tabular-nums">
                        {{ recentBookings.length }}
                    </Badge>
                </header>

                <div class="divide-y divide-border">
                    <div
                        v-for="booking in recentBookings"
                        :key="booking.id"
                        class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="font-mono text-xs font-bold text-primary"
                                >
                                    {{ booking.code }}
                                </span>
                                <span class="text-xs font-semibold text-foreground">
                                    {{ booking.specialty_name }} ·
                                    {{ booking.doctor_name }}
                                </span>
                            </div>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ booking.outpatient_center }} ·
                                {{ booking.consultation_reason }}
                            </p>
                        </div>

                        <div
                            class="flex shrink-0 flex-wrap items-center gap-2 text-xs tabular-nums"
                        >
                            <Badge variant="outline" class="text-[11px]">
                                {{ booking.appointment_date }} ·
                                {{ formatTime12h(booking.appointment_time) }}
                            </Badge>
                            <Badge
                                v-if="booking.exams_count > 0"
                                variant="secondary"
                                class="text-[11px]"
                            >
                                {{ booking.exams_count }}
                                {{
                                    booking.exams_count === 1
                                        ? 'examen'
                                        : 'exámenes'
                                }}
                            </Badge>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Modal de resumen antes de confirmar definitivamente -->
        <AppointmentSummaryDialog
            v-model:open="summaryOpen"
            :summary="summaryPayload"
            :submitting="isSubmitting"
            :can-create="canCreate"
            @confirm="confirmAppointment"
        />
    </div>
</template>
