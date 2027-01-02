<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    Calendar,
    CalendarCheck2,
    CalendarDays,
    Check,
    CheckCircle2,
    Clock,
    Copy,
    ExternalLink,
    FileText,
    FlaskConical,
    HeartHandshake,
    HeartPulse,
    HelpCircle,
    History,
    Mic,
    RefreshCw,
    Shield,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    Star,
    Stethoscope,
    Tag,
    User,
    UserPlus,
    Users,
    Video,
} from '@lucide/vue';
import type { Driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import PatientAppointmentCard from '@/components/patient_dashboard/PatientAppointmentCard.vue';
import PatientPromotionCard from '@/components/patient_dashboard/PatientPromotionCard.vue';
import PatientRescheduleSheet from '@/components/patient_dashboard/PatientRescheduleSheet.vue';
import PatientVideoRoomModal from '@/components/patient_dashboard/video_room/PatientVideoRoomModal.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { RichTextContent } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { usePatientDashboardState } from '@/composables/usePatientDashboard';
import { buildPatientDashboardTourSteps } from '@/lib/patientDashboardTour';
import { dashboard } from '@/routes';
import { index as newAppointmentIndex } from '@/routes/new-appointment';
import { index as patientDashboardIndex } from '@/routes/patient-dashboard';
import { index as patientDocumentsIndex } from '@/routes/patient-dashboard/documents';
import { index as patientHomeCareIndex } from '@/routes/patient-dashboard/home-care';
import { index as patientMedicalHistoryIndex } from '@/routes/patient-dashboard/medical-history';
import { index as patientRelativesIndex } from '@/routes/patient-dashboard/relatives';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type {
    DoctorAvailabilityResponse,
    DoctorAvailableSlot,
} from '@/types/new_appointment';
import type {
    BookingPenaltyStatus,
    PatientAppointmentDetailMode,
    PatientAppointmentModality,
    PatientDashboardAppointment,
    PatientDashboardPromotion,
} from '@/types/patient_dashboard';
import type { BookingBeneficiaryOption } from '@/types/patient_relatives';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndex().url,
            },
        ],
    }),
});

type PatientPageProps = {
    auth?: {
        user?: {
            name?: string | null;
            email?: string | null;
        } | null;
        accessibleModules?: string[];
        isSuperuser?: boolean;
    };
};

type AppointmentModality = PatientAppointmentModality;
type ActiveAppointment = PatientDashboardAppointment;

const props = withDefaults(
    defineProps<{
        initialView?: 'active' | 'completed';
        documentsCount?: number;
        relativesCount?: number;
        eligibleBeneficiaries?: BookingBeneficiaryOption[];
        bookingPenalty?: BookingPenaltyStatus | null;
        appointments?: PatientDashboardAppointment[];
        promotions?: PatientDashboardPromotion[];
    }>(),
    {
        initialView: 'active',
        documentsCount: 0,
        relativesCount: 0,
        eligibleBeneficiaries: () => [],
        bookingPenalty: null,
        appointments: () => [],
        promotions: () => [],
    },
);

const RATING_LABELS: Record<number, string> = {
    1: 'Por mejorar',
    2: 'Regular',
    3: 'Buena',
    4: 'Muy buena',
    5: 'Excelente',
};

function canRateAppointment(appt: ActiveAppointment): boolean {
    return appt.status === 'completed' && appt.rawStatus !== 'expired';
}

const page = usePage<PatientPageProps>();
const {
    healthSummaryOpen,
    mobileSection,
    setHasPromotions,
    selectMobileHome,
    selectMobilePromotions,
} = usePatientDashboardState();

const isPatientPromotionsEnabled = computed<boolean>(() => {
    const pageFeatures = (
        page.props as {
            features?: { patientPromotionsEnabled?: boolean };
        }
    ).features;

    return pageFeatures?.patientPromotionsEnabled !== false;
});

watch(
    () => isPatientPromotionsEnabled.value && props.promotions.length > 0,
    (value) => {
        setHasPromotions(value);
    },
    { immediate: true },
);

const userName = computed(
    () => page.props.auth?.user?.name?.trim() || 'Paciente',
);
const userEmail = computed(() => page.props.auth?.user?.email || '');
const canBookAppointment = computed(() =>
    (page.props.auth?.accessibleModules ?? []).includes('new-appointment'),
);

const hasManagedRelatives = computed(
    () => props.eligibleBeneficiaries.length > 1,
);

const enabledAppointmentModalities = computed<
    Array<'in_person' | 'video' | 'laboratory'>
>(() => {
    const pageFeatures = (
        usePage().props as {
            features?: { appointmentModalities?: string[] };
        }
    ).features?.appointmentModalities;

    if (!Array.isArray(pageFeatures) || pageFeatures.length === 0) {
        return ['in_person', 'video', 'laboratory'];
    }

    const filtered = pageFeatures.filter(
        (m): m is 'in_person' | 'video' | 'laboratory' =>
            m === 'in_person' || m === 'video' || m === 'laboratory',
    );

    return filtered.length > 0 ? filtered : ['in_person'];
});

function isModalityEnabled(
    modality: 'in_person' | 'video' | 'laboratory',
): boolean {
    return enabledAppointmentModalities.value.includes(modality);
}

/* ---- Modal de selección de beneficiario ("¿Para quién es esta cita?") ---- */
const beneficiaryModalOpen = ref(false);
const pendingModalModality = ref<'in_person' | 'video' | 'laboratory'>(
    'in_person',
);
const selectedBeneficiaryId = ref<number | null>(null);

const PENDING_MODALITY_LABELS: Record<
    'in_person' | 'video' | 'laboratory',
    string
> = {
    in_person: 'Consulta Presencial',
    video: 'Videoconsulta',
    laboratory: 'Orden de Laboratorio',
};

function openBeneficiaryPicker(
    modality: 'in_person' | 'video' | 'laboratory',
): void {
    pendingModalModality.value = isModalityEnabled(modality)
        ? modality
        : enabledAppointmentModalities.value[0];
    const defaultTarget =
        props.eligibleBeneficiaries.find((b) => b.isSelf) ??
        props.eligibleBeneficiaries[0] ??
        null;
    selectedBeneficiaryId.value = defaultTarget?.userId ?? null;
    beneficiaryModalOpen.value = true;
}

const selectedBeneficiaryOption = computed<BookingBeneficiaryOption | null>(
    () =>
        props.eligibleBeneficiaries.find(
            (b) => b.userId === selectedBeneficiaryId.value,
        ) ?? null,
);

function proceedWithSelectedBeneficiary(): void {
    if (!selectedBeneficiaryId.value) {
        return;
    }

    beneficiaryModalOpen.value = false;

    const query: Record<string, string | number> = {
        appointment_type: pendingModalModality.value,
    };

    if (!selectedBeneficiaryOption.value?.isSelf) {
        query.beneficiary_user_id = selectedBeneficiaryId.value;
    }

    router.visit(newAppointmentIndex(undefined, { query }).url);
}

const appointmentsView = ref<'active' | 'completed'>(props.initialView);

function toggleCompletedView(): void {
    appointmentsView.value =
        appointmentsView.value === 'completed' ? 'active' : 'completed';
}

const appointments = ref<ActiveAppointment[]>(
    props.appointments.map((item) => ({ ...item })),
);

watch(
    () => props.appointments,
    (nextAppointments) => {
        appointments.value = nextAppointments.map((item) => ({ ...item }));
    },
    { deep: true },
);

const activeAppointments = computed(() =>
    appointments.value.filter((item) => item.status === 'scheduled'),
);

const completedAppointments = computed(() =>
    appointments.value.filter((item) => item.status === 'completed'),
);

const currentViewAppointments = computed(() =>
    appointmentsView.value === 'completed'
        ? completedAppointments.value
        : activeAppointments.value,
);

const filteredAppointments = computed(() => currentViewAppointments.value);

/* ---- Interactive Sheet: New Booking ---- */
const bookingSheetOpen = ref(false);
const bookingModality = ref<AppointmentModality>('video');
const bookingSubmitted = ref(false);
const bookingForm = reactive({
    service: '',
    slot: 'Hoy, 04:00 PM',
    confirmedChecklist: false,
});

const BOOKING_PRESETS: Record<
    AppointmentModality,
    {
        heading: string;
        subtitle: string;
        options: Array<{
            label: string;
            provider: string;
            providerRole: string;
            providerPhoto?: string;
        }>;
        slots: string[];
        checklistLabel: string;
    }
> = {
    presencial: {
        heading: 'Agendar Consulta Presencial',
        subtitle: 'Elige especialidad y horario disponible en consultorio.',
        options: [
            {
                label: 'Consulta Médica - Medicina Interna',
                provider: 'Dr. Andrés Salazar',
                providerRole: 'Medicina Interna',
                providerPhoto: '/avatars/doctors/doctor-02.svg',
            },
            {
                label: 'Consulta Médica - Dermatología',
                provider: 'Dra. Sofía Morales',
                providerRole: 'Dermatología',
                providerPhoto: '/avatars/doctors/doctor-03.svg',
            },
        ],
        slots: ['Mañana, 10:00 AM', 'Mañana, 02:30 PM', 'Viernes, 09:00 AM'],
        checklistLabel: 'Confirmo llevar mi documento de identidad a la sede',
    },
    video: {
        heading: 'Reservar Videoconsulta',
        subtitle: 'Atención médica virtual segura desde tu casa.',
        options: [
            {
                label: 'Videoconsulta - Medicina General',
                provider: 'Dra. Elena Rostova',
                providerRole: 'Medicina General',
                providerPhoto: '/avatars/doctors/doctor-01.svg',
            },
            {
                label: 'Videoconsulta - Seguimiento Clínico',
                provider: 'Dr. Mateo Herrera',
                providerRole: 'Seguimiento Clínico',
                providerPhoto: '/avatars/doctors/doctor-04.svg',
            },
        ],
        slots: ['Hoy, 04:00 PM', 'Mañana, 11:00 AM', 'Mañana, 05:30 PM'],
        checklistLabel: 'Dispongo de cámara, micrófono y conexión estable',
    },
    laboratorio: {
        heading: 'Solicitar Orden de Laboratorio',
        subtitle: 'Programa tus exámenes y análisis clínicos en sede.',
        options: [
            {
                label: 'Perfil Lipídico y Glucemia',
                provider: 'Laboratorio Central - Sede Norte',
                providerRole: 'Servicio de Análisis Clínicos',
            },
            {
                label: 'Hematología Completa y Perfil Tiroideo',
                provider: 'Laboratorio Central - Sede Central',
                providerRole: 'Servicio de Análisis Clínicos',
            },
        ],
        slots: [
            'Mañana, 07:00 AM',
            'Viernes, 07:30 AM',
            'Lunes 21 de Dic, 08:00 AM',
        ],
        checklistLabel: 'Entiendo las indicaciones de ayuno previo al examen',
    },
};

const activeBookingPreset = computed(
    () => BOOKING_PRESETS[bookingModality.value],
);

function openBookingSheet(modality: AppointmentModality): void {
    bookingModality.value = modality;
    const preset = BOOKING_PRESETS[modality];
    bookingForm.service = preset.options[0].label;
    bookingForm.slot = preset.slots[0];
    bookingForm.confirmedChecklist = false;
    bookingSubmitted.value = false;
    bookingSheetOpen.value = true;
}

function submitBooking(): void {
    if (!bookingForm.confirmedChecklist) {
        return;
    }

    const preset = activeBookingPreset.value;
    const selected =
        preset.options.find((opt) => opt.label === bookingForm.service) ??
        preset.options[0];

    const newItem: ActiveAppointment = {
        id: `appt-${bookingModality.value}-${Date.now()}`,
        modality: bookingModality.value,
        status: 'scheduled',
        badgeLabel:
            bookingModality.value === 'video'
                ? 'Videollamada'
                : bookingModality.value === 'presencial'
                  ? 'Presencial'
                  : 'Laboratorio',
        title: selected.label,
        provider: selected.provider,
        providerRole: selected.providerRole,
        providerPhoto: selected.providerPhoto,
        dateTime: bookingForm.slot,
        rating: null,
        ratingComment: '',
        ...(bookingModality.value === 'presencial'
            ? {
                  location: 'Consultorio 208 - Sede Central',
                  address: 'Av. Principal 120',
              }
            : {}),
        ...(bookingModality.value === 'laboratorio'
            ? {
                  location: selected.provider,
                  address: 'Torre Diagnóstica · Piso 1',
                  preparationNotice: 'Requiere 8 horas de ayuno',
                  instructions: [
                      'Mantener ayuno de 8 horas antes de la toma de muestra.',
                      'Presentar documento de identidad al llegar.',
                  ],
              }
            : {}),
    };

    appointments.value.unshift(newItem);
    bookingSubmitted.value = true;
    showToast(`Cita registrada: ${newItem.title}`);
}

/* ---- Interactive Sheet: Reschedule (calendario estándar por mes) ---- */
function getLocalTodayIso(): string {
    const now = new Date();
    const yyyy = String(now.getFullYear());
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const dd = String(now.getDate()).padStart(2, '0');

    return `${yyyy}-${mm}-${dd}`;
}

function formatRescheduleDateLabel(dateIso: string): string {
    const parsed = new Date(`${dateIso}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return dateIso;
    }

    const raw = parsed.toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });

    return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function buildFallbackRescheduleAvailability(
    appt: ActiveAppointment,
    targetMonth?: string,
): DoctorAvailabilityResponse {
    const todayIso = rescheduleToday.value;
    const activeMonthKey = targetMonth ?? todayIso.slice(0, 7);
    const [yearStr, monthStr] = activeMonthKey.split('-');
    const year = Number(yearStr);
    const monthIndex = Number(monthStr) - 1;
    const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
    const modalityCapacityPattern: Record<AppointmentModality, number[]> = {
        video: [3, 0, 5, 2, 0, 4, 6, 0, 1, 4],
        presencial: [4, 2, 0, 6, 3, 0, 5, 2, 0, 3],
        laboratorio: [6, 0, 4, 0, 5, 2, 0, 7, 3, 0],
    };
    const pattern = modalityCapacityPattern[appt.modality];
    const modalityValue =
        appt.modality === 'video'
            ? 'video'
            : appt.modality === 'laboratorio'
              ? 'laboratory'
              : 'in_person';
    const days: Record<string, DoctorAvailableSlot[]> = {};
    const daySummaries: NonNullable<DoctorAvailabilityResponse['day_summaries']> =
        {};
    let firstAvailableDate: string | null = null;

    for (let day = 1; day <= daysInMonth; day += 1) {
        const dd = String(day).padStart(2, '0');
        const dateIso = `${activeMonthKey}-${dd}`;

        if (dateIso <= todayIso || dateIso === appt.appointmentDate) {
            continue;
        }

        const candidate = new Date(year, monthIndex, day);

        if (candidate.getDay() === 0) {
            continue;
        }

        const availableSpots = pattern[(day - 1) % pattern.length];

        if (availableSpots <= 0) {
            continue;
        }

        const shiftLabel =
            appt.modality === 'laboratorio'
                ? 'Turno Mañana'
                : day % 3 === 0
                  ? 'Turno Tarde'
                  : 'Turno Mañana';
        const slots: DoctorAvailableSlot[] = Array.from(
            { length: availableSpots },
            (_, idx) => ({
                slot_id: day * 10 + idx + 1,
                queue_number: idx + 1,
                value: '08:00',
                label: `Turno #${idx + 1}`,
                end_time: '08:30',
                shift_label: shiftLabel,
                shift_window: '08:00 - 12:00',
                appointment_modality: modalityValue,
                appointment_modality_label: appt.badgeLabel,
                consulting_room: null,
                remaining_capacity: 1,
            }),
        );

        days[dateIso] = slots;
        daySummaries[dateIso] = {
            date: dateIso,
            max_patients: availableSpots,
            booked_count: 0,
            available_spots: availableSpots,
            next_queue_number: 1,
            shift_label: shiftLabel,
            consulting_room: null,
        };

        if (!firstAvailableDate) {
            firstAvailableDate = dateIso;
        }
    }

    return {
        month: activeMonthKey,
        first_available_date: firstAvailableDate,
        available_months: [activeMonthKey],
        days,
        day_summaries: daySummaries,
    };
}

const rescheduleSheetOpen = ref(false);
const selectedForReschedule = ref<ActiveAppointment | null>(null);
const rescheduleToday = ref<string>(getLocalTodayIso());
const rescheduleActiveMonth = ref<string>(rescheduleToday.value.slice(0, 7));
const rescheduleAvailability = ref<DoctorAvailabilityResponse | null>(null);
const selectedRescheduleDate = ref<string>('');
const rescheduleOptionsLoading = ref(false);
const rescheduleSubmitting = ref(false);
let rescheduleFetchSeq = 0;

const selectedRescheduleSlot = computed<DoctorAvailableSlot | null>(() => {
    if (!selectedRescheduleDate.value || !rescheduleAvailability.value) {
        return null;
    }

    return rescheduleAvailability.value.days[selectedRescheduleDate.value]?.[0] ?? null;
});

async function fetchRescheduleAvailability(
    url: string,
    month?: string,
    autoSelectFirst = false,
): Promise<void> {
    rescheduleFetchSeq += 1;
    const seq = rescheduleFetchSeq;
    rescheduleOptionsLoading.value = true;

    const requestUrl = month
        ? `${url}${url.includes('?') ? '&' : '?'}month=${encodeURIComponent(month)}`
        : url;

    try {
        const response = await fetch(requestUrl, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (seq !== rescheduleFetchSeq) {
            return;
        }

        if (response.ok) {
            const payload = (await response.json()) as {
                today?: string;
                availability?: DoctorAvailabilityResponse;
            };

            if (payload.today) {
                rescheduleToday.value = payload.today;
            }

            if (payload.availability) {
                rescheduleAvailability.value = payload.availability;
                rescheduleActiveMonth.value = payload.availability.month;

                const dayKeys = Object.keys(payload.availability.days ?? {}).sort();

                if (autoSelectFirst) {
                    const first = payload.availability.first_available_date;
                    selectedRescheduleDate.value =
                        first && payload.availability.days[first]?.length
                            ? first
                            : (dayKeys[0] ?? '');
                } else if (
                    selectedRescheduleDate.value &&
                    !payload.availability.days[selectedRescheduleDate.value]?.length
                ) {
                    selectedRescheduleDate.value = '';
                }
            } else {
                rescheduleAvailability.value = {
                    month: month ?? rescheduleActiveMonth.value,
                    first_available_date: null,
                    available_months: [],
                    days: {},
                    day_summaries: {},
                };
                selectedRescheduleDate.value = '';
            }
        } else {
            rescheduleAvailability.value = {
                month: month ?? rescheduleActiveMonth.value,
                first_available_date: null,
                available_months: [],
                days: {},
                day_summaries: {},
            };
            selectedRescheduleDate.value = '';
        }
    } catch {
        if (seq !== rescheduleFetchSeq) {
            return;
        }

        rescheduleAvailability.value = {
            month: month ?? rescheduleActiveMonth.value,
            first_available_date: null,
            available_months: [],
            days: {},
            day_summaries: {},
        };
        selectedRescheduleDate.value = '';
    } finally {
        if (seq === rescheduleFetchSeq) {
            rescheduleOptionsLoading.value = false;
        }
    }
}

async function openRescheduleSheet(appt: ActiveAppointment): Promise<void> {
    if (appt.canCancelOrReschedule === false) {
        showToast(
            appt.modifyBlockedReason ??
                'Solo puedes reprogramar hasta 24 horas antes del día de la consulta.',
        );

        return;
    }

    selectedForReschedule.value = appt;
    selectedRescheduleDate.value = '';
    rescheduleAvailability.value = null;
    rescheduleToday.value = getLocalTodayIso();
    rescheduleActiveMonth.value = rescheduleToday.value.slice(0, 7);
    rescheduleSheetOpen.value = true;

    if (!appt.rescheduleOptionsUrl) {
        const fallback = buildFallbackRescheduleAvailability(appt);
        rescheduleAvailability.value = fallback;
        rescheduleActiveMonth.value = fallback.month;
        selectedRescheduleDate.value = fallback.first_available_date ?? '';

        return;
    }

    await fetchRescheduleAvailability(appt.rescheduleOptionsUrl, undefined, true);
}

function handleRescheduleMonthChange(month: string): void {
    rescheduleActiveMonth.value = month;

    const appt = selectedForReschedule.value;

    if (!appt) {
        return;
    }

    if (!appt.rescheduleOptionsUrl) {
        const fallback = buildFallbackRescheduleAvailability(appt, month);
        rescheduleAvailability.value = fallback;

        if (
            selectedRescheduleDate.value &&
            !fallback.days[selectedRescheduleDate.value]?.length
        ) {
            selectedRescheduleDate.value = '';
        }

        return;
    }

    void fetchRescheduleAvailability(appt.rescheduleOptionsUrl, month, false);
}

function handleRescheduleDateSelect(date: string): void {
    selectedRescheduleDate.value = date;
}

function confirmReschedule(): void {
    const appt = selectedForReschedule.value;
    const dateIso = selectedRescheduleDate.value;
    const slot = selectedRescheduleSlot.value;

    if (!appt || !dateIso || !slot || rescheduleSubmitting.value) {
        return;
    }

    const formattedLabel = formatRescheduleDateLabel(dateIso);

    if (appt.rescheduleUrl) {
        rescheduleSubmitting.value = true;
        router.post(
            appt.rescheduleUrl,
            {
                appointment_date: dateIso,
                appointment_slot_id: slot.slot_id,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    rescheduleSheetOpen.value = false;
                    showToast(`Cita reprogramada para el ${formattedLabel}`);
                },
                onError: (errors) => {
                    const msg =
                        Object.values(errors)[0] ??
                        'No se pudo reprogramar la cita.';
                    showToast(msg);
                },
                onFinish: () => {
                    rescheduleSubmitting.value = false;
                },
            },
        );

        return;
    }

    const target = appointments.value.find((a) => a.id === appt.id);

    if (target) {
        target.dateTime = formattedLabel;
        target.dateLabel = formattedLabel;
        showToast(`Cita reprogramada para el ${formattedLabel}`);
    }

    rescheduleSheetOpen.value = false;
}

/* ---- Interactive Sheet: Details / Join Video ---- */
type MediaDeviceCheckState =
    | 'checking'
    | 'detected'
    | 'ready'
    | 'missing'
    | 'denied'
    | 'unsupported';

const detailSheetOpen = ref(false);
const detailMode = ref<PatientAppointmentDetailMode>('video');
const selectedForDetail = ref<ActiveAppointment | null>(null);
const cameraStatus = ref<MediaDeviceCheckState>('checking');
const micStatus = ref<MediaDeviceCheckState>('checking');
const mediaCheckBusy = ref(false);
const mediaCheckNote = ref<string | null>(null);
const enteringVideoRoom = ref(false);

function mediaBadgeLabel(state: MediaDeviceCheckState): string {
    switch (state) {
        case 'checking':
            return 'Verificando...';
        case 'ready':
            return 'Lista';
        case 'detected':
            return 'Detectado';
        case 'missing':
            return 'No detectado';
        case 'denied':
            return 'Sin permiso';
        case 'unsupported':
            return 'No disponible';
    }
}

function mediaBadgeClass(state: MediaDeviceCheckState): string {
    switch (state) {
        case 'ready':
            return 'bg-success-subtle text-success-emphasis';
        case 'detected':
            return 'bg-info-subtle text-info-emphasis';
        case 'missing':
        case 'denied':
            return 'bg-warning-subtle text-warning-emphasis';
        case 'checking':
        case 'unsupported':
            return 'bg-secondary-subtle text-secondary-emphasis';
    }
}

async function inspectVideoDevices(): Promise<void> {
    mediaCheckNote.value = null;

    if (
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices?.enumerateDevices
    ) {
        cameraStatus.value = 'unsupported';
        micStatus.value = 'unsupported';
        mediaCheckNote.value =
            'Este navegador no permite verificar dispositivos desde aquí. Igual podrás entrar a la sala y configurar tu audio o video allí.';

        return;
    }

    cameraStatus.value = 'checking';
    micStatus.value = 'checking';

    try {
        const devices = await navigator.mediaDevices.enumerateDevices();
        const hasCamera = devices.some((d) => d.kind === 'videoinput');
        const hasMic = devices.some((d) => d.kind === 'audioinput');

        cameraStatus.value = hasCamera ? 'detected' : 'missing';
        micStatus.value = hasMic ? 'detected' : 'missing';
    } catch {
        cameraStatus.value = 'unsupported';
        micStatus.value = 'unsupported';
    }
}

async function testVideoDevices(): Promise<void> {
    if (mediaCheckBusy.value) {
        return;
    }

    if (
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices?.getUserMedia
    ) {
        cameraStatus.value = 'unsupported';
        micStatus.value = 'unsupported';
        mediaCheckNote.value =
            'La prueba de cámara y micrófono requiere un contexto seguro (HTTPS) o un navegador compatible.';

        return;
    }

    mediaCheckBusy.value = true;
    mediaCheckNote.value = null;
    let previewStream: MediaStream | null = null;

    try {
        previewStream = await navigator.mediaDevices.getUserMedia({
            video: true,
            audio: true,
        });
        cameraStatus.value =
            previewStream.getVideoTracks().length > 0 ? 'ready' : 'missing';
        micStatus.value =
            previewStream.getAudioTracks().length > 0 ? 'ready' : 'missing';
        mediaCheckNote.value =
            'Cámara y micrófono verificados correctamente.';
    } catch (error) {
        const errName =
            error instanceof DOMException ? error.name : 'Unknown';

        if (
            errName === 'NotAllowedError' ||
            errName === 'PermissionDeniedError'
        ) {
            cameraStatus.value = 'denied';
            micStatus.value = 'denied';
            mediaCheckNote.value =
                'Permiso denegado. Puedes habilitarlo en tu navegador o entrar sin cámara desde la sala.';
        } else if (
            errName === 'NotFoundError' ||
            errName === 'DevicesNotFoundError'
        ) {
            await inspectVideoDevices();
            mediaCheckNote.value =
                'No se encontró cámara o micrófono completo. Igual puedes ingresar a la sala sin cámara.';
        } else {
            cameraStatus.value = 'denied';
            micStatus.value = 'denied';
            mediaCheckNote.value =
                'No se pudo acceder a los dispositivos en este momento. Verifica que no estén en uso por otra aplicación.';
        }
    } finally {
        if (previewStream) {
            for (const track of previewStream.getTracks()) {
                track.stop();
            }
        }

        mediaCheckBusy.value = false;
    }
}

function enterVideoRoom(): void {
    const appt = selectedForDetail.value;

    if (
        !appt ||
        appt.canJoinVideoRoom === false ||
        !appt.videoRoomUrl ||
        enteringVideoRoom.value
    ) {
        return;
    }

    enteringVideoRoom.value = true;
    detailSheetOpen.value = false;
    router.visit(appt.videoRoomUrl, {
        onFinish: () => {
            enteringVideoRoom.value = false;
        },
    });
}

const videoRoomModalOpen = ref(false);
const activeVideoAppointment = ref<ActiveAppointment | null>(null);
const extraDocumentsCount = ref(0);
const totalDocumentsCount = computed(
    () => props.documentsCount + extraDocumentsCount.value,
);

function handleVideoDocumentUploaded(bookingId: number): void {
    extraDocumentsCount.value += 1;
    const target = appointments.value.find((a) => a.bookingId === bookingId);
    if (target) {
        target.documentsCount = (target.documentsCount ?? 0) + 1;
    }
}

function openDetailSheet(
    appt: ActiveAppointment,
    mode: PatientAppointmentDetailMode,
): void {
    if (mode === 'video') {
        if (!appt.bookingId) {
            showToast('No se pudo identificar la videoconsulta seleccionada.');
            return;
        }
        activeVideoAppointment.value = appt;
        videoRoomModalOpen.value = true;
        return;
    }

    selectedForDetail.value = appt;
    detailMode.value = mode;
    enteringVideoRoom.value = false;
    detailSheetOpen.value = true;
}

async function copyAddress(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        showToast('Dirección copiada al portapapeles');
    } catch {
        showToast(text);
    }
}

/* ---- Destructive Dialog: Cancel Appointment (clinic-ui rule) ---- */
const cancelDialogOpen = ref(false);
const selectedForCancel = ref<ActiveAppointment | null>(null);
const cancelReasonDraft = ref('');
const cancelSubmitting = ref(false);

function openCancelDialog(appt: ActiveAppointment): void {
    if (appt.canCancelOrReschedule === false) {
        showToast(
            appt.modifyBlockedReason ??
                'Solo puedes cancelar hasta 24 horas antes del día de la consulta.',
        );

        return;
    }

    selectedForCancel.value = appt;
    cancelReasonDraft.value = '';
    cancelDialogOpen.value = true;
}

function confirmCancelAppointment(): void {
    if (!selectedForCancel.value || cancelSubmitting.value) {
        return;
    }

    if (selectedForCancel.value.cancelUrl) {
        cancelSubmitting.value = true;
        router.post(
            selectedForCancel.value.cancelUrl,
            {
                cancellation_reason:
                    cancelReasonDraft.value.trim() ||
                    'Cancelada desde el Dashboard del paciente.',
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    cancelDialogOpen.value = false;
                    selectedForCancel.value = null;
                    showToast('Cita cancelada correctamente y cupo liberado.');
                },
                onError: (errors) => {
                    const msg =
                        Object.values(errors)[0] ??
                        'No fue posible cancelar esta cita.';
                    showToast(msg);
                },
                onFinish: () => {
                    cancelSubmitting.value = false;
                },
            },
        );

        return;
    }

    const removedTitle = selectedForCancel.value.title;
    appointments.value = appointments.value.filter(
        (a) => a.id !== selectedForCancel.value?.id,
    );
    cancelDialogOpen.value = false;
    selectedForCancel.value = null;
    showToast(`Cita cancelada: ${removedTitle}`);
}

/* ---- Interactive 5-Star Rating (per appointment) ---- */
const ratingSheetOpen = ref(false);
const selectedForRating = ref<ActiveAppointment | null>(null);
const ratingDraftStars = ref<number>(5);
const ratingDraftComment = ref('');

function setQuickRating(appt: ActiveAppointment, stars: number): void {
    if (!canRateAppointment(appt)) {
        return;
    }

    appt.rating = stars;
    const label = RATING_LABELS[stars] ?? '';
    showToast(
        `Calificación guardada (${stars}/5 · ${label}) para ${appt.provider}`,
    );
}

function openRatingSheet(appt: ActiveAppointment): void {
    if (!canRateAppointment(appt)) {
        return;
    }

    selectedForRating.value = appt;
    ratingDraftStars.value = appt.rating || 5;
    ratingDraftComment.value = appt.ratingComment ?? '';
    ratingSheetOpen.value = true;
}

function saveDetailedRating(): void {
    if (!selectedForRating.value) {
        return;
    }

    const target = appointments.value.find(
        (a) => a.id === selectedForRating.value?.id,
    );

    if (target) {
        target.rating = ratingDraftStars.value;
        target.ratingComment = ratingDraftComment.value.trim();
        showToast(
            `Evaluación guardada (${target.rating}/5) para ${target.provider}`,
        );
    }

    ratingSheetOpen.value = false;
}

/* ---- Toast Feedback ---- */
const toastText = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

/* ---- Interactive Sheet: Promotion Detail ---- */
const PROMOTION_ICON_MAP: Record<string, Component> = {
    'heart-pulse': HeartPulse,
    'flask-conical': FlaskConical,
    stethoscope: Stethoscope,
    video: Video,
    'calendar-check': CalendarCheck2,
    'shield-check': ShieldCheck,
    sparkles: Sparkles,
    tag: Tag,
};

const promotionSheetOpen = ref(false);
const selectedPromotion = ref<PatientDashboardPromotion | null>(null);

watch(
    isPatientPromotionsEnabled,
    (enabled) => {
        if (!enabled) {
            if (mobileSection.value === 'promotions') {
                selectMobileHome(true);
            }

            promotionSheetOpen.value = false;
        }
    },
    { immediate: true },
);

const selectedPromotionIcon = computed<Component>(() => {
    const iconKey = selectedPromotion.value?.icon ?? 'heart-pulse';

    return PROMOTION_ICON_MAP[iconKey] ?? HeartPulse;
});

function openPromotionSheet(promotion: PatientDashboardPromotion): void {
    selectedPromotion.value = promotion;
    promotionSheetOpen.value = true;
}

function resolveBookingModalityFromPromotion(
    modality: string | null,
): AppointmentModality {
    if (modality === 'video') {
        return 'video';
    }

    if (modality === 'laboratory') {
        return 'laboratorio';
    }

    return 'presencial';
}

function openBookingFromPromotion(promotion: PatientDashboardPromotion): void {
    promotionSheetOpen.value = false;
    const requestedModality = resolveBookingModalityFromPromotion(
        promotion.appointmentModality,
    );
    const featureKey: 'in_person' | 'video' | 'laboratory' =
        requestedModality === 'video'
            ? 'video'
            : requestedModality === 'laboratorio'
              ? 'laboratory'
              : 'in_person';
    const effectiveKey = isModalityEnabled(featureKey)
        ? featureKey
        : enabledAppointmentModalities.value[0];
    const effectiveBookingModality: AppointmentModality =
        effectiveKey === 'video'
            ? 'video'
            : effectiveKey === 'laboratory'
              ? 'laboratorio'
              : 'presencial';
    openBookingSheet(effectiveBookingModality);
}

let activeTour: Driver | null = null;

async function startDashboardTour(): Promise<void> {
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
    const isDesktop = window.matchMedia('(min-width: 768px)').matches;

    const steps = buildPatientDashboardTourSteps({
        isDesktop,
        hasActiveAppointments: activeAppointments.value.length > 0,
        completedCount: completedAppointments.value.length,
        hasPromotions:
            isPatientPromotionsEnabled.value && props.promotions.length > 0,
        promotionsEnabled: isPatientPromotionsEnabled.value,
        hasManagedRelatives: hasManagedRelatives.value,
        hasClinicalTimeline:
            page.props.auth?.isSuperuser === true ||
            (page.props.auth?.accessibleModules ?? []).includes(
                'clinical-timeline',
            ),
        documentsCount: props.documentsCount,
        relativesCount: props.relativesCount,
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
        showToast('No se pudo iniciar el recorrido guiado. Recarga la página.');
    }
}

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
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
    }, 3000);
}
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 pt-3 pt-xl-4 patient-dashboard-page">
        <Head title="Dashboard Pacientes" />

        <div class="d-flex flex-column gap-3 gap-xl-4">
            <!-- LAYOUT PRINCIPAL DE ESCRITORIO: Columna Principal (9) + Promociones (3) -->
            <div class="row g-4 align-items-start">
                <div
                    class="col-12 flex-column gap-4"
                    :class="[
                        isPatientPromotionsEnabled ? 'col-xl-9' : 'col-xl-12',
                        isPatientPromotionsEnabled &&
                        mobileSection === 'promotions'
                            ? 'd-none d-md-flex'
                            : 'd-flex',
                    ]"
                >
                    <!-- SECCIÓN 1: AGENDAR NUEVA CITA (Banner compacto fiel al diseño) -->
                    <section
                        aria-labelledby="booking-section-title"
                        class="d-flex flex-column gap-2 gap-md-3"
                    >
                        <div
                            class="d-flex align-items-center justify-content-between gap-2"
                        >
                            <h2
                                id="booking-section-title"
                                class="clinic-text-section fw-semibold text-body mb-0"
                            >
                                Agendar Nueva Cita
                            </h2>

                            <TooltipProvider :delay-duration="150">
                                <Tooltip>
                                    <TooltipTrigger as-child>
                                        <button
                                            id="tour-patient-dashboard-help-btn"
                                            type="button"
                                            class="patient-tour-btn flex-shrink-0"
                                            aria-label="¿Cómo funciona tu Dashboard?"
                                            @click="startDashboardTour"
                                        >
                                            <HelpCircle
                                                :size="16"
                                                class="patient-tour-icon"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom">
                                        ¿Cómo funciona tu Dashboard?
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        </div>

                        <div
                            id="tour-patient-booking-banner"
                            class="patient-booking-banner rounded-4 p-3 p-lg-4"
                        >
                            <div
                                class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-lg-between gap-3"
                            >
                                <div class="d-flex flex-column gap-1">
                                    <h1
                                        class="clinic-text-page fw-bold patient-banner-title mb-0"
                                    >
                                        ¿Qué cita necesitas hoy?
                                    </h1>
                                    <p
                                        class="clinic-text-sm patient-banner-subtitle d-inline-flex align-items-center gap-2 mb-0"
                                    >
                                        <CalendarDays
                                            :size="15"
                                            aria-hidden="true"
                                        />
                                        <span>Reserva en pocos pasos</span>
                                    </p>
                                </div>

                                <div class="patient-booking-actions">
                                    <!-- Acción 1: Presencial -->
                                    <template
                                        v-if="isModalityEnabled('in_person')"
                                    >
                                        <button
                                            v-if="
                                                canBookAppointment &&
                                                hasManagedRelatives
                                            "
                                            type="button"
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Agendar consulta presencial"
                                            @click="
                                                openBeneficiaryPicker(
                                                    'in_person',
                                                )
                                            "
                                        >
                                            <Calendar
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Presencial</span>
                                        </button>
                                        <Link
                                            v-else-if="canBookAppointment"
                                            :href="
                                                newAppointmentIndex(undefined, {
                                                    query: {
                                                        appointment_type:
                                                            'in_person',
                                                    },
                                                })
                                            "
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Agendar consulta presencial"
                                        >
                                            <Calendar
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Presencial</span>
                                        </Link>
                                        <button
                                            v-else
                                            type="button"
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Agendar consulta presencial"
                                            @click="
                                                openBookingSheet('presencial')
                                            "
                                        >
                                            <Calendar
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Presencial</span>
                                        </button>
                                    </template>

                                    <!-- Acción 2: Videoconsulta -->
                                    <template
                                        v-if="isModalityEnabled('video')"
                                    >
                                        <button
                                            v-if="
                                                canBookAppointment &&
                                                hasManagedRelatives
                                            "
                                            type="button"
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Reservar videoconsulta"
                                            @click="
                                                openBeneficiaryPicker('video')
                                            "
                                        >
                                            <Video
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Videoconsulta</span>
                                        </button>
                                        <Link
                                            v-else-if="canBookAppointment"
                                            :href="
                                                newAppointmentIndex(undefined, {
                                                    query: {
                                                        appointment_type:
                                                            'video',
                                                    },
                                                })
                                            "
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Reservar videoconsulta"
                                        >
                                            <Video
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Videoconsulta</span>
                                        </Link>
                                        <button
                                            v-else
                                            type="button"
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Reservar videoconsulta"
                                            @click="openBookingSheet('video')"
                                        >
                                            <Video
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Videoconsulta</span>
                                        </button>
                                    </template>

                                    <!-- Acción 3: Laboratorio -->
                                    <template
                                        v-if="isModalityEnabled('laboratory')"
                                    >
                                        <button
                                            v-if="
                                                canBookAppointment &&
                                                hasManagedRelatives
                                            "
                                            type="button"
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Solicitar orden de laboratorio"
                                            @click="
                                                openBeneficiaryPicker(
                                                    'laboratory',
                                                )
                                            "
                                        >
                                            <FlaskConical
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Laboratorio</span>
                                        </button>
                                        <Link
                                            v-else-if="canBookAppointment"
                                            :href="
                                                newAppointmentIndex(undefined, {
                                                    query: {
                                                        appointment_type:
                                                            'laboratory',
                                                    },
                                                })
                                            "
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Solicitar orden de laboratorio"
                                        >
                                            <FlaskConical
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Laboratorio</span>
                                        </Link>
                                        <button
                                            v-else
                                            type="button"
                                            class="btn patient-tile-cta fw-semibold"
                                            aria-label="Solicitar orden de laboratorio"
                                            @click="
                                                openBookingSheet('laboratorio')
                                            "
                                        >
                                            <FlaskConical
                                                :size="16"
                                                aria-hidden="true"
                                            />
                                            <span>Laboratorio</span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </section>

            <!-- SECCIÓN 2: TUS CITAS ACTIVAS / CONSULTAS FINALIZADAS -->
            <section
                id="tour-patient-appointments"
                aria-labelledby="active-appointments-title"
                class="d-flex flex-column gap-3 pb-4"
            >
                <div
                    class="d-flex flex-column flex-md-row align-items-md-end justify-content-md-between gap-3"
                >
                    <div>
                        <h2
                            id="active-appointments-title"
                            class="clinic-text-section fw-semibold text-body mb-1"
                        >
                            {{
                                appointmentsView === 'completed'
                                    ? 'Historial de Consultas'
                                    : 'Tus Citas Activas'
                            }}
                        </h2>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            {{
                                appointmentsView === 'completed'
                                    ? 'Revisa tus consultas finalizadas, citas expiradas sin avance y califica las atenciones completadas'
                                    : 'Gestiona y asiste a tus próximas citas programadas'
                            }}
                        </p>
                        <button
                            v-if="appointmentsView === 'completed'"
                            type="button"
                            class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 clinic-text-sm fw-semibold text-primary mt-1"
                            @click="appointmentsView = 'active'"
                        >
                            <ArrowLeft :size="14" aria-hidden="true" />
                            <span>Volver a citas activas</span>
                        </button>
                    </div>

                    <!-- Barra compacta: Botón Finalizadas (solo si existen citas finalizadas) -->
                    <div
                        v-if="completedAppointments.length > 0"
                        class="d-flex flex-wrap align-items-center gap-2"
                        role="group"
                        aria-label="Controles de citas"
                    >
                        <button
                            id="patient-completed-consultations-btn"
                            type="button"
                            class="btn btn-sm rounded-pill patient-toolbar-btn d-inline-flex align-items-center gap-2 clinic-text-sm"
                            :class="{
                                'is-active-solid':
                                    appointmentsView === 'completed',
                            }"
                            :aria-pressed="appointmentsView === 'completed'"
                            :aria-label="
                                appointmentsView === 'completed'
                                    ? 'Volver a tus citas activas'
                                    : 'Ver historial de consultas'
                            "
                            @click="toggleCompletedView"
                        >
                            <History :size="15" aria-hidden="true" />
                            <span>Historial</span>
                            <span
                                class="badge rounded-pill clinic-tabular patient-toolbar-count"
                                :class="
                                    appointmentsView === 'completed'
                                        ? 'is-on-primary'
                                        : 'bg-secondary-subtle text-body-emphasis'
                                "
                            >
                                {{ completedAppointments.length }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Cuadrícula de tarjetas de citas -->
                <div
                    v-if="filteredAppointments.length > 0"
                    class="patient-appts-grid"
                >
                    <PatientAppointmentCard
                        v-for="(appt, index) in filteredAppointments"
                        :key="appt.id"
                        :appointment="appt"
                        :rating-labels="RATING_LABELS"
                        :style="{ '--card-index': index }"
                        @open-detail="openDetailSheet"
                        @reschedule="openRescheduleSheet"
                        @cancel="openCancelDialog"
                        @quick-rate="setQuickRating"
                        @open-rating="openRatingSheet"
                    />
                </div>

                <!-- Estado vacío (clinic-ui regla 3.1) -->
                <div
                    v-else
                    class="clinic-glass-surface clinic-border-dashed rounded-4 text-center py-5 px-4"
                >
                    <CalendarCheck2
                        :size="32"
                        class="text-body-secondary mb-2 opacity-75"
                        aria-hidden="true"
                    />
                    <h3 class="clinic-text-base fw-semibold text-body mb-1">
                        {{
                            appointmentsView === 'completed'
                                ? 'No se encontraron consultas finalizadas'
                                : 'No se encontraron citas activas'
                        }}
                    </h3>
                    <p class="clinic-text-sm text-body-secondary mb-0">
                        {{
                            appointmentsView === 'completed'
                                ? 'Vuelve a tus citas activas programadas.'
                                : 'Agenda una nueva atención desde el panel superior.'
                        }}
                    </p>
                    <div
                        v-if="appointmentsView === 'completed'"
                        class="d-flex flex-wrap justify-content-center gap-2 mt-3"
                    >
                        <Button
                            type="button"
                            size="sm"
                            @click="appointmentsView = 'active'"
                        >
                            Ver citas activas
                        </Button>
                    </div>
                </div>
            </section>
                </div>

                <!-- COLUMNA DERECHA: PROMOCIONES Y DESTACADOS -->
                <aside
                    v-if="isPatientPromotionsEnabled"
                    id="tour-patient-promotions"
                    aria-labelledby="promotions-section-title"
                    class="col-12 col-xl-3 flex-column gap-3 patient-promos-rail"
                    :class="
                        mobileSection === 'promotions'
                            ? 'd-flex'
                            : 'd-none d-md-flex'
                    "
                >
                    <div
                        class="d-flex align-items-center justify-content-between gap-2"
                    >
                        <h2
                            id="promotions-section-title"
                            class="clinic-text-section fw-semibold text-body mb-0"
                        >
                            Promociones y Destacados
                        </h2>

                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex d-md-none align-items-center gap-1 clinic-text-sm fw-semibold text-primary"
                            @click="selectMobileHome(true)"
                        >
                            <ArrowLeft :size="14" aria-hidden="true" />
                            <span>Inicio</span>
                        </button>
                    </div>

                    <div
                        v-if="props.promotions.length > 0"
                        class="patient-promos-grid"
                    >
                        <PatientPromotionCard
                            v-for="(promo, index) in props.promotions"
                            :key="promo.id"
                            :promotion="promo"
                            :style="{ '--card-index': index }"
                            @select="openPromotionSheet"
                        />
                    </div>

                    <div
                        v-else
                        class="card clinic-glass-surface clinic-border-dashed rounded-4 p-4 text-center"
                    >
                        <Tag
                            :size="24"
                            class="text-body-secondary mx-auto mb-2 opacity-75"
                            aria-hidden="true"
                        />
                        <p class="clinic-text-sm fw-semibold text-body mb-1">
                            Sin promociones activas
                        </p>
                        <p class="clinic-text-xs text-body-secondary mb-0">
                            Cuando existan campañas vigentes aparecerán aquí.
                        </p>
                    </div>
                </aside>
            </div>
        </div>

        <!-- PANEL LATERAL (Sheet): Nueva Reserva (clinic-ui regla 4.2 + pre-checklist 2.3) -->
        <Sheet v-model:open="bookingSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{ activeBookingPreset.heading }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ activeBookingPreset.subtitle }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        v-if="!bookingSubmitted"
                        class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto"
                    >
                        <div>
                            <label
                                for="booking-service-select"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Servicio / Especialidad
                            </label>
                            <select
                                id="booking-service-select"
                                v-model="bookingForm.service"
                                name="booking_service"
                                class="form-select"
                            >
                                <option
                                    v-for="opt in activeBookingPreset.options"
                                    :key="opt.label"
                                    :value="opt.label"
                                >
                                    {{ opt.label }} — {{ opt.provider }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <span
                                class="form-label d-block clinic-text-sm fw-semibold mb-2"
                            >
                                Horarios disponibles
                            </span>
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    v-for="slot in activeBookingPreset.slots"
                                    :key="slot"
                                    type="button"
                                    class="btn btn-sm rounded-pill clinic-tabular"
                                    :class="
                                        bookingForm.slot === slot
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    @click="bookingForm.slot = slot"
                                >
                                    {{ slot }}
                                </button>
                            </div>
                        </div>

                        <!-- Pre-checklist obligatorio antes del CTA -->
                        <div
                            class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase mb-2"
                            >
                                Requisitos previos
                            </div>
                            <ul
                                class="list-group list-group-flush clinic-text-sm"
                            >
                                <li
                                    class="list-group-item bg-transparent px-0 py-2 d-flex align-items-center justify-content-between"
                                >
                                    <span>Paciente verificado ({{ userName }})</span>
                                    <CheckCircle2
                                        :size="16"
                                        class="text-success flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                </li>
                                <li
                                    class="list-group-item bg-transparent px-0 py-2"
                                >
                                    <label
                                        class="d-flex align-items-start gap-2 mb-0"
                                        style="cursor: pointer"
                                    >
                                        <Checkbox
                                            v-model="
                                                bookingForm.confirmedChecklist
                                            "
                                            class="mt-1"
                                        />
                                        <span>{{
                                            activeBookingPreset.checklistLabel
                                        }}</span>
                                    </label>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Confirmación dentro del mismo Sheet (clinic-ui regla 4.2) -->
                    <div
                        v-else
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 justify-content-center text-center"
                    >
                        <div class="mx-auto patient-confirm-icon">
                            <Check :size="24" aria-hidden="true" />
                        </div>
                        <h3 class="clinic-text-section fw-semibold mb-0">
                            ¡Cita agendada!
                        </h3>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            Se agregó
                            <strong class="text-body">{{
                                bookingForm.service
                            }}</strong>
                            para
                            <strong class="text-body clinic-tabular">{{
                                bookingForm.slot
                            }}</strong>
                            en tus citas activas.
                        </p>
                    </div>

                    <div class="crud-sheet-footer">
                        <template v-if="!bookingSubmitted">
                            <Button
                                type="button"
                                variant="outline"
                                @click="bookingSheetOpen = false"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="button"
                                :disabled="!bookingForm.confirmedChecklist"
                                @click="submitBooking"
                            >
                                Confirmar reserva
                            </Button>
                        </template>
                        <template v-else>
                            <Button
                                type="button"
                                variant="outline"
                                @click="bookingSheetOpen = false"
                            >
                                Cerrar
                            </Button>
                            <Button
                                type="button"
                                @click="bookingSubmitted = false"
                            >
                                Agendar otra cita
                            </Button>
                        </template>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Reprogramar Cita (solo día con cupos disponibles por orden de llegada) -->
        <PatientRescheduleSheet
            v-model:open="rescheduleSheetOpen"
            :appointment="selectedForReschedule"
            :availability="rescheduleAvailability"
            :loading="rescheduleOptionsLoading"
            :active-month="rescheduleActiveMonth"
            :selected-date="selectedRescheduleDate"
            :selected-slot="selectedRescheduleSlot"
            :today="rescheduleToday"
            :submitting="rescheduleSubmitting"
            @change-month="handleRescheduleMonthChange"
            @select-date="handleRescheduleDateSelect"
            @confirm="confirmReschedule"
        />

        <!-- MODAL FULLSCREEN 100vw x 100dvh: Sala de Videoconsulta del Paciente -->
        <PatientVideoRoomModal
            v-model:open="videoRoomModalOpen"
            :booking-id="activeVideoAppointment?.bookingId ?? null"
            :booking-code="activeVideoAppointment?.code ?? null"
            :specialty-fallback="activeVideoAppointment?.providerRole ?? activeVideoAppointment?.title ?? null"
            @document-uploaded="handleVideoDocumentUploaded"
            @toast="showToast"
        />

        <!-- PANEL LATERAL (Sheet): Videollamada / Dirección / Indicaciones -->
        <Sheet v-model:open="detailSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{
                                detailMode === 'video'
                                    ? 'Sala de Videoconsulta'
                                    : detailMode === 'location'
                                      ? 'Ubicación de tu consulta'
                                      : 'Indicaciones de preparación'
                            }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedForDetail?.title }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex flex-column gap-2 clinic-text-sm"
                        >
                            <div
                                v-if="selectedForDetail?.code"
                                class="clinic-text-xs fw-semibold text-primary clinic-tabular"
                            >
                                Código {{ selectedForDetail.code }}
                            </div>
                            <div class="fw-semibold text-body">
                                {{ selectedForDetail?.provider }}
                            </div>
                            <div class="text-body-secondary clinic-tabular">
                                {{ selectedForDetail?.dateTime }}
                            </div>
                            <div
                                v-if="
                                    selectedForDetail &&
                                    selectedForDetail.modality !== 'video' &&
                                    selectedForDetail.status === 'scheduled'
                                "
                                class="d-flex align-items-start gap-2 clinic-text-xs text-body-secondary"
                            >
                                <CheckCircle2
                                    v-if="selectedForDetail.queueNumber"
                                    :size="14"
                                    class="text-primary flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <Clock
                                    v-else
                                    :size="14"
                                    class="text-info-emphasis flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <span>
                                    <template
                                        v-if="selectedForDetail.queueNumber"
                                    >
                                        Turno #{{
                                            selectedForDetail.queueNumber
                                        }}
                                        asignado · Atención por orden de llegada
                                    </template>
                                    <template v-else>
                                        Atención por orden de llegada a partir
                                        de la apertura del ambulatorio<template
                                            v-if="
                                                selectedForDetail.branchOpeningTimeLabel
                                            "
                                        >
                                            ({{
                                                selectedForDetail.branchOpeningTimeLabel
                                            }})</template
                                        >
                                    </template>
                                </span>
                            </div>
                            <div
                                v-if="
                                    detailMode !== 'video' &&
                                    selectedForDetail?.location
                                "
                                class="text-body-secondary"
                            >
                                {{ selectedForDetail.location }}
                                <span v-if="selectedForDetail.address">
                                    · {{ selectedForDetail.address }}
                                </span>
                            </div>
                            <div
                                v-if="selectedForDetail?.consultationReason"
                                class="clinic-text-xs text-body-secondary"
                            >
                                <span class="fw-medium text-body">Motivo:</span>
                                {{ selectedForDetail.consultationReason }}
                            </div>
                            <div
                                v-if="
                                    detailMode === 'location' &&
                                    selectedForDetail?.googleMapsUrl
                                "
                                class="pt-1"
                            >
                                <a
                                    :href="selectedForDetail.googleMapsUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 fw-semibold text-primary"
                                >
                                    <ExternalLink
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>Abrir en Google Maps</span>
                                </a>
                            </div>
                        </div>

                        <template v-if="detailMode === 'video'">
                            <div
                                v-if="
                                    selectedForDetail?.canJoinVideoRoom ===
                                    false
                                "
                                class="alert bg-warning-subtle text-warning-emphasis border-warning-subtle d-flex align-items-start gap-2 mb-0 clinic-text-sm"
                                role="status"
                            >
                                <AlertTriangle
                                    :size="16"
                                    class="flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    selectedForDetail.videoJoinBlockedReason ||
                                    'Tu videoconsulta aún no está confirmada. Podrás entrar a la sala cuando sea confirmada.'
                                }}</span>
                            </div>

                            <div
                                class="rounded-3 border border-secondary-subtle p-3 d-flex flex-column gap-2 clinic-text-sm"
                            >
                                <div
                                    class="d-flex align-items-center justify-content-between"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-2"
                                    >
                                        <Video
                                            :size="16"
                                            class="text-primary"
                                            aria-hidden="true"
                                        />
                                        Cámara web
                                    </span>
                                    <span
                                        class="badge rounded-pill"
                                        :class="mediaBadgeClass(cameraStatus)"
                                    >
                                        {{ mediaBadgeLabel(cameraStatus) }}
                                    </span>
                                </div>
                                <div
                                    class="d-flex align-items-center justify-content-between"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-2"
                                    >
                                        <Mic
                                            :size="16"
                                            class="text-primary"
                                            aria-hidden="true"
                                        />
                                        Micrófono
                                    </span>
                                    <span
                                        class="badge rounded-pill"
                                        :class="mediaBadgeClass(micStatus)"
                                    >
                                        {{ mediaBadgeLabel(micStatus) }}
                                    </span>
                                </div>

                                <div
                                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-secondary-subtle"
                                >
                                    <span
                                        v-if="mediaCheckNote"
                                        class="clinic-text-xs text-body-secondary flex-grow-1"
                                    >
                                        {{ mediaCheckNote }}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="mediaCheckBusy"
                                        @click="testVideoDevices"
                                    >
                                        <RefreshCw
                                            :size="14"
                                            aria-hidden="true"
                                        />
                                        {{
                                            mediaCheckBusy
                                                ? 'Probando...'
                                                : 'Probar cámara y micrófono'
                                        }}
                                    </Button>
                                </div>
                            </div>
                        </template>

                        <div
                            v-if="selectedForDetail?.preparationNotice"
                            class="alert bg-warning-subtle text-warning-emphasis border-warning-subtle d-flex align-items-center gap-2 mb-0 clinic-text-sm"
                            role="status"
                        >
                            <AlertTriangle
                                :size="16"
                                class="flex-shrink-0"
                                aria-hidden="true"
                            />
                            <span class="fw-semibold">{{
                                selectedForDetail.preparationNotice
                            }}</span>
                        </div>

                        <ul
                            v-if="selectedForDetail?.instructions?.length"
                            class="list-group list-group-flush clinic-text-sm"
                        >
                            <li
                                v-for="step in selectedForDetail.instructions"
                                :key="step"
                                class="list-group-item bg-transparent px-0 py-2 d-flex align-items-start gap-2"
                            >
                                <CheckCircle2
                                    :size="16"
                                    class="text-primary flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <span>{{ step }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="detailSheetOpen = false"
                        >
                            Cerrar
                        </Button>
                        <Button
                            v-if="detailMode === 'video'"
                            type="button"
                            :disabled="
                                selectedForDetail?.canJoinVideoRoom === false ||
                                !selectedForDetail?.videoRoomUrl ||
                                enteringVideoRoom
                            "
                            @click="enterVideoRoom"
                        >
                            <Video :size="16" aria-hidden="true" />
                            {{
                                enteringVideoRoom
                                    ? 'Entrando...'
                                    : 'Entrar a la sala'
                            }}
                        </Button>
                        <Button
                            v-else-if="
                                detailMode === 'location' &&
                                selectedForDetail?.address
                            "
                            type="button"
                            @click="
                                copyAddress(
                                    `${selectedForDetail.location ?? ''} - ${selectedForDetail.address}`,
                                )
                            "
                        >
                            <Copy :size="16" aria-hidden="true" />
                            Copiar dirección
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Resumen de Salud (desde dropdown de cabecera) -->
        <Sheet v-model:open="healthSummaryOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle
                            class="clinic-text-title fw-semibold d-flex align-items-center gap-2 mb-1"
                        >
                            <HeartPulse
                                :size="18"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            Resumen de salud
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            Accesos rápidos a tu cuenta y estado de citas
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex flex-column gap-1"
                        >
                            <div class="clinic-text-base fw-semibold text-body">
                                {{ userName }}
                            </div>
                            <div
                                v-if="userEmail"
                                class="clinic-text-xs text-body-secondary"
                            >
                                {{ userEmail }}
                            </div>
                            <div
                                class="clinic-text-xs text-primary fw-semibold mt-1 clinic-tabular"
                            >
                                {{ activeAppointments.length }} cita(s) activa(s)
                                programada(s)
                            </div>
                        </div>

                        <div
                            class="list-group list-group-flush border border-secondary-subtle rounded-3 overflow-hidden"
                        >
                            <Link
                                :href="patientMedicalHistoryIndex()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <HeartPulse
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Mis Antecedentes Médicos</span>
                            </Link>
                            <Link
                                :href="patientHomeCareIndex()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <HeartHandshake
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Atención domiciliaria</span>
                            </Link>
                            <Link
                                :href="patientDocumentsIndex()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center justify-content-between gap-2 py-3 clinic-text-sm"
                            >
                                <span
                                    class="d-inline-flex align-items-center gap-2"
                                >
                                    <FileText
                                        :size="16"
                                        class="text-primary"
                                        aria-hidden="true"
                                    />
                                    <span>Gestión de archivos (PDF)</span>
                                </span>
                                <span
                                    class="badge rounded-pill bg-secondary-subtle text-body-emphasis clinic-tabular"
                                >
                                    {{ props.documentsCount }}
                                </span>
                            </Link>
                            <Link
                                :href="editProfile()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <User
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Perfil</span>
                            </Link>
                            <Link
                                :href="editSecurity()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <Shield
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Seguridad</span>
                            </Link>
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="healthSummaryOpen = false"
                        >
                            Cerrar
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Evaluación detallada de la cita -->
        <Sheet v-model:open="ratingSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{
                                selectedForRating?.modality === 'laboratorio'
                                    ? 'Evaluar servicio de laboratorio'
                                    : 'Evaluar atención médica'
                            }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedForRating?.title }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            v-if="selectedForRating"
                            class="rounded-3 clinic-glass-subtle p-3 d-flex align-items-center gap-3"
                        >
                            <img
                                v-if="selectedForRating.providerPhoto"
                                :src="selectedForRating.providerPhoto"
                                :alt="`Foto de ${selectedForRating.provider}`"
                                class="patient-provider-avatar patient-provider-avatar--lg"
                            />
                            <span
                                v-else-if="
                                    selectedForRating.modality === 'laboratorio'
                                "
                                class="patient-provider-avatar patient-provider-avatar--lg patient-provider-avatar--lab"
                                aria-hidden="true"
                            >
                                <Building2 :size="20" />
                            </span>
                            <span
                                v-else
                                class="patient-provider-avatar patient-provider-avatar--lg patient-provider-avatar--doctor"
                                aria-hidden="true"
                            >
                                <Stethoscope :size="20" />
                            </span>
                            <div class="min-w-0">
                                <div class="clinic-text-base fw-semibold text-body">
                                    {{ selectedForRating.provider }}
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ selectedForRating.dateTime }}
                                </div>
                            </div>
                        </div>

                        <div>
                            <div
                                class="d-flex align-items-center justify-content-between mb-2"
                            >
                                <span class="clinic-text-sm fw-semibold">
                                    Puntuación general
                                </span>
                                <span
                                    class="clinic-text-sm fw-semibold text-primary clinic-tabular"
                                >
                                    {{ ratingDraftStars }}/5 ·
                                    {{ RATING_LABELS[ratingDraftStars] }}
                                </span>
                            </div>

                            <div
                                class="d-inline-flex align-items-center gap-2"
                                role="radiogroup"
                                aria-label="Seleccionar puntuación de 1 a 5 estrellas"
                            >
                                <button
                                    v-for="star in 5"
                                    :key="star"
                                    type="button"
                                    role="radio"
                                    :aria-checked="ratingDraftStars === star"
                                    :aria-label="`${star} de 5 estrellas`"
                                    class="patient-star-btn patient-star-btn--lg"
                                    :class="{
                                        'is-filled': star <= ratingDraftStars,
                                    }"
                                    @click="ratingDraftStars = star"
                                >
                                    <Star
                                        :size="24"
                                        :fill="
                                            star <= ratingDraftStars
                                                ? 'currentColor'
                                                : 'none'
                                        "
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                        </div>

                        <div>
                            <label
                                for="appointment-rating-comment"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Comentario opcional
                            </label>
                            <textarea
                                id="appointment-rating-comment"
                                v-model="ratingDraftComment"
                                name="appointment_rating_comment"
                                rows="4"
                                class="crud-textarea"
                                placeholder="Cuéntanos cómo fue la puntualidad, el trato y la claridad de las indicaciones..."
                            />
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="ratingSheetOpen = false"
                        >
                            Cancelar
                        </Button>
                        <Button type="button" @click="saveDetailedRating">
                            Guardar evaluación
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- MODAL DESTRUCTIVO (Dialog): Cancelar Cita (clinic-ui regla 1.1) -->
        <Dialog v-model:open="cancelDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="clinic-text-title fw-semibold">
                        ¿Cancelar esta cita?
                    </DialogTitle>
                    <DialogDescription
                        class="clinic-text-sm text-body-secondary"
                    >
                        Vas a cancelar
                        <strong class="text-body">{{
                            selectedForCancel?.title
                        }}</strong>
                        programada para
                        <strong class="text-body clinic-tabular">{{
                            selectedForCancel?.dateTime
                        }}</strong
                        >. Esta acción liberará el cupo.
                    </DialogDescription>
                </DialogHeader>

                <div>
                    <label
                        for="cancel-appointment-reason"
                        class="form-label clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Motivo de cancelación (opcional)
                    </label>
                    <input
                        id="cancel-appointment-reason"
                        v-model="cancelReasonDraft"
                        type="text"
                        maxlength="255"
                        placeholder="Ej. Reprogramación personal o cambio de fecha"
                        class="form-control form-control-sm"
                    />
                </div>

                <DialogFooter class="d-flex justify-content-end gap-2 mt-2">
                    <DialogClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="cancelSubmitting"
                        >
                            Mantener cita
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="cancelSubmitting"
                        @click="confirmCancelAppointment"
                    >
                        {{
                            cancelSubmitting
                                ? 'Cancelando...'
                                : 'Sí, cancelar cita'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- MODAL: Selección de beneficiario ("¿Para quién es esta cita?") -->
        <Dialog v-model:open="beneficiaryModalOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        class="clinic-text-title fw-semibold d-flex align-items-center gap-2"
                    >
                        <Users
                            :size="18"
                            class="text-primary"
                            aria-hidden="true"
                        />
                        <span>¿Para quién es esta cita?</span>
                    </DialogTitle>
                    <DialogDescription class="clinic-text-sm text-body-secondary">
                        Elige si la
                        <strong class="text-body">{{
                            PENDING_MODALITY_LABELS[pendingModalModality]
                        }}</strong>
                        es para ti, para un hijo menor o para un familiar con
                        gestión delegada activa.
                    </DialogDescription>
                </DialogHeader>

                <div class="d-flex flex-column gap-2 my-1">
                    <button
                        v-for="person in eligibleBeneficiaries"
                        :key="person.userId"
                        type="button"
                        class="btn text-start p-3 rounded-3 border d-flex align-items-center justify-content-between gap-3"
                        :class="
                            selectedBeneficiaryId === person.userId
                                ? 'border-primary bg-primary-subtle'
                                : 'border-secondary-subtle clinic-glass-subtle'
                        "
                        @click="selectedBeneficiaryId = person.userId"
                    >
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <span
                                class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                                style="width: 2.35rem; height: 2.35rem"
                                aria-hidden="true"
                            >
                                {{ person.initials }}
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2"
                                >
                                    <span
                                        class="clinic-text-sm fw-semibold text-body text-truncate"
                                    >
                                        {{ person.fullName }}
                                    </span>
                                    <span
                                        class="badge rounded-pill clinic-text-xs"
                                        :class="
                                            person.isSelf
                                                ? 'bg-primary text-white'
                                                : person.isMinor
                                                  ? 'bg-info-subtle text-info-emphasis border border-info-subtle'
                                                  : 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle'
                                        "
                                    >
                                        {{
                                            person.isSelf
                                                ? 'Titular'
                                                : person.isMinor
                                                  ? 'Menor dependiente'
                                                  : person.relationshipLabel
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular mt-1"
                                >
                                    <span v-if="person.formattedDni">
                                        {{ person.formattedDni }} ·
                                    </span>
                                    <span v-if="person.age !== null">
                                        {{ person.age }} años ·
                                    </span>
                                    <span>
                                        {{ person.activeBookingsCount }} cita(s)
                                        activa(s)
                                    </span>
                                </div>
                                <div
                                    v-if="person.isPenalized"
                                    class="clinic-text-xs text-danger fw-medium mt-1 d-inline-flex align-items-center gap-1"
                                >
                                    <ShieldAlert :size="12" aria-hidden="true" />
                                    <span>
                                        Suspendido hasta
                                        {{ person.penaltyUntilFormatted }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <Check
                            v-if="selectedBeneficiaryId === person.userId"
                            :size="18"
                            class="text-primary flex-shrink-0"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <DialogFooter
                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2"
                >
                    <Link
                        :href="patientRelativesIndex()"
                        class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 clinic-text-xs fw-semibold"
                    >
                        <UserPlus :size="14" aria-hidden="true" />
                        <span>Registrar familiar o menor</span>
                    </Link>

                    <div class="d-flex gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="outline">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            id="beneficiary-modal-continue-btn"
                            type="button"
                            :disabled="
                                !selectedBeneficiaryId ||
                                selectedBeneficiaryOption?.isPenalized
                            "
                            @click="proceedWithSelectedBeneficiary"
                        >
                            Continuar con la cita
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- PANEL LATERAL (Sheet): Detalle de Promoción / Oferta -->
        <Sheet v-model:open="promotionSheetOpen">
            <SheetContent side="right" class="p-0">
                <div
                    v-if="selectedPromotion"
                    class="d-flex flex-column h-100"
                >
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span
                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs fw-semibold"
                            >
                                {{ selectedPromotion.badgeLabel }}
                            </span>
                        </div>
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{ selectedPromotion.title }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedPromotion.description }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex align-items-center gap-3"
                        >
                            <span
                                class="patient-promo-detail-icon"
                                aria-hidden="true"
                            >
                                <component
                                    :is="selectedPromotionIcon"
                                    :size="22"
                                />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-sm fw-semibold text-body"
                                >
                                    {{ selectedPromotion.title }}
                                </div>
                                <div
                                    v-if="
                                        selectedPromotion.startsAt ||
                                        selectedPromotion.endsAt
                                    "
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    Vigencia:
                                    {{
                                        selectedPromotion.startsAt ?? 'Activa'
                                    }}
                                    —
                                    {{
                                        selectedPromotion.endsAt ??
                                        'Hasta agotar cupos'
                                    }}
                                </div>
                                <div
                                    v-else
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    Beneficio vigente para pacientes
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="selectedPromotion.terms"
                            class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase mb-2"
                            >
                                Condiciones y detalles
                            </div>
                            <RichTextContent
                                :content="selectedPromotion.terms"
                                compact
                                class="clinic-text-sm text-body mb-0"
                            />
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="promotionSheetOpen = false"
                        >
                            Cerrar
                        </Button>

                        <Link
                            v-if="canBookAppointment"
                            :href="
                                newAppointmentIndex(undefined, {
                                    query: selectedPromotion.appointmentModality
                                        ? {
                                              appointment_type:
                                                  selectedPromotion.appointmentModality,
                                          }
                                        : {},
                                })
                            "
                            class="btn btn-primary fw-semibold"
                            @click="promotionSheetOpen = false"
                        >
                            {{ selectedPromotion.ctaLabel }}
                        </Link>
                        <Button
                            v-else
                            type="button"
                            @click="openBookingFromPromotion(selectedPromotion)"
                        >
                            {{ selectedPromotion.ctaLabel }}
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- Toast flotante accesible -->
        <Transition name="clinic-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="patient-toast d-inline-flex align-items-center gap-2 rounded-3 px-3 py-2 clinic-text-sm fw-medium"
            >
                <Check :size="16" class="text-primary" aria-hidden="true" />
                <span>{{ toastText }}</span>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.patient-dashboard-page {
    padding-bottom: 1.5rem;
}

@media (min-width: 1200px) {
    .patient-dashboard-page {
        padding-bottom: 2rem;
    }
}

/* Columna derecha sticky en escritorio */
@media (min-width: 1200px) {
    .patient-promos-rail {
        position: sticky;
        top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
    }
}

.patient-promo-detail-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

/* Sección 1: Banner compacto (tokens --clinic-booking-* para paridad claro/oscuro) */
.patient-booking-banner {
    background: var(--clinic-booking-banner-bg);
    border: 1px solid var(--clinic-booking-banner-border);
    box-shadow: var(--clinic-booking-banner-shadow);
    color: var(--clinic-booking-title-color);
}

.patient-banner-title {
    color: var(--clinic-booking-title-color);
}

.patient-banner-subtitle {
    color: var(--clinic-booking-subtitle-color);
}

.patient-banner-subtitle svg {
    color: var(--clinic-booking-subtitle-icon);
}

.patient-booking-actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    align-items: stretch;
    gap: 0.5rem;
}

@media (min-width: 576px) {
    .patient-booking-actions {
        gap: 0.6rem;
    }
}

@media (min-width: 992px) {
    .patient-booking-actions {
        display: flex;
        flex-wrap: nowrap;
        align-items: center;
        gap: 0.65rem;
        flex-shrink: 0;
    }
}

.patient-tile-cta {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.325rem;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 4rem;
    background-color: var(--clinic-booking-tile-bg);
    border: 1px solid var(--clinic-booking-tile-border);
    border-radius: var(--bs-border-radius-lg);
    color: var(--clinic-booking-tile-color);
    font-size: clamp(0.71875rem, 2.9vw, 0.8125rem);
    line-height: 1.15;
    text-align: center;
    padding: 0.625rem 0.3rem;
    white-space: nowrap;
    box-shadow: var(--clinic-booking-tile-shadow);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-tile-cta svg {
    flex-shrink: 0;
    width: 1.125rem;
    height: 1.125rem;
    color: var(--clinic-booking-tile-icon);
    transition: color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-tile-cta span {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
}

@media (min-width: 576px) {
    .patient-tile-cta {
        flex-direction: row;
        gap: 0.45rem;
        min-height: 2.75rem;
        padding: 0.6rem 0.75rem;
        font-size: var(--clinic-text-sm);
    }

    .patient-tile-cta svg {
        width: 1rem;
        height: 1rem;
    }
}

@media (min-width: 992px) {
    .patient-tile-cta {
        width: auto;
        padding: 0.62rem 1.05rem;
    }
}

.patient-tile-cta:hover {
    background-color: var(--clinic-booking-tile-hover-bg);
    border-color: var(--clinic-booking-tile-hover-border);
    color: var(--clinic-booking-tile-hover-color);
    transform: translateY(-1px);
}

.patient-tile-cta:hover svg {
    color: var(--clinic-booking-tile-hover-icon);
}

.patient-tile-cta:active {
    transform: scale(0.98);
}

.patient-tile-cta:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 3px var(--clinic-booking-tile-focus-ring);
}

@media (prefers-reduced-transparency: reduce) {
    .patient-booking-banner {
        background: linear-gradient(
            135deg,
            var(--clinic-banner-start) 0%,
            var(--clinic-banner-end) 100%
        );
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

/* Sección 2: Barra de filtros y tarjetas de citas */
.patient-toolbar-btn {
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-body-color);
    padding: 0.425rem 0.85rem;
    font-weight: 500;
    box-shadow: var(--clinic-shadow-2xs);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-toolbar-btn:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.4);
    background-color: var(--bs-body-bg);
    color: var(--bs-emphasis-color);
    box-shadow: var(--clinic-shadow-xs);
}

.patient-toolbar-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-toolbar-btn:active {
    transform: scale(0.98);
}

.patient-toolbar-btn.is-active {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-toolbar-btn.is-active-solid {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.patient-toolbar-count.is-on-primary {
    background-color: rgba(255, 255, 255, 0.22);
    color: var(--bs-white);
}

.patient-provider-avatar {
    width: 2.35rem;
    height: 2.35rem;
    flex-shrink: 0;
    border-radius: 9999px;
    object-fit: cover;
    border: 1.5px solid var(--clinic-glass-surface-border);
    box-shadow: var(--clinic-shadow-xs);
    background-color: var(--bs-primary-bg-subtle);
}

.patient-provider-avatar--lg {
    width: 2.85rem;
    height: 2.85rem;
}

.patient-provider-avatar--lab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.patient-provider-avatar--doctor {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.patient-star-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.7rem;
    height: 1.7rem;
    padding: 0;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background: transparent;
    color: color-mix(in srgb, var(--bs-secondary-color) 48%, transparent);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-star-btn--lg {
    width: 2.25rem;
    height: 2.25rem;
}

.patient-star-btn:hover {
    transform: scale(1.12);
    color: var(--bs-warning-text-emphasis);
}

.patient-star-btn.is-filled {
    color: var(--clinic-star-filled);
}

.patient-star-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-confirm-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3.25rem;
    height: 3.25rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-toast {
    position: fixed;
    bottom: calc(5.25rem + env(safe-area-inset-bottom, 0px));
    left: 50%;
    z-index: 1080;
    transform: translateX(-50%);
    background-color: var(--bs-emphasis-color);
    color: var(--bs-body-bg);
    box-shadow: var(--clinic-shadow-overlay);
}

@media (min-width: 768px) {
    .patient-toast {
        bottom: 1.5rem;
    }
}

.clinic-toast-enter-active,
.clinic-toast-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.clinic-toast-enter-from,
.clinic-toast-leave-to {
    opacity: 0;
    transform: translate(-50%, 12px);
}

.patient-appts-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    grid-auto-rows: 1fr;
    gap: 1rem;
}

@media (min-width: 768px) {
    .patient-appts-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 992px) {
    .patient-appts-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (min-width: 1400px) {
    .patient-appts-grid {
        gap: 1.25rem;
    }
}

.patient-promos-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    grid-auto-rows: 1fr;
    gap: 0.75rem;
}

@media (min-width: 768px) {
    .patient-promos-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem;
    }
}

@media (min-width: 1200px) {
    .patient-promos-grid {
        grid-template-columns: minmax(0, 1fr);
        grid-auto-rows: auto;
        gap: 1rem;
    }
}

.patient-tour-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.125rem;
    height: 2.125rem;
    min-height: 2.125rem;
    padding: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 120ms
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.patient-tour-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-tour-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.patient-tour-btn:active {
    transform: scale(0.98);
}

.patient-tour-icon {
    flex-shrink: 0;
}

@media (prefers-reduced-motion: reduce) {
    .patient-tour-btn,
    .patient-tile-cta,
    .patient-toolbar-btn,
    .patient-star-btn,
    .clinic-toast-enter-active,
    .clinic-toast-leave-active {
        transition: none;
    }

    .patient-tour-btn:active,
    .patient-tile-cta:hover,
    .patient-tile-cta:active,
    .patient-toolbar-btn:active,
    .patient-star-btn:hover {
        transform: none;
    }
}
</style>
