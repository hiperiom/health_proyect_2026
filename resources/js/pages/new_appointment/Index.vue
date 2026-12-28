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
    Eye,
    FileText,
    FlaskConical,
    Heart,
    HeartPulse,
    HelpCircle,
    Hospital,
    Info,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldPlus,
    Sparkles,
    Star,
    Stethoscope,
    User,
    Users,
    Video,
    X,
} from '@lucide/vue';
import type { Driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import AppointmentDocumentsSection from '@/components/new_appointment/AppointmentDocumentsSection.vue';
import AppointmentHorizontalCarousel from '@/components/new_appointment/AppointmentHorizontalCarousel.vue';
import AppointmentSummaryDialog from '@/components/new_appointment/AppointmentSummaryDialog.vue';
import DoctorAvailabilityCalendar from '@/components/new_appointment/DoctorAvailabilityCalendar.vue';
import InPersonConsultationGuidelinesDialog from '@/components/new_appointment/InPersonConsultationGuidelinesDialog.vue';
import LaboratoryGuidelinesDialog from '@/components/new_appointment/LaboratoryGuidelinesDialog.vue';
import VideoConsultationGuidelinesDialog from '@/components/new_appointment/VideoConsultationGuidelinesDialog.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useRegisterFormProgress } from '@/composables/useFormProgress';
import { buildNewAppointmentTourSteps } from '@/lib/newAppointmentTour';
import { dashboard } from '@/routes';
import {
    index as newAppointmentIndexRoute,
    store as newAppointmentStoreRoute,
} from '@/routes/new-appointment';
import type {
    AppointmentDoctorOption,
    AppointmentDocumentDraft,
    AppointmentModalityOption,
    AppointmentModalityValue,
    AppointmentSpecialtyOption,
    AppointmentSummaryPayload,
    BranchOption,
    DoctorAvailabilityResponse,
    DoctorAvailableSlot,
    FreeStorageSpaceResponse,
    HealthCenterOption,
    PatientHistoryDocumentOption,
    PatientOldestDocumentOption,
    PatientStorageQuota,
} from '@/types/new_appointment';
import type { BookingPenaltyStatus } from '@/types/patient_dashboard';
import type { BookingBeneficiaryOption } from '@/types/patient_relatives';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Nueva Cita', href: newAppointmentIndexRoute().url },
        ],
    }),
});

const props = defineProps<{
    healthCenters: HealthCenterOption[];
    branches: BranchOption[];
    specialties: AppointmentSpecialtyOption[];
    doctors: AppointmentDoctorOption[];
    availableModalities?: AppointmentModalityOption[];
    consultationReasons: string[];
    featuredReasons: string[];
    today: string;
    canCreate: boolean;
    maxDocumentFileSizeMb?: number;
    existingDocuments?: PatientHistoryDocumentOption[];
    storageQuota?: PatientStorageQuota | null;
    canFreeStorageSpace?: boolean;
    oldestDocuments?: PatientOldestDocumentOption[];
    freeStorageSpaceUrl?: string | null;
    beneficiary?: BookingBeneficiaryOption | null;
    eligibleBeneficiaries?: BookingBeneficiaryOption[];
    activeSpecialtyBookings?: Record<
        number,
        {
            bookingId: number;
            code: string;
            appointmentDate: string | null;
            statusLabel: string;
        }
    >;
    bookingPenalty?: BookingPenaltyStatus | null;
    autoConfirmAppointments?: boolean;
    initialSelection: {
        health_center_id: number | null;
        ambulatory_id: number | null;
        medical_specialty_id: number | null;
        doctor_id: number | null;
        appointment_modality?: AppointmentModalityValue | null;
    };
}>();

const DEFAULT_MODALITIES: AppointmentModalityOption[] = [
    {
        value: 'in_person',
        label: 'Consulta Presencial',
        shortLabel: 'Presencial',
        description: 'Atención presencial en consultorio por orden de llegada.',
    },
    {
        value: 'video',
        label: 'Videollamada',
        shortLabel: 'Videollamada',
        description:
            'Consulta médica virtual por videollamada según orden de turno.',
    },
    {
        value: 'laboratory',
        label: 'Entrega de Laboratorio',
        shortLabel: 'Laboratorio',
        description: 'Toma de muestras o entrega de resultados de laboratorio.',
    },
];

const modalityOptions = computed<AppointmentModalityOption[]>(
    () =>
        props.availableModalities && props.availableModalities.length > 0
            ? props.availableModalities
            : DEFAULT_MODALITIES,
);

const maxFileSizeMb = computed<number>(() => {
    const candidate = Number(props.maxDocumentFileSizeMb ?? 5);

    if (!Number.isFinite(candidate) || candidate < 1) {
        return 5;
    }

    return Math.floor(candidate);
});

const maxFileSizeBytes = computed<number>(
    () => maxFileSizeMb.value * 1024 * 1024,
);

const selectedModality = computed<AppointmentModalityValue>(
    () => props.initialSelection.appointment_modality ?? 'in_person',
);

const selectedModalityOption = computed<AppointmentModalityOption>(
    () =>
        modalityOptions.value.find(
            (opt) => opt.value === selectedModality.value,
        ) ?? modalityOptions.value[0],
);

const selectedModalityIconTone = computed<string>(() => {
    if (selectedModality.value === 'video') {
        return 'bg-info-subtle text-info-emphasis border-info-subtle';
    }

    if (selectedModality.value === 'laboratory') {
        return 'bg-warning-subtle text-warning-emphasis border-warning-subtle';
    }

    return 'bg-primary-subtle text-primary-emphasis border-primary-subtle';
});

const hasSingleHealthCenter = computed(
    () => props.healthCenters.length === 1,
);

const singleCenterBranches = computed(() =>
    hasSingleHealthCenter.value
        ? props.branches.filter(
              (branch) => branch.health_center_id === props.healthCenters[0].id,
          )
        : [],
);

const hasSingleHealthCenterAndSingleBranch = computed(
    () =>
        hasSingleHealthCenter.value && singleCenterBranches.value.length === 1,
);

function doctorOffersSpecialtyAtBranch(
    doctor: AppointmentDoctorOption,
    branchId: number,
    specialtyId: number,
): boolean {
    const branchSpecs = doctor.branch_specialties?.[branchId];

    if (Array.isArray(branchSpecs)) {
        return branchSpecs.includes(specialtyId);
    }

    return doctor.specialty_ids.includes(specialtyId);
}

const singleBranchSpecialties = computed(() => {
    if (!hasSingleHealthCenterAndSingleBranch.value) {
        return [];
    }

    const centerId = props.healthCenters[0].id;
    const branchId = singleCenterBranches.value[0].id;

    return props.specialties.filter(
        (specialty) =>
            specialty.ambulatory_ids.includes(branchId) &&
            props.doctors.some(
                (doctor) =>
                    doctor.health_center_ids.includes(centerId) &&
                    doctor.ambulatory_ids.includes(branchId) &&
                    doctorOffersSpecialtyAtBranch(
                        doctor,
                        branchId,
                        specialty.id,
                    ),
            ),
    );
});

const singleSpecialtyDoctors = computed(() => {
    if (
        !hasSingleHealthCenterAndSingleBranch.value ||
        singleBranchSpecialties.value.length !== 1
    ) {
        return [];
    }

    const centerId = props.healthCenters[0].id;
    const branchId = singleCenterBranches.value[0].id;
    const specialtyId = singleBranchSpecialties.value[0].id;

    return props.doctors.filter(
        (doctor) =>
            doctor.health_center_ids.includes(centerId) &&
            doctor.ambulatory_ids.includes(branchId) &&
            doctorOffersSpecialtyAtBranch(doctor, branchId, specialtyId),
    );
});

const isSingleOptionFlow = computed(
    () =>
        hasSingleHealthCenterAndSingleBranch.value &&
        singleBranchSpecialties.value.length === 1 &&
        singleSpecialtyDoctors.value.length === 1,
);

const showHealthCenterStep = computed(() => !hasSingleHealthCenter.value);

const showBranchStep = computed(
    () => !hasSingleHealthCenterAndSingleBranch.value,
);

const showSpecialtyStep = computed(() => !isSingleOptionFlow.value);

const showDoctorStep = computed(() => !isSingleOptionFlow.value);

const totalVisibleSteps = computed(() => {
    let total = 2;

    if (showHealthCenterStep.value) {
        total += 1;
    }

    if (showBranchStep.value) {
        total += 1;
    }

    if (showSpecialtyStep.value) {
        total += 1;
    }

    if (showDoctorStep.value) {
        total += 1;
    }

    return total;
});

const stepNumbers = computed(() => {
    let current = 1;
    const healthCenter = showHealthCenterStep.value ? current++ : null;
    const branch = showBranchStep.value ? current++ : null;
    const specialty = showSpecialtyStep.value ? current++ : null;
    const doctor = showDoctorStep.value ? current++ : null;
    const date = current++;
    const reason = current++;

    return {
        healthCenter,
        branch,
        specialty,
        doctor,
        date,
        reason,
    };
});

const headingDescription = computed(() => {
    if (isSingleOptionFlow.value) {
        return 'Agenda tu turno por orden de llegada eligiendo fecha disponible y motivo de consulta.';
    }

    if (!showHealthCenterStep.value && !showBranchStep.value) {
        return 'Agenda tu turno por orden de llegada eligiendo especialidad, médico y fecha disponible.';
    }

    if (!showHealthCenterStep.value) {
        return 'Agenda tu turno por orden de llegada eligiendo sucursal, especialidad, médico y fecha disponible.';
    }

    return 'Agenda tu turno por orden de llegada eligiendo centro de salud, sucursal, especialidad, médico y fecha disponible.';
});

const initialHealthCenter =
    props.healthCenters.length === 1
        ? props.healthCenters[0]
        : (props.healthCenters.find(
              (center) => center.id === props.initialSelection.health_center_id,
          ) ?? null);
const initialCenterBranches = initialHealthCenter
    ? props.branches.filter(
          (branch) => branch.health_center_id === initialHealthCenter.id,
      )
    : [];
const initialBranch = initialHealthCenter
    ? props.healthCenters.length === 1 && initialCenterBranches.length === 1
        ? initialCenterBranches[0]
        : (initialCenterBranches.find(
              (branch) => branch.id === props.initialSelection.ambulatory_id,
          ) ?? null)
    : null;
const initialDoctor = initialBranch
    ? (props.doctors.find(
          (doctor) =>
              doctor.id === props.initialSelection.doctor_id &&
              doctor.health_center_ids.includes(
                  initialBranch.health_center_id,
              ) &&
              doctor.ambulatory_ids.includes(initialBranch.id),
      ) ?? null)
    : null;
const branchSpecialties = initialBranch
    ? props.specialties.filter(
          (specialty) =>
              specialty.ambulatory_ids.includes(initialBranch.id) &&
              props.doctors.some(
                  (doctor) =>
                      doctor.health_center_ids.includes(
                          initialBranch.health_center_id,
                      ) &&
                      doctor.ambulatory_ids.includes(initialBranch.id) &&
                      doctor.specialty_ids.includes(specialty.id),
              ),
      )
    : [];
const initialSpecialty =
    branchSpecialties.find(
        (specialty) =>
            specialty.id === props.initialSelection.medical_specialty_id &&
            (!initialDoctor ||
                initialDoctor.specialty_ids.includes(specialty.id)),
    ) ??
    (initialDoctor
        ? (branchSpecialties.find((specialty) =>
              initialDoctor.specialty_ids.includes(specialty.id),
          ) ?? null)
        : null);

const selectedHealthCenterId = ref<number | null>(
    initialHealthCenter?.id ?? null,
);
const selectedBranchId = ref<number | null>(initialBranch?.id ?? null);
const selectedSpecialtyId = ref<number | null>(
    isSingleOptionFlow.value
        ? singleBranchSpecialties.value[0].id
        : (initialSpecialty?.id ?? null),
);
const selectedDoctorId = ref<number | null>(
    isSingleOptionFlow.value
        ? singleSpecialtyDoctors.value[0].id
        : initialDoctor && initialSpecialty
          ? initialDoctor.id
          : null,
);

const activeMonth = ref<string>(props.today.slice(0, 7));
const availability = ref<DoctorAvailabilityResponse | null>(null);
const availabilityLoading = ref(false);
const selectedDate = ref<string>('');
const selectedSlot = ref<DoctorAvailableSlot | null>(null);

const consultationReason = ref<string>('');
const attachedDocuments = ref<AppointmentDocumentDraft[]>([]);
const storageQuotaState = ref<PatientStorageQuota | null>(
    props.storageQuota ?? null,
);
const existingDocumentsState = ref<PatientHistoryDocumentOption[]>(
    props.existingDocuments ?? [],
);
const oldestDocumentsState = ref<PatientOldestDocumentOption[]>(
    props.oldestDocuments ?? [],
);

watch(
    () => props.storageQuota,
    (next) => {
        storageQuotaState.value = next ?? null;
    },
);

watch(
    () => props.existingDocuments,
    (next) => {
        existingDocumentsState.value = next ?? [];
    },
);

watch(
    () => props.oldestDocuments,
    (next) => {
        oldestDocumentsState.value = next ?? [];
    },
);

function handleStorageFreed(payload: FreeStorageSpaceResponse): void {
    storageQuotaState.value = payload.storageQuota;
    existingDocumentsState.value = payload.existingDocuments;
    oldestDocumentsState.value = payload.oldestDocuments;

    if (payload.deletedIds.length > 0) {
        const deletedSet = new Set(payload.deletedIds);
        attachedDocuments.value = attachedDocuments.value.filter(
            (doc) =>
                !(
                    doc.source === 'history' &&
                    typeof doc.existingDocumentId === 'number' &&
                    deletedSet.has(doc.existingDocumentId)
                ),
        );
    }

    delete validationErrors.value.storage_quota;
    delete validationErrors.value.documents;
}
const healthCenterSearch = ref<string>('');
const branchSearch = ref<string>('');
const specialtySearch = ref<string>('');
const doctorSearch = ref<string>('');
const failedImages = reactive<Record<string, boolean>>({});
const validationErrors = ref<Record<string, string>>({});
const summaryOpen = ref(false);
const inPersonGuidelinesOpen = ref(false);
const inPersonGuidelinesRead = ref(false);
const videoGuidelinesOpen = ref(false);
const videoGuidelinesRead = ref(false);
const laboratoryGuidelinesOpen = ref(false);
const laboratoryGuidelinesRead = ref(false);
const isSubmitting = ref(false);

function handleAcknowledgeInPersonGuidelines(): void {
    inPersonGuidelinesRead.value = true;
}

function handleAcknowledgeVideoGuidelines(): void {
    videoGuidelinesRead.value = true;
}

function handleAcknowledgeLaboratoryGuidelines(): void {
    laboratoryGuidelinesRead.value = true;
}

// Autocomplete state for consultation reason
const autocompleteOpen = ref(false);
const highlightedReasonIndex = ref(-1);
let blurCloseTimer: ReturnType<typeof setTimeout> | null = null;
let availabilityAbort: AbortController | null = null;
let activeTour: Driver | null = null;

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
    rose: 'bg-danger-subtle text-danger-emphasis',
    amber: 'bg-warning-subtle text-warning-emphasis',
    sky: 'bg-info-subtle text-info-emphasis',
    purple: 'bg-primary-subtle text-primary-emphasis',
    teal: 'bg-primary-subtle text-primary-emphasis',
    indigo: 'bg-info-subtle text-info-emphasis',
    pink: 'bg-danger-subtle text-danger-emphasis',
    blue: 'bg-info-subtle text-info-emphasis',
    emerald: 'bg-success-subtle text-success-emphasis',
};

function normalizeSearch(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

const filteredHealthCenters = computed(() => {
    const query = normalizeSearch(healthCenterSearch.value);

    if (query === '') {
        return props.healthCenters;
    }

    return props.healthCenters.filter((center) =>
        normalizeSearch(`${center.name} ${center.subtitle ?? ''}`).includes(
            query,
        ),
    );
});

const selectedHealthCenter = computed(
    () =>
        props.healthCenters.find(
            (c) => c.id === selectedHealthCenterId.value,
        ) ?? null,
);

const availableBranches = computed(() => {
    if (selectedHealthCenterId.value === null) {
        return [];
    }

    return props.branches.filter(
        (b) => b.health_center_id === selectedHealthCenterId.value,
    );
});

const filteredBranches = computed(() => {
    const query = normalizeSearch(branchSearch.value);

    if (query === '') {
        return availableBranches.value;
    }

    return availableBranches.value.filter((branch) =>
        normalizeSearch(`${branch.name} ${branch.subtitle ?? ''}`).includes(
            query,
        ),
    );
});

const selectedBranch = computed(
    () =>
        availableBranches.value.find((b) => b.id === selectedBranchId.value) ??
        null,
);

const availableSpecialties = computed(() => {
    if (
        selectedHealthCenterId.value === null ||
        selectedBranchId.value === null
    ) {
        return [];
    }

    return props.specialties.filter(
        (spec) =>
            spec.ambulatory_ids.includes(selectedBranchId.value!) &&
            props.doctors.some(
                (doc) =>
                    doc.health_center_ids.includes(
                        selectedHealthCenterId.value!,
                    ) &&
                    doc.ambulatory_ids.includes(selectedBranchId.value!) &&
                    doctorOffersSpecialtyAtBranch(
                        doc,
                        selectedBranchId.value!,
                        spec.id,
                    ),
            ),
    );
});

const filteredSpecialties = computed(() => {
    const query = normalizeSearch(specialtySearch.value);

    if (query === '') {
        return availableSpecialties.value;
    }

    return availableSpecialties.value.filter((spec) =>
        normalizeSearch(`${spec.name} ${spec.subtitle ?? ''}`).includes(query),
    );
});

const selectedSpecialty = computed(
    () =>
        availableSpecialties.value.find(
            (s) => s.id === selectedSpecialtyId.value,
        ) ?? null,
);

const availableDoctors = computed(() => {
    if (
        selectedHealthCenterId.value === null ||
        selectedBranchId.value === null ||
        selectedSpecialtyId.value === null
    ) {
        return [];
    }

    return props.doctors.filter(
        (doc) =>
            doc.health_center_ids.includes(selectedHealthCenterId.value!) &&
            doc.ambulatory_ids.includes(selectedBranchId.value!) &&
            doctorOffersSpecialtyAtBranch(
                doc,
                selectedBranchId.value!,
                selectedSpecialtyId.value!,
            ),
    );
});

const filteredDoctors = computed(() => {
    const query = normalizeSearch(doctorSearch.value);

    if (query === '') {
        return availableDoctors.value;
    }

    return availableDoctors.value.filter((doc) =>
        normalizeSearch(`${doc.name} ${doc.subtitle ?? ''}`).includes(query),
    );
});

function normalizeDoctorRating(rating: number | null | undefined): number {
    return Math.min(5, Math.max(0, Number(rating ?? 0) || 0));
}

function formatDoctorRating(rating: number | null | undefined): string {
    return normalizeDoctorRating(rating).toFixed(1);
}

function hasDoctorRating(doc: AppointmentDoctorOption): boolean {
    return (doc.rating_count ?? 0) > 0 || normalizeDoctorRating(doc.rating) > 0;
}

function starFillPercent(
    rating: number | null | undefined,
    position: number,
): number {
    const value = normalizeDoctorRating(rating);

    if (value >= position) {
        return 100;
    }

    if (value <= position - 1) {
        return 0;
    }

    return Math.round((value - (position - 1)) * 100);
}

function doctorRatingAriaLabel(doc: AppointmentDoctorOption): string {
    if (!hasDoctorRating(doc)) {
        return 'Sin calificaciones aún';
    }

    const countSuffix =
        (doc.rating_count ?? 0) > 0
            ? ` (${doc.rating_count} valoraciones)`
            : '';

    return `Calificación ${formatDoctorRating(doc.rating)} de 5 estrellas${countSuffix}`;
}

const selectedDoctor = computed(
    () =>
        availableDoctors.value.find((d) => d.id === selectedDoctorId.value) ??
        null,
);

const hasPreassignedHealthCenter = computed(
    () => !showHealthCenterStep.value && selectedHealthCenter.value !== null,
);

const hasPreassignedBranch = computed(
    () => !showBranchStep.value && selectedBranch.value !== null,
);

const hasPreassignedSpecialty = computed(
    () => !showSpecialtyStep.value && selectedSpecialty.value !== null,
);

const hasPreassignedDoctor = computed(
    () => !showDoctorStep.value && selectedDoctor.value !== null,
);

const preassignedCount = computed(
    () =>
        Number(hasPreassignedHealthCenter.value) +
        Number(hasPreassignedBranch.value) +
        Number(hasPreassignedSpecialty.value) +
        Number(hasPreassignedDoctor.value),
);

const hasPreassignedSummary = computed(() => preassignedCount.value > 0);

const completedRequiredSteps = computed(() => {
    let count = 0;

    if (showHealthCenterStep.value && selectedHealthCenter.value) {
        count += 1;
    }

    if (showBranchStep.value && selectedBranch.value) {
        count += 1;
    }

    if (showSpecialtyStep.value && selectedSpecialty.value) {
        count += 1;
    }

    if (showDoctorStep.value && selectedDoctor.value) {
        count += 1;
    }

    if (selectedDate.value && selectedSlot.value) {
        count += 1;
    }

    if (consultationReason.value.trim().length >= 3) {
        count += 1;
    }

    return count;
});

useRegisterFormProgress(() => ({
    completed: completedRequiredSteps.value,
    total: totalVisibleSteps.value,
    label: 'Avance de nueva cita',
}));

const isFormComplete = computed<boolean>(
    () =>
        selectedHealthCenter.value !== null &&
        selectedBranch.value !== null &&
        selectedSpecialty.value !== null &&
        selectedDoctor.value !== null &&
        selectedDate.value !== '' &&
        selectedSlot.value !== null &&
        consultationReason.value.trim().length >= 3,
);

function isSpecialtyBlocked(specialtyId: number): boolean {
    return Boolean(props.activeSpecialtyBookings?.[specialtyId]);
}

function specialtyActiveInfo(specialtyId: number): {
    bookingId: number;
    code: string;
    appointmentDate: string | null;
    statusLabel: string;
} | null {
    return props.activeSpecialtyBookings?.[specialtyId] ?? null;
}

function switchBeneficiary(userId: number): void {
    if (!props.beneficiary || props.beneficiary.userId === userId) {
        return;
    }

    router.visit(
        newAppointmentIndexRoute(undefined, {
            query: {
                appointment_type: selectedModality.value,
                beneficiary_user_id: userId,
            },
        }).url,
    );
}

const isConfirmDisabled = computed<boolean>(
    () =>
        !props.canCreate ||
        Boolean(props.bookingPenalty?.isPenalized) ||
        isSubmitting.value ||
        !isFormComplete.value,
);

const hasDraftData = computed(
    () =>
        (showHealthCenterStep.value &&
            selectedHealthCenterId.value !== null) ||
        (showBranchStep.value && selectedBranchId.value !== null) ||
        (showSpecialtyStep.value && selectedSpecialtyId.value !== null) ||
        (showDoctorStep.value && selectedDoctorId.value !== null) ||
        selectedDate.value !== '' ||
        selectedSlot.value !== null ||
        consultationReason.value.trim() !== '' ||
        attachedDocuments.value.length > 0,
);

const activeConsultationReasons = computed<string[]>(() => {
    const specialtyReasons = selectedSpecialty.value?.consultation_reasons;

    if (specialtyReasons && specialtyReasons.length > 0) {
        return specialtyReasons;
    }

    return props.consultationReasons;
});

const activeFeaturedReasons = computed<string[]>(() => {
    const specialtyReasons = selectedSpecialty.value?.consultation_reasons;

    if (specialtyReasons && specialtyReasons.length > 0) {
        return specialtyReasons.slice(0, 8);
    }

    return props.featuredReasons;
});

const filteredReasons = computed(() => {
    const query = consultationReason.value.trim().toLowerCase();

    if (query === '') {
        return activeConsultationReasons.value.slice(0, 8);
    }

    return activeConsultationReasons.value.filter((reason) =>
        reason.toLowerCase().includes(query),
    );
});

const summaryPayload = computed<AppointmentSummaryPayload>(() => ({
    appointmentModality: selectedModality.value,
    appointmentModalityLabel: selectedModalityOption.value.label,
    healthCenter: selectedHealthCenter.value,
    branch: selectedBranch.value,
    specialty: selectedSpecialty.value,
    doctor: selectedDoctor.value,
    appointmentDate: selectedDate.value,
    slot: selectedSlot.value,
    consultationReason: consultationReason.value.trim(),
    documents: attachedDocuments.value,
}));

async function fetchDoctorAvailability(month?: string): Promise<void> {
    if (selectedDoctorId.value === null) {
        availability.value = null;

        return;
    }

    if (availabilityAbort) {
        availabilityAbort.abort();
    }

    availabilityAbort = new AbortController();
    availabilityLoading.value = true;

    try {
        const params = new URLSearchParams({
            doctor_id: String(selectedDoctorId.value),
            appointment_modality: selectedModality.value,
        });

        if (selectedSpecialtyId.value !== null) {
            params.set(
                'medical_specialty_id',
                String(selectedSpecialtyId.value),
            );
        }

        if (month) {
            params.set('month', month);
        }

        const response = await fetch(
            `/new-appointment/availability?${params.toString()}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: availabilityAbort.signal,
            },
        );

        if (!response.ok) {
            availability.value = null;

            return;
        }

        const data = (await response.json()) as DoctorAvailabilityResponse;
        availability.value = data;
        activeMonth.value = data.month;

        // Auto-select first available date in the loaded month when none is picked yet
        const monthDates = Object.keys(data.days);

        if (!selectedDate.value || !data.days[selectedDate.value]) {
            selectedDate.value = monthDates[0] ?? '';
            selectedSlot.value = selectedDate.value
                ? (data.days[selectedDate.value]?.[0] ?? null)
                : null;
        } else {
            selectedSlot.value = data.days[selectedDate.value]?.[0] ?? null;
        }
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            availability.value = null;
        }
    } finally {
        availabilityLoading.value = false;
    }
}

watch(
    [selectedDoctorId, selectedModality],
    ([doctorId]) => {
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
        activeMonth.value = props.today.slice(0, 7);

        if (doctorId !== null) {
            void fetchDoctorAvailability();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (blurCloseTimer) {
        clearTimeout(blurCloseTimer);
    }

    if (availabilityAbort) {
        availabilityAbort.abort();
    }

    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
    }
});

function specialtyIcon(iconKey: string): Component {
    return SPECIALTY_ICONS[iconKey] ?? Stethoscope;
}

function specialtyToneClass(tone: string): string {
    return (
        SPECIALTY_TONE_CLASSES[tone] ??
        'bg-primary-subtle text-primary-emphasis'
    );
}

function clearPredefinedReasonIfMissing(nextReasons: string[]): void {
    const current = consultationReason.value.trim().toLowerCase();

    if (current === '') {
        return;
    }

    const wasPredefined = activeConsultationReasons.value.some(
        (reason) => reason.toLowerCase() === current,
    );
    const existsInNext = nextReasons.some(
        (reason) => reason.toLowerCase() === current,
    );

    if (wasPredefined && !existsInNext) {
        consultationReason.value = '';
    }
}

function selectHealthCenter(center: HealthCenterOption): void {
    if (selectedHealthCenterId.value !== center.id) {
        clearPredefinedReasonIfMissing(props.consultationReasons);
        selectedHealthCenterId.value = center.id;
        selectedBranchId.value = null;
        selectedSpecialtyId.value = null;
        selectedDoctorId.value = null;
        branchSearch.value = '';
        specialtySearch.value = '';
        doctorSearch.value = '';
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
    }

    delete validationErrors.value.health_center_id;
}

function selectBranch(branch: BranchOption): void {
    if (selectedBranchId.value !== branch.id) {
        clearPredefinedReasonIfMissing(props.consultationReasons);
        selectedBranchId.value = branch.id;
        selectedSpecialtyId.value = null;
        selectedDoctorId.value = null;
        specialtySearch.value = '';
        doctorSearch.value = '';
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
    }

    delete validationErrors.value.ambulatory_id;
}

function selectSpecialty(spec: AppointmentSpecialtyOption): void {
    const blocked = specialtyActiveInfo(spec.id);

    if (blocked) {
        validationErrors.value.medical_specialty_id = `Ya existe una cita activa en ${spec.name} (${blocked.code}). Finalízala o cancélala antes de agendar otra.`;
        toast.warning('Especialidad con cita activa', {
            description: validationErrors.value.medical_specialty_id,
        });

        return;
    }

    if (selectedSpecialtyId.value !== spec.id) {
        const nextReasons =
            spec.consultation_reasons && spec.consultation_reasons.length > 0
                ? spec.consultation_reasons
                : props.consultationReasons;

        clearPredefinedReasonIfMissing(nextReasons);
        selectedSpecialtyId.value = spec.id;
        selectedDoctorId.value = null;
        doctorSearch.value = '';
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
    }

    delete validationErrors.value.medical_specialty_id;
}

function selectDoctor(doc: AppointmentDoctorOption): void {
    selectedDoctorId.value = doc.id;
    delete validationErrors.value.doctor_id;
}

function handleMonthChange(nextMonth: string): void {
    activeMonth.value = nextMonth;
    selectedDate.value = '';
    selectedSlot.value = null;
    void fetchDoctorAvailability(nextMonth);
}

function handleDateSelect(date: string): void {
    selectedDate.value = date;
    selectedSlot.value = availability.value?.days[date]?.[0] ?? null;
    delete validationErrors.value.appointment_date;
    delete validationErrors.value.appointment_time;
}

function selectReasonOption(reason: string): void {
    consultationReason.value = reason;
    autocompleteOpen.value = false;
    highlightedReasonIndex.value = -1;
    delete validationErrors.value.consultation_reason;
}

function handleReasonInput(): void {
    autocompleteOpen.value = true;
    highlightedReasonIndex.value = -1;
    delete validationErrors.value.consultation_reason;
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
    }, 150);
}

function handleReasonKeydown(event: KeyboardEvent): void {
    if (!autocompleteOpen.value) {
        return;
    }

    if (event.key === 'Escape') {
        autocompleteOpen.value = false;

        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();

        if (filteredReasons.value.length > 0) {
            highlightedReasonIndex.value =
                (highlightedReasonIndex.value + 1) %
                filteredReasons.value.length;
        }

        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();

        if (filteredReasons.value.length > 0) {
            highlightedReasonIndex.value =
                (highlightedReasonIndex.value -
                    1 +
                    filteredReasons.value.length) %
                filteredReasons.value.length;
        }

        return;
    }

    if (event.key === 'Enter' && highlightedReasonIndex.value >= 0) {
        event.preventDefault();
        const reason = filteredReasons.value[highlightedReasonIndex.value];

        if (reason) {
            selectReasonOption(reason);
        }
    }
}

function validateBeforeSummary(): boolean {
    if (props.bookingPenalty?.isPenalized) {
        const until =
            props.bookingPenalty.penaltyUntilFormatted ?? 'próximo mes';
        toast.error('Agendamiento suspendido temporalmente', {
            description: `Este usuario tiene una suspensión activa hasta el ${until} por 3 inasistencias seguidas.`,
        });

        return false;
    }

    const errors: Record<string, string> = {};

    if (!selectedHealthCenter.value) {
        errors.health_center_id = 'Selecciona un centro de salud.';
    }

    if (!selectedBranch.value) {
        errors.ambulatory_id = 'Selecciona una sucursal del centro de salud.';
    }

    if (!selectedSpecialty.value) {
        errors.medical_specialty_id =
            'Selecciona una especialidad disponible en la sucursal.';
    }

    if (!selectedDoctor.value) {
        errors.doctor_id = 'Selecciona un médico disponible.';
    }

    if (!selectedDate.value || !selectedSlot.value) {
        errors.appointment_date =
            'Selecciona una fecha con cupos disponibles en el calendario.';
    }

    if (consultationReason.value.trim().length < 3) {
        errors.consultation_reason =
            'Indica el motivo de consulta (mínimo 3 caracteres).';
    }

    if (attachedDocuments.value.length > 3) {
        errors.documents = 'Puedes adjuntar un máximo de 3 informes PDF.';
    }

    let uploadIndex = 0;

    attachedDocuments.value.forEach((doc) => {
        if (doc.source === 'history') {
            if (!doc.existingDocumentId) {
                errors.existing_document_ids =
                    'Uno de los documentos del historial no es válido.';
            }

            return;
        }

        if (!doc.file) {
            errors[`documents.${uploadIndex}.file`] =
                'Adjunta un archivo PDF válido.';
        } else if (doc.file.size > maxFileSizeBytes.value) {
            errors[`documents.${uploadIndex}.file`] =
                `El archivo PDF no debe superar los ${maxFileSizeMb.value} MB.`;
        }

        if (doc.description.trim().length < 3) {
            errors[`documents.${uploadIndex}.description`] =
                'Ingresa una descripción (mínimo 3 caracteres).';
        }

        if (!doc.documentDate) {
            errors[`documents.${uploadIndex}.document_date`] =
                'Selecciona la fecha del informe.';
        } else if (doc.documentDate > props.today) {
            errors[`documents.${uploadIndex}.document_date`] =
                'La fecha del informe no puede ser futura.';
        }

        uploadIndex += 1;
    });

    const totalNewUploadBytes = attachedDocuments.value.reduce(
        (sum, doc) =>
            doc.source === 'upload' ? sum + Math.max(0, doc.fileSize) : sum,
        0,
    );

    if (
        storageQuotaState.value &&
        totalNewUploadBytes > 0 &&
        storageQuotaState.value.usedBytes + totalNewUploadBytes >
            storageQuotaState.value.quotaBytes
    ) {
        const quotaMessage = `No es posible crear la cita porque los archivos adjuntos superan tu cuota máxima de almacenamiento privado de ${storageQuotaState.value.quotaMb} MB.`;
        errors.storage_quota = quotaMessage;
        errors.documents = quotaMessage;
    }

    validationErrors.value = errors;

    if (Object.keys(errors).length > 0) {
        toast.error('Faltan datos obligatorios', {
            description:
                'Completa todos los pasos requeridos antes de confirmar la cita.',
        });

        const sectionByKey: Record<string, string> = {
            health_center_id: 'step-centro-salud',
            ambulatory_id: 'step-sucursal',
            medical_specialty_id: 'step-especialidad',
            doctor_id: 'step-medico',
            appointment_date: 'step-horario',
            appointment_time: 'step-horario',
            consultation_reason: 'step-motivo',
            documents: 'step-documentos',
            storage_quota: 'step-documentos',
            existing_document_ids: 'step-documentos',
        };
        const firstKey = Object.keys(errors)[0];
        const targetId =
            firstKey.startsWith('documents.') ||
            firstKey.startsWith('existing_document_ids.')
                ? 'step-documentos'
                : sectionByKey[firstKey];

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
    selectedHealthCenterId.value = hasSingleHealthCenter.value
        ? props.healthCenters[0].id
        : null;
    selectedBranchId.value = hasSingleHealthCenterAndSingleBranch.value
        ? singleCenterBranches.value[0].id
        : null;
    selectedSpecialtyId.value = isSingleOptionFlow.value
        ? singleBranchSpecialties.value[0].id
        : null;
    selectedDoctorId.value = isSingleOptionFlow.value
        ? singleSpecialtyDoctors.value[0].id
        : null;
    healthCenterSearch.value = '';
    branchSearch.value = '';
    specialtySearch.value = '';
    doctorSearch.value = '';
    selectedDate.value = '';
    selectedSlot.value = null;
    availability.value = null;
    activeMonth.value = props.today.slice(0, 7);
    consultationReason.value = '';
    attachedDocuments.value = [];
    validationErrors.value = {};

    if (isSingleOptionFlow.value && selectedDoctorId.value !== null) {
        void fetchDoctorAvailability(activeMonth.value);
    }
}

async function startFormTour(): Promise<void> {
    if (typeof window === 'undefined') {
        return;
    }

    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
    }

    const prefersReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    const steps = buildNewAppointmentTourSteps({
        showHealthCenterStep: showHealthCenterStep.value,
        showBranchStep: showBranchStep.value,
        showSpecialtyStep: showSpecialtyStep.value,
        showDoctorStep: showDoctorStep.value,
        hasPreassignedSummary: hasPreassignedSummary.value,
        stepNumbers: stepNumbers.value,
        modality: selectedModality.value,
        modalityLabel: selectedModalityOption.value.label,
        hasDraftData: hasDraftData.value,
        maxFileSizeMb: maxFileSizeMb.value,
    });

    try {
        const { driver } = await import('driver.js');

        activeTour = driver({
            showProgress: true,
            progressText: '{{current}} de {{total}}',
            animate: !prefersReducedMotion,
            smoothScroll: !prefersReducedMotion,
            allowClose: true,
            allowKeyboardControl: true,
            skipMissingElement: true,
            overlayOpacity: 0.52,
            stagePadding: 8,
            stageRadius: 14,
            popoverClass: 'clinic-driver-popover',
            nextBtnText: 'Siguiente →',
            prevBtnText: '← Anterior',
            doneBtnText: 'Finalizar',
            steps,
            onDestroyed: () => {
                activeTour = null;
            },
        });

        activeTour.drive();
    } catch {
        toast.error('No se pudo iniciar el recorrido guiado', {
            description: 'Recarga la página e inténtalo nuevamente.',
        });
    }
}

function confirmAppointment(): void {
    if (
        !selectedHealthCenter.value ||
        !selectedBranch.value ||
        !selectedSpecialty.value ||
        !selectedDoctor.value ||
        !selectedSlot.value
    ) {
        return;
    }

    isSubmitting.value = true;

    const documentsPayload = attachedDocuments.value
        .filter((doc) => doc.source === 'upload')
        .map((doc) => ({
            description: doc.description.trim(),
            document_date: doc.documentDate,
            file: doc.file,
        }));

    const existingDocumentIds = attachedDocuments.value
        .filter(
            (doc): doc is AppointmentDocumentDraft & { existingDocumentId: number } =>
                doc.source === 'history' &&
                typeof doc.existingDocumentId === 'number',
        )
        .map((doc) => doc.existingDocumentId);

    router.post(
        newAppointmentStoreRoute.url(),
        {
            ...(props.beneficiary && !props.beneficiary.isSelf
                ? { beneficiary_user_id: props.beneficiary.userId }
                : {}),
            health_center_id: selectedHealthCenter.value.id,
            ambulatory_id: selectedBranch.value.id,
            medical_specialty_id: selectedSpecialty.value.id,
            doctor_id: selectedDoctor.value.id,
            appointment_slot_id: selectedSlot.value.slot_id,
            appointment_modality: selectedModality.value,
            appointment_date: selectedDate.value,
            appointment_time: selectedSlot.value.value,
            consultation_reason: consultationReason.value.trim(),
            ...(documentsPayload.length > 0
                ? { documents: documentsPayload }
                : {}),
            ...(existingDocumentIds.length > 0
                ? { existing_document_ids: existingDocumentIds }
                : {}),
        },
        {
            forceFormData: documentsPayload.length > 0,
            preserveScroll: false,
            onSuccess: () => {
                summaryOpen.value = false;
                resetWizard();
            },
            onError: (errors) => {
                summaryOpen.value = false;
                validationErrors.value = errors;
                const firstMessage =
                    Object.values(errors)[0] ??
                    'No se pudo agendar la cita. Verifica la disponibilidad.';
                toast.error('No se pudo agendar la cita', {
                    description: firstMessage,
                });

                // Refresh calendar in case slot was taken concurrently
                if (selectedDoctorId.value !== null) {
                    void fetchDoctorAvailability(activeMonth.value);
                }
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="new-appt-page d-flex flex-column flex-grow-1">
        <Head title="Nueva Cita" />

        <div class="new-appt-content d-flex flex-column gap-4">
            <!-- Cabecera alineada al eje del asistente -->
            <div
                class="new-appt-shell d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-3"
            >
            <Heading
                variant="page"
                title="Nueva Cita"
                :description="headingDescription"
            />

            <div
                class="d-flex align-items-center gap-2 flex-shrink-0"
            >
                <button
                    v-if="hasDraftData"
                    id="tour-reset-btn"
                    type="button"
                    class="new-appt-reset-btn clinic-text-sm"
                    aria-label="Limpiar formulario de nueva cita"
                    title="Reiniciar las selecciones del formulario"
                    :disabled="isSubmitting"
                    :aria-disabled="isSubmitting"
                    @click="resetWizard"
                >
                    <RotateCcw
                        :size="15"
                        class="new-appt-reset-icon"
                        aria-hidden="true"
                    />
                    <span>Limpiar formulario</span>
                </button>

                <TooltipProvider :delay-duration="150">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                id="tour-help-btn"
                                type="button"
                                class="new-appt-tour-btn clinic-text-sm"
                                aria-label="¿Qué debo hacer?"
                                :disabled="isSubmitting"
                                :aria-disabled="isSubmitting"
                                @click="startFormTour"
                            >
                                <HelpCircle
                                    :size="16"
                                    class="new-appt-tour-icon"
                                    aria-hidden="true"
                                />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="bottom">
                            ¿Qué debo hacer?
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>
            </div>
        </div>

        <!-- Flujo guiado de 6 pasos -->
        <div
            class="new-appt-shell new-appt-form-flow d-flex flex-column gap-3"
        >
            <!-- Card informativa del Tipo de Cita seleccionado desde Dashboard Pacientes -->
            <section
                id="tour-modality-card"
                aria-label="Tipo de cita seleccionado"
                class="card clinic-glass-surface p-3"
            >
                <div
                    class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3"
                >
                    <div class="d-flex align-items-start gap-3 min-w-0">
                        <div
                            class="modality-summary-icon d-inline-flex align-items-center justify-content-center rounded-3 border flex-shrink-0"
                            :class="selectedModalityIconTone"
                        >
                            <Video
                                v-if="selectedModality === 'video'"
                                :size="20"
                                aria-hidden="true"
                            />
                            <FlaskConical
                                v-else-if="selectedModality === 'laboratory'"
                                :size="20"
                                aria-hidden="true"
                            />
                            <CalendarDays
                                v-else
                                :size="20"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="min-w-0">
                            <div
                                class="clinic-text-xs text-body-secondary fw-semibold text-uppercase mb-1"
                            >
                                Tipo de cita seleccionado
                            </div>
                            <h2
                                class="clinic-text-title fw-semibold text-body mb-1"
                            >
                                {{ selectedModalityOption.label }}
                            </h2>
                            <p class="clinic-text-sm text-body-secondary mb-0">
                                {{ selectedModalityOption.description }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="flex-shrink-0 align-self-start align-self-sm-center"
                    >
                        <span
                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                        >
                            Orden de llegada
                        </span>
                    </div>
                </div>

                <!-- Contexto de paciente beneficiario y alerta de penalización -->
                <div
                    v-if="
                        (beneficiary && !beneficiary.isSelf) ||
                        (eligibleBeneficiaries &&
                            eligibleBeneficiaries.length > 1) ||
                        bookingPenalty?.isPenalized
                    "
                    class="mt-3 pt-3 border-top border-secondary-subtle d-flex flex-column gap-2"
                >
                    <div
                        v-if="
                            (beneficiary && !beneficiary.isSelf) ||
                            (eligibleBeneficiaries &&
                                eligibleBeneficiaries.length > 1)
                        "
                        class="d-flex flex-wrap align-items-center justify-content-between gap-2 rounded-3 clinic-glass-subtle px-3 py-2 border border-secondary-subtle"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <User
                                :size="16"
                                class="text-primary flex-shrink-0"
                                aria-hidden="true"
                            />
                            <div class="clinic-text-xs">
                                <span class="text-body-secondary">
                                    Cita para:
                                </span>
                                <strong class="text-body ms-1">
                                    {{ beneficiary?.fullName }}
                                </strong>
                                <span
                                    v-if="
                                        beneficiary && !beneficiary.isSelf
                                    "
                                    class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle ms-2"
                                >
                                    {{ beneficiary.relationshipLabel }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="
                                eligibleBeneficiaries &&
                                eligibleBeneficiaries.length > 1
                            "
                            class="d-flex align-items-center gap-2"
                        >
                            <label
                                for="new-appointment-beneficiary-select"
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                Cambiar paciente:
                            </label>
                            <select
                                id="new-appointment-beneficiary-select"
                                :value="beneficiary?.userId"
                                class="form-select form-select-sm clinic-text-xs"
                                style="width: auto"
                                @change="
                                    switchBeneficiary(
                                        Number(
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        ),
                                    )
                                "
                            >
                                <option
                                    v-for="option in eligibleBeneficiaries"
                                    :key="option.userId"
                                    :value="option.userId"
                                >
                                    {{ option.fullName }} ({{
                                        option.isSelf
                                            ? 'Titular'
                                            : option.relationshipLabel
                                    }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <div
                        v-if="bookingPenalty?.isPenalized"
                        role="alert"
                        class="alert bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 py-2 px-3 mb-0 d-flex align-items-center gap-2 clinic-text-sm"
                    >
                        <ShieldAlert
                            :size="17"
                            class="flex-shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            Agendamiento bloqueado hasta el
                            <strong>{{
                                bookingPenalty.penaltyUntilFormatted
                            }}</strong>
                            por acumular 3 inasistencias consecutivas.
                        </span>
                    </div>
                </div>

                <!-- Datos preestablecidos automáticamente cuando solo existe una opción disponible -->
                <div
                    v-if="hasPreassignedSummary"
                    id="tour-preassigned-summary"
                    class="mt-3 pt-3 border-top border-secondary-subtle"
                >
                    <div
                        class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                    >
                        <span
                            class="clinic-text-xs fw-semibold text-body-secondary text-uppercase d-inline-flex align-items-center gap-1"
                        >
                            <CheckCircle2
                                :size="14"
                                class="text-success flex-shrink-0"
                                aria-hidden="true"
                            />
                            <span>Datos preestablecidos de tu atención</span>
                        </span>
                        <span
                            class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle clinic-text-xs"
                        >
                            Asignación automática
                        </span>
                    </div>

                    <div
                        class="new-appt-preassigned-grid"
                        :class="{ 'is-single': preassignedCount === 1 }"
                    >
                        <div
                            v-if="
                                hasPreassignedHealthCenter &&
                                selectedHealthCenter
                            "
                            class="new-appt-preassigned-item clinic-glass-subtle"
                        >
                            <span
                                class="new-appt-preassigned-icon bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                                aria-hidden="true"
                            >
                                <Hospital :size="16" />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Centro de Salud
                                </div>
                                <div
                                    class="clinic-text-sm fw-semibold text-body text-truncate"
                                >
                                    {{ selectedHealthCenter.name }}
                                </div>
                                <div
                                    v-if="selectedHealthCenter.subtitle"
                                    class="clinic-text-xs text-body-secondary text-truncate"
                                >
                                    {{ selectedHealthCenter.subtitle }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="hasPreassignedBranch && selectedBranch"
                            class="new-appt-preassigned-item clinic-glass-subtle"
                        >
                            <span
                                class="new-appt-preassigned-icon bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                                aria-hidden="true"
                            >
                                <Building2 :size="16" />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Sucursal
                                </div>
                                <div
                                    class="clinic-text-sm fw-semibold text-body text-truncate"
                                >
                                    {{ selectedBranch.name }}
                                </div>
                                <div
                                    v-if="selectedBranch.subtitle"
                                    class="clinic-text-xs text-body-secondary text-truncate"
                                >
                                    {{ selectedBranch.subtitle }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="hasPreassignedSpecialty && selectedSpecialty"
                            class="new-appt-preassigned-item clinic-glass-subtle"
                        >
                            <span
                                class="new-appt-preassigned-icon border border-secondary-subtle"
                                :class="
                                    specialtyToneClass(selectedSpecialty.tone)
                                "
                                aria-hidden="true"
                            >
                                <component
                                    :is="specialtyIcon(selectedSpecialty.icon)"
                                    :size="16"
                                />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Especialidad
                                </div>
                                <div
                                    class="clinic-text-sm fw-semibold text-body text-truncate"
                                >
                                    {{ selectedSpecialty.name }}
                                </div>
                                <div
                                    v-if="selectedSpecialty.subtitle"
                                    class="clinic-text-xs text-body-secondary text-truncate"
                                >
                                    {{ selectedSpecialty.subtitle }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="hasPreassignedDoctor && selectedDoctor"
                            class="new-appt-preassigned-item clinic-glass-subtle"
                        >
                            <span
                                class="new-appt-preassigned-avatar bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs fw-bold"
                                aria-hidden="true"
                            >
                                {{ selectedDoctor.initials }}
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Médico asignado
                                </div>
                                <div
                                    class="clinic-text-sm fw-semibold text-body text-truncate"
                                >
                                    {{ selectedDoctor.name }}
                                </div>
                                <div
                                    v-if="hasDoctorRating(selectedDoctor)"
                                    class="clinic-text-xs text-body-secondary d-inline-flex align-items-center gap-1 clinic-tabular"
                                >
                                    <Star
                                        :size="12"
                                        class="new-appt-preassigned-star"
                                        aria-hidden="true"
                                    />
                                    <span class="fw-semibold text-body">
                                        {{
                                            formatDoctorRating(
                                                selectedDoctor.rating,
                                            )
                                        }}
                                    </span>
                                    <span
                                        v-if="
                                            (selectedDoctor.rating_count ?? 0) >
                                            0
                                        "
                                    >
                                        ({{ selectedDoctor.rating_count }})
                                    </span>
                                </div>
                                <div
                                    v-else
                                    class="clinic-text-xs text-body-secondary text-truncate"
                                >
                                    {{
                                        selectedSpecialty?.name ??
                                        selectedDoctor.subtitle
                                    }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="clinic-text-xs text-body-secondary mb-0 mt-2">
                        {{
                            isSingleOptionFlow
                                ? 'Estos datos se establecieron automáticamente al ser la única opción disponible. Solo elige tu fecha y motivo de consulta.'
                                : 'Estos datos se asignaron automáticamente al ser la única opción disponible para tu cita.'
                        }}
                    </p>
                </div>

                <!-- Invitación compacta a leer normas generales cuando es Consulta Presencial -->
                <div
                    v-if="selectedModality === 'in_person'"
                    class="mt-3 pt-3 border-top border-secondary-subtle"
                >
                    <div
                        class="rounded-3 border border-primary-subtle bg-primary-subtle p-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3"
                    >
                        <div class="d-flex align-items-start gap-2 min-w-0">
                            <Info
                                :size="18"
                                class="text-primary-emphasis flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="min-w-0">
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2 mb-1"
                                >
                                    <span
                                        class="clinic-text-sm fw-semibold text-primary-emphasis"
                                    >
                                        Antes de solicitar tu consulta
                                        presencial
                                    </span>
                                    <span
                                        v-if="inPersonGuidelinesRead"
                                        class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"
                                    >
                                        Normas leídas
                                    </span>
                                </div>
                                <p
                                    class="clinic-text-xs text-primary-emphasis opacity-75 mb-0"
                                >
                                    Revisa las normas de puntualidad,
                                    documentación, acompañantes y bioseguridad
                                    antes de agendar tu consulta en sede.
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex-shrink-0 align-self-start align-self-sm-center"
                        >
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                @click="inPersonGuidelinesOpen = true"
                            >
                                {{
                                    inPersonGuidelinesRead
                                        ? 'Volver a leer normas'
                                        : 'Leer normas del servicio'
                                }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Invitación compacta a leer normas generales cuando es Videollamada -->
                <div
                    v-else-if="selectedModality === 'video'"
                    class="mt-3 pt-3 border-top border-secondary-subtle"
                >
                    <div
                        class="rounded-3 border border-info-subtle bg-info-subtle p-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3"
                    >
                        <div class="d-flex align-items-start gap-2 min-w-0">
                            <Info
                                :size="18"
                                class="text-info-emphasis flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="min-w-0">
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2 mb-1"
                                >
                                    <span
                                        class="clinic-text-sm fw-semibold text-info-emphasis"
                                    >
                                        Antes de solicitar tu videoconsulta
                                    </span>
                                    <span
                                        v-if="videoGuidelinesRead"
                                        class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"
                                    >
                                        Normas leídas
                                    </span>
                                </div>
                                <p
                                    class="clinic-text-xs text-info-emphasis opacity-75 mb-0"
                                >
                                    Revisa las normas técnicas, de privacidad y
                                    puntualidad recomendadas para tener una
                                    atención virtual satisfactoria.
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex-shrink-0 align-self-start align-self-sm-center"
                        >
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                @click="videoGuidelinesOpen = true"
                            >
                                {{
                                    videoGuidelinesRead
                                        ? 'Volver a leer normas'
                                        : 'Leer normas del servicio'
                                }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Invitación compacta a leer normas generales cuando es Solicitud de Laboratorio -->
                <div
                    v-else-if="selectedModality === 'laboratory'"
                    class="mt-3 pt-3 border-top border-secondary-subtle"
                >
                    <div
                        class="rounded-3 border border-warning-subtle bg-warning-subtle p-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3"
                    >
                        <div class="d-flex align-items-start gap-2 min-w-0">
                            <Info
                                :size="18"
                                class="text-warning-emphasis flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="min-w-0">
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2 mb-1"
                                >
                                    <span
                                        class="clinic-text-sm fw-semibold text-warning-emphasis"
                                    >
                                        Antes de solicitar tu servicio de
                                        laboratorio
                                    </span>
                                    <span
                                        v-if="laboratoryGuidelinesRead"
                                        class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"
                                    >
                                        Normas leídas
                                    </span>
                                </div>
                                <p
                                    class="clinic-text-xs text-warning-emphasis opacity-75 mb-0"
                                >
                                    Revisa las normas de ayuno, orden médica,
                                    manejo de muestras y entrega de resultados
                                    antes de agendar tu solicitud.
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex-shrink-0 align-self-start align-self-sm-center"
                        >
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                @click="laboratoryGuidelinesOpen = true"
                            >
                                {{
                                    laboratoryGuidelinesRead
                                        ? 'Volver a leer normas'
                                        : 'Leer normas del servicio'
                                }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 1: CENTRO DE SALUD (oculto si solo hay 1 centro)           -->
            <!-- =============================================================== -->
            <section
                v-if="showHealthCenterStep"
                id="step-centro-salud"
                class="card clinic-glass-surface new-appt-step-card overflow-hidden"
                :class="{
                    'border-danger': validationErrors.health_center_id,
                }"
            >
                <header
                    class="new-appt-step-header d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
                >
                    <Hospital
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{ stepNumbers.healthCenter }}. Centro de Salud
                    </h2>
                    <div
                        class="ms-auto d-flex align-items-center gap-2 min-w-0"
                    >
                        <span
                            v-if="selectedHealthCenter"
                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle text-truncate new-appt-selected-badge"
                        >
                            {{ selectedHealthCenter.name }}
                        </span>
                        <span
                            class="clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
                        >
                            ({{ stepNumbers.healthCenter }} de
                            {{ totalVisibleSteps }})
                        </span>
                    </div>
                </header>

                <div class="new-appt-step-body d-flex flex-column gap-2">
                    <div
                        class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2"
                    >
                        <p
                            class="clinic-text-sm fw-medium text-body-secondary mb-0"
                        >
                            Selecciona un centro de salud
                            <span class="text-danger">*</span>
                        </p>

                        <div class="new-appt-search-wrap">
                            <Search
                                :size="15"
                                class="new-appt-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="filter-health-center"
                                v-model="healthCenterSearch"
                                type="text"
                                autocomplete="off"
                                :disabled="healthCenters.length === 0"
                                placeholder="Filtrar centro de salud..."
                                aria-label="Filtrar centro de salud"
                                class="form-control form-control-sm clinic-text-sm new-appt-search-input"
                            />
                            <button
                                v-if="healthCenterSearch !== ''"
                                type="button"
                                aria-label="Limpiar filtro de centro de salud"
                                class="new-appt-search-clear"
                                @click="healthCenterSearch = ''"
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <AppointmentHorizontalCarousel
                        v-if="filteredHealthCenters.length > 0"
                        label="Seleccionar centro de salud"
                    >
                        <button
                            v-for="center in filteredHealthCenters"
                            :key="center.id"
                            type="button"
                            role="option"
                            :aria-selected="
                                selectedHealthCenterId === center.id
                            "
                            class="new-appt-option-card new-appt-option-card-wide rounded-3 text-center"
                            :class="{
                                'is-selected':
                                    selectedHealthCenterId === center.id,
                            }"
                            @click="selectHealthCenter(center)"
                        >
                            <span
                                class="new-appt-option-check"
                                :class="{
                                    'is-visible':
                                        selectedHealthCenterId === center.id,
                                }"
                            >
                                <Check :size="12" aria-hidden="true" />
                            </span>

                            <div class="new-appt-option-media bg-body-tertiary">
                                <img
                                    v-if="
                                        center.image &&
                                        !failedImages[`hc-${center.id}`]
                                    "
                                    :src="center.image"
                                    :alt="center.name"
                                    loading="lazy"
                                    class="new-appt-option-img"
                                    @error="
                                        failedImages[`hc-${center.id}`] = true
                                    "
                                />
                                <Hospital
                                    v-else
                                    :size="22"
                                    class="text-primary opacity-75"
                                    aria-hidden="true"
                                />
                            </div>

                            <div class="new-appt-option-copy">
                                <p
                                    class="clinic-text-sm fw-semibold text-body text-truncate mb-0"
                                >
                                    {{ center.name }}
                                </p>
                                <p
                                    class="clinic-text-xs text-body-secondary text-truncate mb-0"
                                >
                                    {{ center.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <div
                        v-else-if="healthCenters.length > 0"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary d-flex flex-wrap align-items-center justify-content-center gap-2"
                    >
                        <span>
                            No se encontraron centros de salud para «{{
                                healthCenterSearch
                            }}».
                        </span>
                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 clinic-text-sm fw-semibold text-decoration-none"
                            @click="healthCenterSearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        No hay centros de salud activos registrados en el
                        sistema.
                    </div>

                    <p
                        v-if="validationErrors.health_center_id"
                        class="clinic-text-sm text-danger d-flex align-items-center gap-2 mb-0"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ validationErrors.health_center_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 2: SUCURSAL (oculto si solo hay 1 centro y 1 sucursal)     -->
            <!-- =============================================================== -->
            <section
                v-if="showBranchStep"
                id="step-sucursal"
                class="card clinic-glass-surface new-appt-step-card overflow-hidden"
                :class="{
                    'border-danger': validationErrors.ambulatory_id,
                }"
            >
                <header
                    class="new-appt-step-header d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
                >
                    <Building2
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{ stepNumbers.branch }}. Sucursal
                    </h2>
                    <div
                        class="ms-auto d-flex align-items-center gap-2 min-w-0"
                    >
                        <span
                            v-if="selectedBranch"
                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle text-truncate new-appt-selected-badge"
                        >
                            {{ selectedBranch.name }}
                        </span>
                        <span
                            class="clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
                        >
                            ({{ stepNumbers.branch }} de
                            {{ totalVisibleSteps }})
                        </span>
                    </div>
                </header>

                <div class="new-appt-step-body d-flex flex-column gap-2">
                    <div
                        class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2"
                    >
                        <p
                            class="clinic-text-sm fw-medium text-body-secondary mb-0"
                        >
                            Selecciona una sucursal
                            <span class="text-danger">*</span>
                        </p>

                        <div class="new-appt-search-wrap">
                            <Search
                                :size="15"
                                class="new-appt-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="filter-branch"
                                v-model="branchSearch"
                                type="text"
                                autocomplete="off"
                                :disabled="
                                    selectedHealthCenterId === null ||
                                    availableBranches.length === 0
                                "
                                placeholder="Filtrar sucursal..."
                                aria-label="Filtrar sucursal"
                                class="form-control form-control-sm clinic-text-sm new-appt-search-input"
                            />
                            <button
                                v-if="branchSearch !== ''"
                                type="button"
                                aria-label="Limpiar filtro de sucursal"
                                class="new-appt-search-clear"
                                @click="branchSearch = ''"
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="selectedHealthCenterId === null"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        Selecciona primero un
                        <strong class="text-body">Centro de Salud</strong> para
                        ver sus sucursales disponibles.
                    </div>

                    <AppointmentHorizontalCarousel
                        v-else-if="filteredBranches.length > 0"
                        label="Seleccionar sucursal"
                    >
                        <button
                            v-for="branch in filteredBranches"
                            :key="branch.id"
                            type="button"
                            role="option"
                            :aria-selected="selectedBranchId === branch.id"
                            class="new-appt-option-card new-appt-option-card-wide rounded-3 text-center"
                            :class="{
                                'is-selected': selectedBranchId === branch.id,
                            }"
                            @click="selectBranch(branch)"
                        >
                            <span
                                class="new-appt-option-check"
                                :class="{
                                    'is-visible':
                                        selectedBranchId === branch.id,
                                }"
                            >
                                <Check :size="12" aria-hidden="true" />
                            </span>

                            <div class="new-appt-option-media bg-body-tertiary">
                                <img
                                    v-if="
                                        branch.image &&
                                        !failedImages[`br-${branch.id}`]
                                    "
                                    :src="branch.image"
                                    :alt="branch.name"
                                    loading="lazy"
                                    class="new-appt-option-img"
                                    @error="
                                        failedImages[`br-${branch.id}`] = true
                                    "
                                />
                                <Building2
                                    v-else
                                    :size="22"
                                    class="text-body-secondary opacity-75"
                                    aria-hidden="true"
                                />
                            </div>

                            <div class="new-appt-option-copy">
                                <p
                                    class="clinic-text-sm fw-semibold text-body text-truncate mb-0"
                                >
                                    {{ branch.name }}
                                </p>
                                <p
                                    class="clinic-text-xs text-body-secondary text-truncate mb-0"
                                >
                                    {{ branch.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <div
                        v-else-if="availableBranches.length > 0"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary d-flex flex-wrap align-items-center justify-content-center gap-2"
                    >
                        <span>
                            No se encontraron sucursales para «{{
                                branchSearch
                            }}».
                        </span>
                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 clinic-text-sm fw-semibold text-decoration-none"
                            @click="branchSearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        Este centro de salud aún no tiene sucursales activas
                        vinculadas.
                    </div>

                    <p
                        v-if="validationErrors.ambulatory_id"
                        class="clinic-text-sm text-danger d-flex align-items-center gap-2 mb-0"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ validationErrors.ambulatory_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 3: ESPECIALIDAD (propia de la Sucursal seleccionada)       -->
            <!-- =============================================================== -->
            <section
                v-if="showSpecialtyStep"
                id="step-especialidad"
                class="card clinic-glass-surface new-appt-step-card overflow-hidden"
                :class="{
                    'border-danger': validationErrors.medical_specialty_id,
                }"
            >
                <header
                    class="new-appt-step-header d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
                >
                    <Activity
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{ stepNumbers.specialty }}. Especialidad
                    </h2>
                    <div
                        class="ms-auto d-flex align-items-center gap-2 min-w-0"
                    >
                        <span
                            v-if="selectedSpecialty"
                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle text-truncate new-appt-selected-badge"
                        >
                            {{ selectedSpecialty.name }}
                        </span>
                        <span
                            class="clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
                        >
                            ({{ stepNumbers.specialty }} de
                            {{ totalVisibleSteps }})
                        </span>
                    </div>
                </header>

                <div class="new-appt-step-body d-flex flex-column gap-2">
                    <div
                        class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2"
                    >
                        <p
                            class="clinic-text-sm fw-medium text-body-secondary mb-0"
                        >
                            Selecciona una especialidad de esta sucursal
                            <span class="text-danger">*</span>
                        </p>

                        <div class="new-appt-search-wrap">
                            <Search
                                :size="15"
                                class="new-appt-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="filter-specialty"
                                v-model="specialtySearch"
                                type="text"
                                autocomplete="off"
                                :disabled="
                                    selectedBranchId === null ||
                                    availableSpecialties.length === 0
                                "
                                placeholder="Filtrar especialidad..."
                                aria-label="Filtrar especialidad"
                                class="form-control form-control-sm clinic-text-sm new-appt-search-input"
                            />
                            <button
                                v-if="specialtySearch !== ''"
                                type="button"
                                aria-label="Limpiar filtro de especialidad"
                                class="new-appt-search-clear"
                                @click="specialtySearch = ''"
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="selectedBranchId === null"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        Selecciona primero una
                        <strong class="text-body">Sucursal</strong> para ver sus
                        especialidades disponibles.
                    </div>

                    <AppointmentHorizontalCarousel
                        v-else-if="filteredSpecialties.length > 0"
                        label="Seleccionar especialidad médica"
                    >
                        <button
                            v-for="spec in filteredSpecialties"
                            :key="spec.id"
                            type="button"
                            role="option"
                            :disabled="isSpecialtyBlocked(spec.id)"
                            :aria-selected="selectedSpecialtyId === spec.id"
                            class="new-appt-option-card new-appt-option-card-specialty rounded-3 text-center"
                            :class="{
                                'is-selected': selectedSpecialtyId === spec.id,
                                'opacity-50': isSpecialtyBlocked(spec.id),
                            }"
                            :title="
                                specialtyActiveInfo(spec.id)
                                    ? `Ya existe una cita activa (${specialtyActiveInfo(spec.id)?.code})`
                                    : undefined
                            "
                            @click="selectSpecialty(spec)"
                        >
                            <span
                                class="new-appt-option-check"
                                :class="{
                                    'is-visible':
                                        selectedSpecialtyId === spec.id,
                                }"
                            >
                                <Check :size="12" aria-hidden="true" />
                            </span>

                            <div
                                class="new-appt-option-media new-appt-option-media-specialty border-bottom border-secondary-subtle"
                                :class="specialtyToneClass(spec.tone)"
                            >
                                <component
                                    :is="specialtyIcon(spec.icon)"
                                    :size="22"
                                    aria-hidden="true"
                                />
                            </div>

                            <div class="new-appt-option-copy">
                                <p
                                    class="clinic-text-sm fw-semibold text-body text-truncate mb-0"
                                >
                                    {{ spec.name }}
                                </p>
                                <p
                                    class="clinic-text-xs text-body-secondary text-truncate mb-0"
                                >
                                    {{
                                        specialtyActiveInfo(spec.id)
                                            ? `Cita activa · ${specialtyActiveInfo(spec.id)?.code}`
                                            : spec.subtitle
                                    }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <div
                        v-else-if="availableSpecialties.length > 0"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary d-flex flex-wrap align-items-center justify-content-center gap-2"
                    >
                        <span>
                            No se encontraron especialidades para «{{
                                specialtySearch
                            }}».
                        </span>
                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 clinic-text-sm fw-semibold text-decoration-none"
                            @click="specialtySearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        No hay especialidades con médicos y agendas disponibles
                        para este tipo de cita en esta sucursal.
                    </div>

                    <p
                        v-if="validationErrors.medical_specialty_id"
                        class="clinic-text-sm text-danger d-flex align-items-center gap-2 mb-0"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ validationErrors.medical_specialty_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 4: MÉDICO (asociado a Especialidad + Sucursal + Centro)    -->
            <!-- =============================================================== -->
            <section
                v-if="showDoctorStep"
                id="step-medico"
                class="card clinic-glass-surface new-appt-step-card overflow-hidden"
                :class="{
                    'border-danger': validationErrors.doctor_id,
                }"
            >
                <header
                    class="new-appt-step-header d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
                >
                    <Users
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{ stepNumbers.doctor }}. Médico
                    </h2>
                    <div
                        class="ms-auto d-flex align-items-center gap-2 min-w-0"
                    >
                        <span
                            v-if="selectedDoctor"
                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle text-truncate new-appt-selected-badge"
                        >
                            {{ selectedDoctor.name }}
                        </span>
                        <span
                            class="clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
                        >
                            ({{ stepNumbers.doctor }} de
                            {{ totalVisibleSteps }})
                        </span>
                    </div>
                </header>

                <div class="new-appt-step-body d-flex flex-column gap-2">
                    <div
                        class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2"
                    >
                        <p
                            class="clinic-text-sm fw-medium text-body-secondary mb-0"
                        >
                            Selecciona un médico disponible
                            <span class="text-danger">*</span>
                        </p>

                        <div class="new-appt-search-wrap">
                            <Search
                                :size="15"
                                class="new-appt-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="filter-doctor"
                                v-model="doctorSearch"
                                type="text"
                                autocomplete="off"
                                :disabled="
                                    selectedSpecialtyId === null ||
                                    availableDoctors.length === 0
                                "
                                placeholder="Filtrar médico..."
                                aria-label="Filtrar médico"
                                class="form-control form-control-sm clinic-text-sm new-appt-search-input"
                            />
                            <button
                                v-if="doctorSearch !== ''"
                                type="button"
                                aria-label="Limpiar filtro de médico"
                                class="new-appt-search-clear"
                                @click="doctorSearch = ''"
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="selectedSpecialtyId === null"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        Selecciona primero una
                        <strong class="text-body">Especialidad</strong> para ver
                        los médicos disponibles en esta sucursal.
                    </div>

                    <div
                        v-else-if="filteredDoctors.length > 0"
                        role="listbox"
                        aria-label="Seleccionar médico"
                        class="new-appt-doctor-grid"
                    >
                        <button
                            v-for="doc in filteredDoctors"
                            :key="doc.id"
                            type="button"
                            role="option"
                            :aria-selected="selectedDoctorId === doc.id"
                            class="new-appt-option-card w-100 rounded-3 text-center"
                            :class="{
                                'is-selected': selectedDoctorId === doc.id,
                            }"
                            @click="selectDoctor(doc)"
                        >
                            <span
                                class="new-appt-option-check"
                                :class="{
                                    'is-visible': selectedDoctorId === doc.id,
                                }"
                            >
                                <Check :size="12" aria-hidden="true" />
                            </span>

                            <div
                                class="new-appt-option-media new-appt-option-media-doctor bg-body-tertiary"
                            >
                                <span
                                    class="new-appt-doctor-initials rounded-circle bg-primary-subtle text-primary-emphasis clinic-text-sm fw-bold"
                                >
                                    {{ doc.initials }}
                                </span>
                            </div>

                            <div class="new-appt-option-copy">
                                <p
                                    class="clinic-text-sm fw-semibold text-body text-truncate mb-0"
                                >
                                    {{ doc.name }}
                                </p>
                                <p
                                    class="clinic-text-xs text-body-secondary text-truncate mb-0"
                                >
                                    {{
                                        selectedSpecialty?.name ?? doc.subtitle
                                    }}
                                </p>
                                <div
                                    class="new-appt-doctor-rating d-flex align-items-center justify-content-center gap-1 mt-1"
                                    :aria-label="doctorRatingAriaLabel(doc)"
                                >
                                    <span
                                        class="new-appt-rating-stars d-inline-flex align-items-center"
                                        aria-hidden="true"
                                    >
                                        <span
                                            v-for="starPos in 5"
                                            :key="starPos"
                                            class="new-appt-rating-star"
                                        >
                                            <Star
                                                :size="13"
                                                class="new-appt-rating-star-empty"
                                            />
                                            <span
                                                class="new-appt-rating-star-fill"
                                                :style="{
                                                    width: `${starFillPercent(doc.rating, starPos)}%`,
                                                }"
                                            >
                                                <Star
                                                    :size="13"
                                                    class="new-appt-rating-star-filled"
                                                />
                                            </span>
                                        </span>
                                    </span>
                                    <template v-if="hasDoctorRating(doc)">
                                        <span
                                            class="clinic-text-xs fw-semibold text-body clinic-tabular"
                                        >
                                            {{ formatDoctorRating(doc.rating) }}
                                        </span>
                                        <span
                                            v-if="(doc.rating_count ?? 0) > 0"
                                            class="clinic-text-xs text-body-secondary clinic-tabular"
                                        >
                                            ({{ doc.rating_count }})
                                        </span>
                                    </template>
                                    <span
                                        v-else
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        Sin calificar
                                    </span>
                                </div>
                            </div>
                        </button>
                    </div>

                    <div
                        v-else-if="availableDoctors.length > 0"
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary d-flex flex-wrap align-items-center justify-content-center gap-2"
                    >
                        <span>
                            No se encontraron médicos para «{{ doctorSearch }}».
                        </span>
                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 clinic-text-sm fw-semibold text-decoration-none"
                            @click="doctorSearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-3 bg-body-tertiary px-3 py-2 text-center clinic-text-sm text-body-secondary"
                    >
                        No hay médicos con agenda activa y días disponibles para
                        esta especialidad en la sucursal seleccionada.
                    </div>

                    <p
                        v-if="validationErrors.doctor_id"
                        class="clinic-text-sm text-danger d-flex align-items-center gap-2 mb-0"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ validationErrors.doctor_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 5: FECHA DE LA CITA (Días con cupos según agenda médica)   -->
            <!-- =============================================================== -->
            <section
                id="step-horario"
                class="card clinic-glass-surface new-appt-step-card overflow-hidden"
                :class="{
                    'border-danger':
                        validationErrors.appointment_date ||
                        validationErrors.appointment_time,
                }"
            >
                <header
                    class="new-appt-step-header d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
                >
                    <CalendarDays
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{ stepNumbers.date }}. Fecha de la Cita
                    </h2>
                    <span
                        class="ms-auto clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
                    >
                        ({{ stepNumbers.date }} de {{ totalVisibleSteps }})
                    </span>
                </header>

                <div class="new-appt-step-body d-flex flex-column gap-2">
                    <div
                        v-if="selectedDoctorId === null"
                        class="rounded-3 bg-body-tertiary px-3 py-3 text-center clinic-text-sm text-body-secondary"
                    >
                        Selecciona primero un
                        <strong class="text-body">Médico</strong> para cargar su
                        calendario de días con cupos disponibles.
                    </div>

                    <DoctorAvailabilityCalendar
                        v-else
                        :availability="availability"
                        :loading="availabilityLoading"
                        :active-month="activeMonth"
                        :selected-date="selectedDate"
                        :selected-slot="selectedSlot"
                        :today="today"
                        @change-month="handleMonthChange"
                        @select-date="handleDateSelect"
                    />

                    <p
                        v-if="
                            validationErrors.appointment_date ||
                            validationErrors.appointment_time
                        "
                        class="clinic-text-sm text-danger d-flex align-items-center gap-2 mb-0"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>
                            {{
                                validationErrors.appointment_date ||
                                validationErrors.appointment_time
                            }}
                        </span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 6: MOTIVO DE CONSULTA (Sugerencias frecuentes + libre)     -->
            <!-- =============================================================== -->
            <section
                id="step-motivo"
                class="card clinic-glass-surface new-appt-step-card"
                :class="{
                    'border-danger': validationErrors.consultation_reason,
                }"
            >
                <header
                    class="new-appt-step-header rounded-top-4 d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
                >
                    <FileText
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        {{ stepNumbers.reason }}. Motivo de Consulta
                    </h2>
                    <span
                        class="ms-auto clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
                    >
                        ({{ stepNumbers.reason }} de {{ totalVisibleSteps }})
                    </span>
                </header>

                <div class="new-appt-step-body d-flex flex-column gap-3">
                    <!-- Sugerencias frecuentes clicables (dinámicas por especialidad) -->
                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <p
                                v-if="selectedSpecialty"
                                class="clinic-text-sm fw-medium text-body-secondary mb-0"
                            >
                                Sugerencias frecuentes para
                            </p>
                            <span
                                v-if="selectedSpecialty"
                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs"
                            >
                                {{ selectedSpecialty.name }}
                            </span>
                            <p
                                v-else
                                class="clinic-text-sm fw-medium text-body-secondary mb-0"
                            >
                                Sugerencias más frecuentes (elige una
                                especialidad en el paso
                                {{ stepNumbers.specialty }} para ver motivos
                                específicos)
                            </p>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                v-for="reason in activeFeaturedReasons"
                                :key="reason"
                                type="button"
                                class="btn btn-sm rounded-pill clinic-text-sm"
                                :class="
                                    consultationReason.trim().toLowerCase() ===
                                    reason.toLowerCase()
                                        ? 'btn-primary'
                                        : 'btn-outline-secondary'
                                "
                                @click="selectReasonOption(reason)"
                            >
                                {{ reason }}
                            </button>
                        </div>
                    </div>

                    <!-- Campo personalizado con autocompletado -->
                    <div class="d-flex flex-column gap-1">
                        <label
                            for="new-appointment-reason"
                            class="form-label clinic-text-sm fw-semibold text-body mb-0"
                        >
                            O escribe un motivo personalizado
                            <span class="text-danger">*</span>
                        </label>

                        <div class="position-relative">
                            <input
                                id="new-appointment-reason"
                                v-model="consultationReason"
                                name="consultation_reason"
                                type="text"
                                autocomplete="off"
                                placeholder="Describe brevemente el motivo de tu consulta..."
                                class="form-control clinic-text-base"
                                @input="handleReasonInput"
                                @focus="handleReasonFocus"
                                @blur="handleReasonBlur"
                                @keydown="handleReasonKeydown"
                            />

                            <div
                                v-if="autocompleteOpen"
                                role="listbox"
                                aria-label="Sugerencias de motivo de consulta"
                                class="new-appt-autocomplete rounded-3 border border-secondary-subtle bg-body py-1"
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
                                        class="new-appt-autocomplete-item w-100 d-flex align-items-center gap-2 px-3 py-2 text-start clinic-text-sm"
                                        :class="{
                                            'is-highlighted':
                                                idx === highlightedReasonIndex,
                                        }"
                                        @mousedown.prevent="
                                            selectReasonOption(reason)
                                        "
                                    >
                                        <Search
                                            :size="14"
                                            class="text-body-secondary flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{ reason }}</span>
                                    </button>
                                </template>
                                <div
                                    v-else
                                    class="d-flex align-items-center gap-2 px-3 py-2 clinic-text-sm text-body-secondary"
                                >
                                    <AlertCircle
                                        :size="15"
                                        class="flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        Motivo personalizado listo para
                                        registrar.
                                    </span>
                                </div>
                            </div>
                        </div>

                        <p
                            v-if="validationErrors.consultation_reason"
                            class="clinic-text-sm text-danger d-flex align-items-center gap-2 mb-0"
                        >
                            <AlertCircle :size="15" aria-hidden="true" />
                            <span>{{
                                validationErrors.consultation_reason
                            }}</span>
                        </p>
                    </div>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- SECCIÓN OPCIONAL: INFORMES PDF ADJUNTOS                         -->
            <!-- =============================================================== -->
            <AppointmentDocumentsSection
                v-model="attachedDocuments"
                :existing-documents="existingDocumentsState"
                :today="today"
                :validation-errors="validationErrors"
                :disabled="isSubmitting"
                :max-file-size-mb="maxFileSizeMb"
                :storage-quota="storageQuotaState"
                :can-free-storage-space="Boolean(canFreeStorageSpace)"
                :oldest-documents="oldestDocumentsState"
                :free-storage-space-url="freeStorageSpaceUrl ?? null"
                :beneficiary-user-id="beneficiary?.userId ?? null"
                @clear-error="delete validationErrors[$event]"
                @storage-freed="handleStorageFreed"
            />
            </div>
        </div>

        <!-- =============================================================== -->
        <!-- ACCIÓN FINAL FIJA INFERIOR: CONFIRMAR CITA                      -->
        <!-- =============================================================== -->
        <div
            class="new-appt-sticky-footer"
            role="region"
            aria-label="Confirmación de cita"
        >
            <div class="new-appt-shell">
                <button
                    id="tour-confirm-btn"
                    type="button"
                    class="btn btn-primary btn-lg w-100 d-inline-flex align-items-center justify-content-center gap-2 clinic-text-base fw-semibold new-appt-confirm-btn"
                    :disabled="isConfirmDisabled"
                    :aria-disabled="isConfirmDisabled"
                    :title="
                        !isFormComplete
                            ? 'Completa todos los campos obligatorios para confirmar la cita'
                            : undefined
                    "
                    @click="openSummary"
                >
                    <Check :size="18" aria-hidden="true" />
                    <span>Confirmar Cita</span>
                </button>
            </div>
        </div>

        <!-- Modal de resumen completo antes de confirmar definitivamente -->
        <AppointmentSummaryDialog
            v-model:open="summaryOpen"
            :summary="summaryPayload"
            :submitting="isSubmitting"
            :can-create="canCreate"
            @confirm="confirmAppointment"
        />

        <!-- Modal con normas generales recomendadas para consultas presenciales -->
        <InPersonConsultationGuidelinesDialog
            v-if="selectedModality === 'in_person'"
            v-model:open="inPersonGuidelinesOpen"
            :acknowledged="inPersonGuidelinesRead"
            @acknowledge="handleAcknowledgeInPersonGuidelines"
        />

        <!-- Modal con normas generales recomendadas para videoconsultas -->
        <VideoConsultationGuidelinesDialog
            v-if="selectedModality === 'video'"
            v-model:open="videoGuidelinesOpen"
            :acknowledged="videoGuidelinesRead"
            @acknowledge="handleAcknowledgeVideoGuidelines"
        />

        <!-- Modal con normas generales recomendadas para solicitudes de laboratorio -->
        <LaboratoryGuidelinesDialog
            v-if="selectedModality === 'laboratory'"
            v-model:open="laboratoryGuidelinesOpen"
            :acknowledged="laboratoryGuidelinesRead"
            @acknowledge="handleAcknowledgeLaboratoryGuidelines"
        />
    </div>
</template>

<style scoped>
.new-appt-page {
    min-height: calc(100dvh - var(--clinic-header-height, 3.5rem));
}

.new-appt-content {
    flex: 1 0 auto;
    padding: 1.5rem 1rem 0;
}

@media (min-width: 576px) {
    .new-appt-content {
        padding: 1.5rem 1.5rem 0;
    }
}

.new-appt-shell {
    width: 100%;
    max-width: 920px;
    margin-inline: auto;
}

.new-appt-form-flow {
    padding-bottom: 7.5rem;
}

.new-appt-step-card {
    scroll-margin-top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
    scroll-margin-bottom: 6.5rem;
}

.new-appt-sticky-footer {
    position: sticky;
    bottom: 0;
    z-index: 1015;
    margin-top: auto;
    width: 100%;
    padding: 0.85rem 1rem max(0.85rem, env(safe-area-inset-bottom));
    border-top: 1px solid var(--clinic-glass-shell-border);
    background-color: var(--clinic-glass-shell-bg);
    backdrop-filter: blur(16px) saturate(140%);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    box-shadow: 0 -6px 24px rgba(var(--bs-body-color-rgb), 0.06);
}

@media (min-width: 576px) {
    .new-appt-sticky-footer {
        padding: 0.85rem 1.5rem max(0.85rem, env(safe-area-inset-bottom));
    }
}

@media (prefers-reduced-transparency: reduce) {
    .new-appt-sticky-footer {
        background-color: var(--clinic-surface);
        border-top-color: var(--bs-border-color);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@supports not (
    (backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))
) {
    .new-appt-sticky-footer {
        background-color: var(--clinic-surface);
        border-top-color: var(--bs-border-color);
    }
}

.modality-summary-icon {
    width: 2.75rem;
    height: 2.75rem;
}

.new-appt-preassigned-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.625rem;
}

@media (min-width: 576px) {
    .new-appt-preassigned-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .new-appt-preassigned-grid.is-single {
        grid-template-columns: minmax(0, 1fr);
    }
}

.new-appt-preassigned-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    padding: 0.65rem 0.8rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--clinic-glass-surface-border);
}

.new-appt-preassigned-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius);
}

.new-appt-preassigned-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    border-radius: 9999px;
}

.new-appt-preassigned-star {
    color: var(--bs-warning);
    fill: var(--bs-warning);
    flex-shrink: 0;
}

.new-appt-step-header {
    padding: 0.625rem 1rem;
    background-color: transparent;
}

.new-appt-step-body {
    padding: 0.85rem 1rem;
}

.new-appt-selected-badge {
    max-width: 12rem;
}

.new-appt-search-wrap {
    position: relative;
    width: 100%;
}

@media (min-width: 576px) {
    .new-appt-search-wrap {
        max-width: 17.5rem;
    }
}

.new-appt-search-icon {
    position: absolute;
    top: 50%;
    left: 0.65rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.new-appt-search-input {
    padding-left: 2rem;
    padding-right: 2rem;
}

.new-appt-search-clear {
    position: absolute;
    top: 50%;
    right: 0.45rem;
    transform: translateY(-50%);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.375rem;
    height: 1.375rem;
    padding: 0;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
}

.new-appt-search-clear:hover {
    color: var(--bs-body-color);
}

.new-appt-option-card {
    position: relative;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    overflow: hidden;
    padding: 0;
    border: 2px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
    scroll-snap-align: start;
    cursor: pointer;
    transition:
        transform var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        box-shadow var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.new-appt-option-card-wide {
    width: 172px;
}

.new-appt-option-card-specialty {
    width: 158px;
}

.new-appt-option-card:hover {
    transform: translateY(-2px);
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    background-color: var(--bs-body-bg);
}

.new-appt-option-card.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    box-shadow: var(--bs-box-shadow-sm);
}

.new-appt-option-card:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.new-appt-option-check {
    position: absolute;
    top: 0.4rem;
    right: 0.4rem;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.25rem;
    height: 1.25rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    color: var(--bs-white);
    opacity: 0;
    transform: scale(0.5);
    transition:
        opacity var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.new-appt-option-check.is-visible {
    opacity: 1;
    transform: scale(1);
}

.new-appt-option-media {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 58px;
    overflow: hidden;
}

.new-appt-option-media-specialty {
    height: 54px;
}

.new-appt-option-media-doctor {
    height: 60px;
}

.new-appt-option-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.new-appt-option-copy {
    width: 100%;
    padding: 0.5rem 0.625rem;
}

.new-appt-doctor-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.625rem;
}

@media (min-width: 576px) {
    .new-appt-doctor-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (min-width: 768px) {
    .new-appt-doctor-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

.new-appt-doctor-initials {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
}

.new-appt-doctor-rating {
    line-height: 1.2;
}

.new-appt-rating-stars {
    gap: 0.1rem;
}

.new-appt-rating-star {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 13px;
    height: 13px;
    flex-shrink: 0;
}

.new-appt-rating-star-empty {
    color: var(--bs-border-color);
    fill: none;
}

.new-appt-rating-star-fill {
    position: absolute;
    inset: 0 auto 0 0;
    display: inline-flex;
    align-items: center;
    overflow: hidden;
}

.new-appt-rating-star-filled {
    color: var(--bs-warning);
    fill: var(--bs-warning);
    flex-shrink: 0;
}

.new-appt-autocomplete {
    position: absolute;
    top: calc(100% + 0.35rem);
    left: 0;
    right: 0;
    z-index: 30;
    max-height: 14rem;
    overflow-y: auto;
    box-shadow: var(--bs-box-shadow-lg);
}

.new-appt-autocomplete-item {
    border: 0;
    background: transparent;
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.new-appt-autocomplete-item:hover,
.new-appt-autocomplete-item.is-highlighted {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.new-appt-reset-btn,
.new-appt-tour-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.35rem;
    padding: 0.475rem 0.95rem;
    border-radius: 9999px;
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-secondary-color);
    font-weight: 500;
    line-height: 1.25;
    white-space: nowrap;
    box-shadow: var(--clinic-shadow-2xs);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        box-shadow var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.new-appt-tour-btn {
    min-width: 2.35rem;
    padding: 0.475rem;
}

.new-appt-reset-btn:hover:not(:disabled) {
    border-color: var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    box-shadow: var(--clinic-shadow-xs);
}

.new-appt-tour-btn:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-xs);
}

.new-appt-reset-btn:focus-visible,
.new-appt-tour-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.new-appt-reset-btn:active:not(:disabled),
.new-appt-tour-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.new-appt-reset-btn:disabled,
.new-appt-reset-btn[aria-disabled='true'],
.new-appt-tour-btn:disabled,
.new-appt-tour-btn[aria-disabled='true'] {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    box-shadow: none;
}

.new-appt-reset-icon,
.new-appt-tour-icon {
    flex-shrink: 0;
    transition: transform 200ms
        var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.new-appt-reset-btn:hover:not(:disabled) .new-appt-reset-icon {
    transform: rotate(-45deg);
}

.new-appt-tour-btn:hover:not(:disabled) .new-appt-tour-icon {
    transform: scale(1.08);
}

.new-appt-confirm-btn:disabled,
.new-appt-confirm-btn[aria-disabled='true'] {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    cursor: not-allowed;
}

@media (prefers-reduced-motion: reduce) {
    .new-appt-option-card,
    .new-appt-option-check,
    .new-appt-autocomplete-item,
    .new-appt-reset-btn,
    .new-appt-tour-btn,
    .new-appt-reset-icon,
    .new-appt-tour-icon {
        transition: none;
    }

    .new-appt-option-card:hover,
    .new-appt-reset-btn:active:not(:disabled),
    .new-appt-tour-btn:active:not(:disabled),
    .new-appt-reset-btn:hover:not(:disabled) .new-appt-reset-icon,
    .new-appt-tour-btn:hover:not(:disabled) .new-appt-tour-icon {
        transform: none;
    }
}
</style>
