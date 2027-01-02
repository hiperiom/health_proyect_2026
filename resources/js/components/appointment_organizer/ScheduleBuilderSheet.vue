<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    Activity,
    Baby,
    Bone,
    Brain,
    Building2,
    Check,
    Clock,
    Coffee,
    Ear,
    Eye,
    Globe,
    Heart,
    HeartHandshake,
    HeartPulse,
    Hospital,
    Loader2,
    Lock,
    MapPin,
    Microscope,
    Pill,
    Scissors,
    ShieldPlus,
    Smile,
    Sparkles,
    Stethoscope,
    Sunrise,
    Sunset,
    TestTube,
    UserRound,
    Users,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import SelectableCardCarousel from '@/components/appointment_organizer/SelectableCardCarousel.vue';
import type { CarouselCardItem } from '@/components/appointment_organizer/SelectableCardCarousel.vue';
import InputError from '@/components/InputError.vue';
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
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { getInitials } from '@/composables/useInitials';
import { availableConsultingRooms as availableConsultingRoomsRoute } from '@/routes/appointment-organizer';
import { store as storeScheduleRoute } from '@/routes/appointment-organizer/schedules';
import type {
    AppointmentModalityValue,
    AvailableConsultingRoomOption,
    AvailableConsultingRoomsResponse,
    OrganizerBranchOption,
    OrganizerDoctorOption,
    OrganizerHealthCenterOption,
    OrganizerOption,
    OrganizerSpecialtyOption,
    ShiftPresetOption,
} from '@/types/appointment_organizer';

const props = withDefaults(
    defineProps<{
        open: boolean;
        defaultDate: string;
        availableHealthCenters: OrganizerHealthCenterOption[];
        availableBranches: OrganizerBranchOption[];
        availableSpecialties: OrganizerSpecialtyOption[];
        availableDoctors: OrganizerDoctorOption[];
        availablePeriods: OrganizerOption[];
        availableShiftPresets: ShiftPresetOption[];
        lockedDoctorId?: number | null;
    }>(),
    {
        lockedDoctorId: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    success: [];
}>();

const NONE_VALUE = '__none__';

const TIME_OPTIONS = computed<Array<{ value: string; label: string }>>(() => {
    const opts = [];

    for (let h = 6; h <= 21; h++) {
        for (const m of [0, 30]) {
            const hh = String(h).padStart(2, '0');
            const mm = String(m).padStart(2, '0');
            const ampm = h >= 12 ? 'PM' : 'AM';
            const displayH = h % 12 === 0 ? 12 : h % 12;
            opts.push({
                value: `${hh}:${mm}`,
                label: `${displayH}:${mm} ${ampm}`,
            });
        }
    }

    return opts;
});

const WEEK_DAYS = [
    { iso: 1, short: 'Lun', weekend: false },
    { iso: 2, short: 'Mar', weekend: false },
    { iso: 3, short: 'Mié', weekend: false },
    { iso: 4, short: 'Jue', weekend: false },
    { iso: 5, short: 'Vie', weekend: false },
    { iso: 6, short: 'Sáb', weekend: true },
    { iso: 7, short: 'Dom', weekend: true },
];

const hasBreak = ref(true);
const availableRooms = ref<AvailableConsultingRoomOption[]>([]);
const occupiedRooms = ref<AvailableConsultingRoomOption[]>([]);
const occupiedRoomsCount = ref(0);
const totalActiveRooms = ref(0);
const loadingRooms = ref(false);
const roomResetNotice = ref<string | null>(null);
const roomsLoadError = ref<string | null>(null);

let roomAbortController: AbortController | null = null;
let roomDebounceTimer: ReturnType<typeof setTimeout> | null = null;
let roomRequestSeq = 0;

const form = useForm<{
    health_center_id: string;
    ambulatory_id: string;
    medical_specialty_id: string;
    doctor_id: string;
    consulting_room_id: string;
    period_type: string;
    start_date: string;
    shift_preset: string;
    start_time: string;
    end_time: string;
    break_start_time: string;
    break_end_time: string;
    patients_per_hour: number;
    visibility: 'public' | 'private';
    appointment_modality: AppointmentModalityValue;
    modality_preset:
        | '100_percent'
        | 'split_50'
        | 'morning_video'
        | 'afternoon_video'
        | 'custom';
    secondary_modality: AppointmentModalityValue;
    slot_modalities: Record<string, AppointmentModalityValue>;
    work_days: number[];
    notes: string;
}>({
    health_center_id: '',
    ambulatory_id: '',
    medical_specialty_id: '',
    doctor_id: '',
    consulting_room_id: NONE_VALUE,
    period_type: 'weekly',
    start_date: props.defaultDate,
    shift_preset: 'full_day',
    start_time: '08:00',
    end_time: '16:00',
    break_start_time: '12:00',
    break_end_time: '13:00',
    patients_per_hour: 2,
    visibility: 'public',
    appointment_modality: 'in_person',
    modality_preset: '100_percent',
    secondary_modality: 'video',
    slot_modalities: {},
    work_days: [1, 2, 3, 4, 5],
    notes: '',
});

function autoPreselectSingleRoom(): void {
    if (
        !requiresPhysicalSpace.value ||
        form.consulting_room_id !== NONE_VALUE ||
        availableRooms.value.length !== 1
    ) {
        return;
    }

    const onlyRoom = availableRooms.value[0];
    form.consulting_room_id = String(
        onlyRoom.id ?? `space:${onlyRoom.facilitySpaceId}`,
    );
}

async function fetchAvailableRooms(): Promise<void> {
    if (!props.open || !form.start_date || !form.start_time || !form.end_time) {
        return;
    }

    if (roomAbortController) {
        roomAbortController.abort();
    }

    roomAbortController = new AbortController();
    const seq = ++roomRequestSeq;
    loadingRooms.value = true;
    roomsLoadError.value = null;

    const params = new URLSearchParams({
        start_date: form.start_date,
        period_type: form.period_type,
        start_time: form.start_time,
        end_time: form.end_time,
        work_days: form.work_days.join(','),
    });

    if (form.health_center_id !== '') {
        params.set('health_center_id', form.health_center_id);
    }

    if (form.ambulatory_id !== '') {
        params.set('ambulatory_id', form.ambulatory_id);
    }

    if (hasBreak.value && form.break_start_time && form.break_end_time) {
        params.set('break_start_time', form.break_start_time);
        params.set('break_end_time', form.break_end_time);
    }

    if (form.medical_specialty_id !== '') {
        params.set('medical_specialty_id', form.medical_specialty_id);
    }

    if (form.doctor_id !== '') {
        params.set('doctor_id', form.doctor_id);
    }

    try {
        const response = await fetch(
            `${availableConsultingRoomsRoute().url}?${params.toString()}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: roomAbortController.signal,
            },
        );

        if (!response.ok || seq !== roomRequestSeq) {
            if (seq === roomRequestSeq && !response.ok) {
                roomsLoadError.value =
                    'No se pudieron cargar los consultorios disponibles. Intenta nuevamente.';
            }

            return;
        }

        const payload =
            (await response.json()) as AvailableConsultingRoomsResponse;
        availableRooms.value = payload.rooms ?? [];
        occupiedRooms.value = payload.occupiedRooms ?? [];
        occupiedRoomsCount.value = Number(payload.occupiedCount ?? 0);
        totalActiveRooms.value = Number(payload.totalActive ?? 0);

        if (
            form.consulting_room_id !== NONE_VALUE &&
            !availableRooms.value.some(
                (room) =>
                    String(room.id ?? `space:${room.facilitySpaceId}`) ===
                    form.consulting_room_id,
            )
        ) {
            form.consulting_room_id = NONE_VALUE;
            roomResetNotice.value =
                'El espacio elegido ya está ocupado o dejó de estar disponible en esta sucursal/horario y fue restablecido.';
        }

        autoPreselectSingleRoom();
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        if (seq === roomRequestSeq) {
            roomsLoadError.value =
                'No se pudieron cargar los consultorios disponibles. Intenta nuevamente.';
        }
    } finally {
        if (seq === roomRequestSeq) {
            loadingRooms.value = false;
        }
    }
}

function scheduleFetchAvailableRooms(immediate = false): void {
    if (roomDebounceTimer) {
        clearTimeout(roomDebounceTimer);
        roomDebounceTimer = null;
    }

    if (immediate) {
        void fetchAvailableRooms();

        return;
    }

    roomDebounceTimer = setTimeout(() => {
        void fetchAvailableRooms();
    }, 150);
}

onBeforeUnmount(() => {
    if (roomDebounceTimer) {
        clearTimeout(roomDebounceTimer);
    }

    if (roomAbortController) {
        roomAbortController.abort();
    }
});

const lockedDoctor = computed<OrganizerDoctorOption | null>(() => {
    if (!props.lockedDoctorId) {
        return null;
    }

    return (
        props.availableDoctors.find((d) => d.id === props.lockedDoctorId) ??
        null
    );
});

const effectiveHealthCenters = computed<OrganizerHealthCenterOption[]>(() => {
    if (!lockedDoctor.value) {
        return props.availableHealthCenters;
    }

    const centerSet = new Set(lockedDoctor.value.healthCenterIds);

    return props.availableHealthCenters.filter((c) => centerSet.has(c.id));
});

const selectedHealthCenter = computed<OrganizerHealthCenterOption | null>(() => {
    if (form.health_center_id === '') {
        return null;
    }

    const centerId = Number(form.health_center_id);

    return (
        effectiveHealthCenters.value.find((c) => c.id === centerId) ?? null
    );
});

const filteredBranches = computed<OrganizerBranchOption[]>(() => {
    if (form.health_center_id === '') {
        return [];
    }

    const centerId = Number(form.health_center_id);

    return props.availableBranches.filter((b) => {
        if (b.healthCenterId !== centerId) {
            return false;
        }

        if (
            lockedDoctor.value &&
            !lockedDoctor.value.ambulatoryIds.includes(b.id)
        ) {
            return false;
        }

        return true;
    });
});

const selectedBranch = computed<OrganizerBranchOption | null>(() => {
    if (form.ambulatory_id === '') {
        return null;
    }

    const branchId = Number(form.ambulatory_id);

    return filteredBranches.value.find((b) => b.id === branchId) ?? null;
});

const filteredSpecialties = computed<OrganizerSpecialtyOption[]>(() => {
    if (form.ambulatory_id === '' || !selectedBranch.value) {
        return [];
    }

    const branchSpecSet = new Set(selectedBranch.value.specialtyIds);
    const doctorBranchSpecs = lockedDoctor.value
        ? new Set(
              lockedDoctor.value.specialtiesByBranch?.[
                  selectedBranch.value.id
              ] ?? lockedDoctor.value.specialtyIds,
          )
        : null;

    return props.availableSpecialties.filter(
        (s) =>
            branchSpecSet.has(s.id) &&
            (doctorBranchSpecs === null || doctorBranchSpecs.has(s.id)),
    );
});

const selectedSpecialty = computed<OrganizerSpecialtyOption | null>(() => {
    if (form.medical_specialty_id === '') {
        return null;
    }

    const specId = Number(form.medical_specialty_id);

    return filteredSpecialties.value.find((s) => s.id === specId) ?? null;
});

const filteredDoctors = computed<OrganizerDoctorOption[]>(() => {
    if (
        form.medical_specialty_id === '' ||
        form.ambulatory_id === '' ||
        !selectedBranch.value
    ) {
        return [];
    }

    const specId = Number(form.medical_specialty_id);
    const branchId = selectedBranch.value.id;

    return props.availableDoctors.filter((d) => {
        if (lockedDoctor.value && d.id !== lockedDoctor.value.id) {
            return false;
        }

        if (!d.ambulatoryIds.includes(branchId)) {
            return false;
        }

        const branchSpecialties =
            d.specialtiesByBranch?.[branchId] ?? d.specialtyIds;

        return branchSpecialties.includes(specId);
    });
});

const selectedDoctor = computed<OrganizerDoctorOption | null>(() => {
    if (form.doctor_id === '') {
        return null;
    }

    const docId = Number(form.doctor_id);

    return filteredDoctors.value.find((d) => d.id === docId) ?? null;
});

const isAssignmentComplete = computed<boolean>(
    () =>
        selectedHealthCenter.value !== null &&
        selectedBranch.value !== null &&
        selectedSpecialty.value !== null &&
        selectedDoctor.value !== null,
);

const isHealthCenterAutoResolved = computed<boolean>(
    () =>
        effectiveHealthCenters.value.length === 1 &&
        selectedHealthCenter.value !== null,
);

const isBranchAutoResolved = computed<boolean>(
    () =>
        filteredBranches.value.length === 1 && selectedBranch.value !== null,
);

const isSpecialtyAutoResolved = computed<boolean>(
    () =>
        filteredSpecialties.value.length === 1 &&
        selectedSpecialty.value !== null,
);

const isDoctorLockedByPersonalMode = computed<boolean>(() =>
    Boolean(props.lockedDoctorId && lockedDoctor.value),
);

const isDoctorAutoResolved = computed<boolean>(
    () =>
        isDoctorLockedByPersonalMode.value ||
        (filteredDoctors.value.length === 1 && selectedDoctor.value !== null),
);

type ResolvedContextItem = {
    key: 'health_center' | 'branch' | 'specialty' | 'doctor';
    label: string;
    value: string;
    locked?: boolean;
};

const resolvedContextItems = computed<ResolvedContextItem[]>(() => {
    const items: ResolvedContextItem[] = [];

    if (isHealthCenterAutoResolved.value && selectedHealthCenter.value) {
        items.push({
            key: 'health_center',
            label: 'Centro de salud',
            value: selectedHealthCenter.value.name,
        });
    }

    if (isBranchAutoResolved.value && selectedBranch.value) {
        items.push({
            key: 'branch',
            label: 'Sucursal',
            value: selectedBranch.value.name,
        });
    }

    if (isSpecialtyAutoResolved.value && selectedSpecialty.value) {
        items.push({
            key: 'specialty',
            label: 'Especialidad',
            value: selectedSpecialty.value.name,
        });
    }

    if (isDoctorAutoResolved.value) {
        const docName =
            selectedDoctor.value?.name ?? lockedDoctor.value?.name ?? null;

        if (docName) {
            items.push({
                key: 'doctor',
                label: 'Doctor',
                value: docName,
                locked: isDoctorLockedByPersonalMode.value,
            });
        }
    }

    return items;
});

const hasManualAssignmentStep = computed<boolean>(
    () =>
        !isHealthCenterAutoResolved.value ||
        !isBranchAutoResolved.value ||
        !isSpecialtyAutoResolved.value ||
        !isDoctorAutoResolved.value,
);

function syncAssignmentCascade(): void {
    if (
        form.health_center_id !== '' &&
        !effectiveHealthCenters.value.some(
            (c) => String(c.id) === form.health_center_id,
        )
    ) {
        form.health_center_id = '';
    }

    if (
        form.health_center_id === '' &&
        effectiveHealthCenters.value.length === 1
    ) {
        form.health_center_id = String(effectiveHealthCenters.value[0].id);
    }

    if (
        form.ambulatory_id !== '' &&
        !filteredBranches.value.some((b) => String(b.id) === form.ambulatory_id)
    ) {
        form.ambulatory_id = '';
    }

    if (form.ambulatory_id === '' && filteredBranches.value.length === 1) {
        form.ambulatory_id = String(filteredBranches.value[0].id);
    }

    if (
        form.medical_specialty_id !== '' &&
        !filteredSpecialties.value.some(
            (s) => String(s.id) === form.medical_specialty_id,
        )
    ) {
        form.medical_specialty_id = '';
    }

    if (
        form.medical_specialty_id === '' &&
        filteredSpecialties.value.length === 1
    ) {
        form.medical_specialty_id = String(filteredSpecialties.value[0].id);
    }

    if (
        form.doctor_id !== '' &&
        !filteredDoctors.value.some((d) => String(d.id) === form.doctor_id)
    ) {
        form.doctor_id = '';
    }

    if (
        lockedDoctor.value &&
        filteredDoctors.value.some((d) => d.id === lockedDoctor.value?.id)
    ) {
        form.doctor_id = String(lockedDoctor.value.id);
    } else if (form.doctor_id === '' && filteredDoctors.value.length === 1) {
        form.doctor_id = String(filteredDoctors.value[0].id);
    }
}

watch(
    () => [props.open, props.lockedDoctorId] as const,
    ([isOpen]) => {
        if (isOpen) {
            form.clearErrors();
            roomResetNotice.value = null;
            roomsLoadError.value = null;
            form.start_date = props.defaultDate;
            syncAssignmentCascade();
            void nextTick(() => {
                if (props.open) {
                    scheduleFetchAvailableRooms(true);
                }
            });
        }
    },
);

watch(
    () =>
        [
            form.health_center_id,
            form.ambulatory_id,
            form.start_date,
            form.period_type,
            form.start_time,
            form.end_time,
            hasBreak.value,
            form.break_start_time,
            form.break_end_time,
            form.work_days.join(','),
            form.medical_specialty_id,
            form.doctor_id,
        ] as const,
    () => {
        if (props.open) {
            scheduleFetchAvailableRooms(false);
        }
    },
);

watch(
    () => form.consulting_room_id,
    (val) => {
        if (val !== NONE_VALUE) {
            roomResetNotice.value = null;
        }
    },
);

watch(
    () => form.health_center_id,
    () => {
        if (
            form.ambulatory_id !== '' &&
            !filteredBranches.value.some(
                (b) => String(b.id) === form.ambulatory_id,
            )
        ) {
            form.ambulatory_id =
                filteredBranches.value.length === 1
                    ? String(filteredBranches.value[0].id)
                    : '';
        } else if (
            form.ambulatory_id === '' &&
            filteredBranches.value.length === 1
        ) {
            form.ambulatory_id = String(filteredBranches.value[0].id);
        }
    },
);

watch(
    () => form.ambulatory_id,
    () => {
        if (
            form.medical_specialty_id !== '' &&
            !filteredSpecialties.value.some(
                (s) => String(s.id) === form.medical_specialty_id,
            )
        ) {
            form.medical_specialty_id =
                filteredSpecialties.value.length === 1
                    ? String(filteredSpecialties.value[0].id)
                    : '';
        } else if (
            form.medical_specialty_id === '' &&
            filteredSpecialties.value.length === 1
        ) {
            form.medical_specialty_id = String(
                filteredSpecialties.value[0].id,
            );
        }
    },
);

watch(
    () => [form.medical_specialty_id, filteredDoctors.value] as const,
    () => {
        if (
            form.doctor_id !== '' &&
            !filteredDoctors.value.some((d) => String(d.id) === form.doctor_id)
        ) {
            form.doctor_id =
                filteredDoctors.value.length === 1
                    ? String(filteredDoctors.value[0].id)
                    : '';
        } else if (
            form.doctor_id === '' &&
            filteredDoctors.value.length === 1
        ) {
            form.doctor_id = String(filteredDoctors.value[0].id);
        }
    },
);

function resolveSpecialtyMeta(specialty: OrganizerSpecialtyOption): {
    icon: Component;
    subtitle: string;
} {
    const normalized = specialty.name
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

    if (normalized.includes('cardio')) {
        return { icon: Heart, subtitle: 'Corazón' };
    }

    if (normalized.includes('derma')) {
        return { icon: Smile, subtitle: 'Piel' };
    }

    if (normalized.includes('pediat')) {
        return { icon: Baby, subtitle: 'Niños' };
    }

    if (normalized.includes('trauma') || normalized.includes('ortoped')) {
        return { icon: Bone, subtitle: 'Huesos' };
    }

    if (normalized.includes('oftalm')) {
        return { icon: Eye, subtitle: 'Ojos' };
    }

    if (normalized.includes('neuro')) {
        return { icon: Brain, subtitle: 'Cerebro' };
    }

    if (normalized.includes('ginec') || normalized.includes('obstet')) {
        return { icon: HeartPulse, subtitle: 'Salud femenina' };
    }

    if (normalized.includes('otorrino')) {
        return { icon: Ear, subtitle: 'Oído y garganta' };
    }

    if (normalized.includes('psiquiat') || normalized.includes('psicolog')) {
        return { icon: HeartHandshake, subtitle: 'Salud mental' };
    }

    if (normalized.includes('cirug')) {
        return { icon: Scissors, subtitle: 'Quirúrgica' };
    }

    if (normalized.includes('odont')) {
        return { icon: Sparkles, subtitle: 'Salud dental' };
    }

    if (normalized.includes('oncolog') || normalized.includes('urgenc')) {
        return { icon: ShieldPlus, subtitle: 'Atención especializada' };
    }

    if (normalized.includes('patolog') || normalized.includes('laborat')) {
        return { icon: Microscope, subtitle: 'Diagnóstico' };
    }

    if (normalized.includes('interna')) {
        return { icon: Activity, subtitle: 'Medicina clínica' };
    }

    if (normalized.includes('endocrin') || normalized.includes('alerg')) {
        return { icon: Pill, subtitle: 'Clínica' };
    }

    const fallbackSubtitle = specialty.description?.trim()
        ? specialty.description.trim()
        : 'Especialidad médica';

    return { icon: Stethoscope, subtitle: fallbackSubtitle };
}

const healthCenterCarouselItems = computed<CarouselCardItem[]>(() =>
    effectiveHealthCenters.value.map((center, index) => ({
        value: String(center.id),
        title: center.name,
        subtitle: center.centerTypeLabel || 'Centro de salud',
        searchText: `${center.centerTypeLabel} ${center.description ?? ''}`,
        imageUrl: center.imageUrl,
        icon: Hospital,
        tintIndex: index,
        isAvatar: false,
    })),
);

const healthCentersBadgeText = computed<string>(() => {
    const count = effectiveHealthCenters.value.length;

    return count === 1 ? '1 centro' : `${count} centros`;
});

const branchCarouselItems = computed<CarouselCardItem[]>(() =>
    filteredBranches.value.map((branch, index) => ({
        value: String(branch.id),
        title: branch.name,
        subtitle:
            branch.description?.trim() ||
            branch.healthCenterName ||
            'Sucursal activa',
        searchText: `${branch.healthCenterName} ${branch.description ?? ''}`,
        imageUrl: branch.imageUrl,
        icon: MapPin,
        tintIndex: index + 1,
        isAvatar: false,
    })),
);

const branchesBadgeText = computed<string>(() => {
    if (form.health_center_id === '') {
        return 'Elige un centro';
    }

    const count = filteredBranches.value.length;

    return count === 1 ? '1 sucursal' : `${count} sucursales`;
});

const branchEmptyMessage = computed<string>(() =>
    form.health_center_id === ''
        ? 'Primero selecciona un centro de salud para ver sus sucursales.'
        : 'Este centro de salud no tiene sucursales activas disponibles.',
);

const specialtyCarouselItems = computed<CarouselCardItem[]>(() =>
    filteredSpecialties.value.map((spec, index) => {
        const meta = resolveSpecialtyMeta(spec);

        return {
            value: String(spec.id),
            title: spec.name,
            subtitle: meta.subtitle,
            searchText: spec.description ?? '',
            imageUrl: spec.imageUrl,
            icon: meta.icon,
            tintIndex: index,
            isAvatar: false,
        };
    }),
);

const specialtiesBadgeText = computed<string>(() => {
    if (form.ambulatory_id === '') {
        return 'Elige sucursal';
    }

    const count = filteredSpecialties.value.length;

    return count === 1 ? '1 especialidad' : `${count} especialidades`;
});

const specialtyEmptyMessage = computed<string>(() =>
    form.ambulatory_id === ''
        ? 'Primero selecciona una sucursal para ver sus especialidades.'
        : 'No se encontraron especialidades activas para esta sucursal.',
);

const doctorCarouselItems = computed<CarouselCardItem[]>(() =>
    filteredDoctors.value.map((doc, index) => ({
        value: String(doc.id),
        title: doc.name,
        subtitle:
            selectedSpecialty.value?.name ??
            doc.specialtyNames?.[0] ??
            doc.licenseNumber ??
            'Médico especialista',
        searchText: `${(doc.specialtyNames ?? []).join(' ')} ${doc.licenseNumber ?? ''}`,
        imageUrl: doc.photoUrl,
        initials: getInitials(doc.name),
        tintIndex: index + 2,
        isAvatar: true,
    })),
);

const doctorsBadgeText = computed<string>(() => {
    if (form.medical_specialty_id === '') {
        return 'Elige especialidad';
    }

    const count = filteredDoctors.value.length;

    return count === 1 ? '1 doctor' : `${count} doctores`;
});

const doctorEmptyMessage = computed<string>(() =>
    form.medical_specialty_id === ''
        ? 'Primero selecciona una especialidad para elegir el doctor.'
        : 'No hay doctores activos vinculados a esta sucursal y especialidad.',
);

function applyShiftPreset(presetValue: string): void {
    form.shift_preset = presetValue;
    const preset = props.availableShiftPresets.find(
        (p) => p.value === presetValue,
    );

    if (!preset) {
        return;
    }

    form.start_time = preset.startTime;
    form.end_time = preset.endTime;

    if (preset.breakStartTime && preset.breakEndTime) {
        hasBreak.value = true;
        form.break_start_time = preset.breakStartTime;
        form.break_end_time = preset.breakEndTime;
    } else {
        hasBreak.value = false;
        form.break_start_time = '';
        form.break_end_time = '';
    }
}

function toggleWorkDay(iso: number): void {
    if (form.work_days.includes(iso)) {
        if (form.work_days.length > 1) {
            form.work_days = form.work_days.filter((d) => d !== iso);
        }
    } else {
        form.work_days = [...form.work_days, iso].sort((a, b) => a - b);
    }
}

function toMinutes(time: string): number {
    if (!time) {
return 0;
}

    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
}

type DailyTurnPreviewItem = {
    queueNumber: number;
    startMin: number;
    shift: 'morning' | 'afternoon';
    modality: AppointmentModalityValue;
};

const dailyTurnWindows = computed<
    Array<{ queueNumber: number; startMin: number; shift: 'morning' | 'afternoon' }>
>(() => {
    const start = toMinutes(form.start_time);
    const end = toMinutes(form.end_time);

    if (end <= start) {
return [];
}

    const step = form.patients_per_hour === 2 ? 30 : 60;
    const brkStart = hasBreak.value ? toMinutes(form.break_start_time) : null;
    const brkEnd = hasBreak.value ? toMinutes(form.break_end_time) : null;

    const list: Array<{
        queueNumber: number;
        startMin: number;
        shift: 'morning' | 'afternoon';
    }> = [];
    let cursor = start;

    while (cursor + step <= end) {
        const next = cursor + step;

        if (
            brkStart !== null &&
            brkEnd !== null &&
            brkEnd > brkStart &&
            cursor < brkEnd &&
            next > brkStart
        ) {
            cursor = brkEnd;
            continue;
        }

        list.push({
            queueNumber: list.length + 1,
            startMin: cursor,
            shift: cursor < 720 ? 'morning' : 'afternoon',
        });
        cursor = next;
    }

    return list;
});

const slotsPerDayPreview = computed<number>(() => dailyTurnWindows.value.length);

function resolveTurnModalityPreview(
    queueNumber: number,
    total: number,
    startMin: number,
): AppointmentModalityValue {
    const explicit = form.slot_modalities[String(queueNumber)];

    if (explicit) {
        return explicit;
    }

    if (form.modality_preset === 'split_50') {
        const half = Math.ceil(total / 2);

        return queueNumber <= half
            ? form.appointment_modality
            : form.secondary_modality;
    }

    if (form.modality_preset === 'morning_video') {
        return startMin < 720 ? 'video' : form.appointment_modality;
    }

    if (form.modality_preset === 'afternoon_video') {
        return startMin >= 720 ? 'video' : form.appointment_modality;
    }

    return form.appointment_modality;
}

const dailyTurnsPreview = computed<DailyTurnPreviewItem[]>(() => {
    const total = dailyTurnWindows.value.length;

    return dailyTurnWindows.value.map((item) => ({
        ...item,
        modality: resolveTurnModalityPreview(
            item.queueNumber,
            total,
            item.startMin,
        ),
    }));
});

const modalityCountsPreview = computed(() => {
    const counts = { in_person: 0, video: 0, laboratory: 0 };

    for (const turn of dailyTurnsPreview.value) {
        counts[turn.modality] += 1;
    }

    return counts;
});

type ModalityPresetKey =
    | '100_in_person'
    | '100_video'
    | '100_laboratory'
    | 'split_50'
    | 'morning_video'
    | 'afternoon_video';

type ModalityPresetCardItem = {
    key: ModalityPresetKey;
    title: string;
    description: string;
    theme: 'mint' | 'video' | 'lab' | 'split' | 'morning' | 'afternoon';
};

type AssignmentSummaryKey = 'health_center' | 'branch' | 'specialty' | 'doctor';

type AssignmentSummaryCardItem = {
    key: AssignmentSummaryKey;
    label: string;
    value: string | null;
    icon: Component;
};

const activeModalityPreset = computed<ModalityPresetKey | null>(() => {
    if (form.modality_preset === '100_percent') {
        if (form.appointment_modality === 'video') {
            return '100_video';
        }

        if (form.appointment_modality === 'laboratory') {
            return '100_laboratory';
        }

        return '100_in_person';
    }

    if (
        form.modality_preset === 'split_50' ||
        form.modality_preset === 'morning_video' ||
        form.modality_preset === 'afternoon_video'
    ) {
        return form.modality_preset;
    }

    return null;
});

const hasMixedModalities = computed<boolean>(() => {
    const counts = modalityCountsPreview.value;
    let activeCount = 0;

    if (counts.in_person > 0) {
        activeCount += 1;
    }

    if (counts.video > 0) {
        activeCount += 1;
    }

    if (counts.laboratory > 0) {
        activeCount += 1;
    }

    return activeCount > 1;
});

function formatTurnRange(turns: Array<{ queueNumber: number }>): string | null {
    if (turns.length === 0) {
        return null;
    }

    if (turns.length === 1) {
        return `#${turns[0].queueNumber}`;
    }

    return `#${turns[0].queueNumber}–#${turns[turns.length - 1].queueNumber}`;
}

const modalityPresetCards = computed<ModalityPresetCardItem[]>(() => {
    const windows = dailyTurnWindows.value;
    const total = windows.length;
    const splitInPersonCount = Math.ceil(total / 2);
    const splitVideoCount = Math.max(0, total - splitInPersonCount);

    const morningTurns = windows.filter((turn) => turn.shift === 'morning');
    const afternoonTurns = windows.filter((turn) => turn.shift === 'afternoon');
    const morningRange = formatTurnRange(morningTurns);
    const afternoonRange = formatTurnRange(afternoonTurns);

    let morningVideoDesc = 'Sin turnos de mañana (todo presencial)';

    if (morningRange && afternoonRange) {
        morningVideoDesc = `Turnos ${morningRange} online, resto presencial`;
    } else if (morningRange) {
        morningVideoDesc = `Turnos ${morningRange} online (toda la jornada)`;
    }

    let afternoonVideoDesc = 'Sin turnos de tarde (todo presencial)';

    if (morningRange && afternoonRange) {
        afternoonVideoDesc = `Turnos ${morningRange} presencial, tarde online`;
    } else if (afternoonRange) {
        afternoonVideoDesc = `Turnos ${afternoonRange} online (toda la jornada)`;
    }

    return [
        {
            key: '100_in_person',
            title: '100% Presencial',
            description:
                total === 1
                    ? 'El turno en consultorio'
                    : `Los ${total} turnos en consultorio`,
            theme: 'mint',
        },
        {
            key: '100_video',
            title: '100% Videollamada',
            description: 'Toda la jornada remota online',
            theme: 'video',
        },
        {
            key: '100_laboratory',
            title: '100% Laboratorio',
            description: 'Entrega y revisión de exámenes',
            theme: 'lab',
        },
        {
            key: 'split_50',
            title: '50% Presencial / 50% Video',
            description: `${splitInPersonCount} en consultorio y ${splitVideoCount} online`,
            theme: 'split',
        },
        {
            key: 'morning_video',
            title: 'Solo mañana Video',
            description: morningVideoDesc,
            theme: 'morning',
        },
        {
            key: 'afternoon_video',
            title: 'Solo tarde Video',
            description: afternoonVideoDesc,
            theme: 'afternoon',
        },
    ];
});

const assignmentSummaryCards = computed<AssignmentSummaryCardItem[]>(() => [
    {
        key: 'health_center',
        label: 'Centro médico',
        value: selectedHealthCenter.value?.name ?? null,
        icon: Hospital,
    },
    {
        key: 'branch',
        label: 'Sucursal',
        value: selectedBranch.value?.name ?? null,
        icon: MapPin,
    },
    {
        key: 'specialty',
        label: 'Especialidad médica',
        value: selectedSpecialty.value?.name ?? null,
        icon: selectedSpecialty.value
            ? resolveSpecialtyMeta(selectedSpecialty.value).icon
            : Clock,
    },
    {
        key: 'doctor',
        label: 'Doctor asignado',
        value: selectedDoctor.value?.name ?? null,
        icon: UserRound,
    },
]);

function focusAssignmentStep(targetKey: AssignmentSummaryKey): void {
    const stepOrder: Array<{
        key: AssignmentSummaryKey;
        inputId: string;
        completed: boolean;
    }> = [
        {
            key: 'health_center',
            inputId: 'schedule-health-center-search',
            completed: selectedHealthCenter.value !== null,
        },
        {
            key: 'branch',
            inputId: 'schedule-branch-search',
            completed: selectedBranch.value !== null,
        },
        {
            key: 'specialty',
            inputId: 'schedule-specialty-search',
            completed: selectedSpecialty.value !== null,
        },
        {
            key: 'doctor',
            inputId: 'schedule-doctor-search',
            completed: selectedDoctor.value !== null,
        },
    ];

    const targetIndex = stepOrder.findIndex((step) => step.key === targetKey);
    const candidates = stepOrder.slice(0, targetIndex + 1);
    const nextPending =
        candidates.find((step) => !step.completed) ?? stepOrder[targetIndex];

    if (!nextPending || typeof document === 'undefined') {
        return;
    }

    const inputEl = document.getElementById(nextPending.inputId);

    if (!inputEl) {
        return;
    }

    const prefersReducedMotion =
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    inputEl.scrollIntoView({
        behavior: prefersReducedMotion ? 'auto' : 'smooth',
        block: 'center',
    });
    inputEl.focus({ preventScroll: true });
}

function applyModalityPreset(preset: ModalityPresetKey): void {
    form.slot_modalities = {};

    if (preset === '100_in_person') {
        form.appointment_modality = 'in_person';
        form.modality_preset = '100_percent';
    } else if (preset === '100_video') {
        form.appointment_modality = 'video';
        form.modality_preset = '100_percent';
    } else if (preset === '100_laboratory') {
        form.appointment_modality = 'laboratory';
        form.modality_preset = '100_percent';
    } else if (preset === 'split_50') {
        form.appointment_modality = 'in_person';
        form.secondary_modality = 'video';
        form.modality_preset = 'split_50';
    } else if (preset === 'morning_video') {
        form.appointment_modality = 'in_person';
        form.secondary_modality = 'video';
        form.modality_preset = 'morning_video';
    } else if (preset === 'afternoon_video') {
        form.appointment_modality = 'in_person';
        form.secondary_modality = 'video';
        form.modality_preset = 'afternoon_video';
    }
}

function cycleTurnModality(turn: DailyTurnPreviewItem): void {
    const order: AppointmentModalityValue[] = [
        'in_person',
        'video',
        'laboratory',
    ];
    const nextIdx = (order.indexOf(turn.modality) + 1) % order.length;
    const nextModality = order[nextIdx];

    const updated: Record<string, AppointmentModalityValue> = {};

    for (const item of dailyTurnsPreview.value) {
        updated[String(item.queueNumber)] =
            item.queueNumber === turn.queueNumber
                ? nextModality
                : item.modality;
    }

    form.modality_preset = 'custom';
    form.slot_modalities = updated;
}

function modalityDisplayLabel(modality: AppointmentModalityValue): string {
    if (modality === 'video') {
        return 'Videollamada';
    }

    if (modality === 'laboratory') {
        return 'Laboratorio';
    }

    return 'Presencial';
}

const requiresPhysicalSpace = computed<boolean>(
    () =>
        modalityCountsPreview.value.in_person +
            modalityCountsPreview.value.laboratory >
        0,
);

watch(requiresPhysicalSpace, (needsSpace) => {
    if (needsSpace) {
        autoPreselectSingleRoom();
    }
});

function resolveSelectedSpacePayload(rawValue: string): {
    consulting_room_id: string;
    facility_space_id: string;
} {
    if (!rawValue || rawValue === NONE_VALUE) {
        return { consulting_room_id: '', facility_space_id: '' };
    }

    const match = availableRooms.value.find(
        (room) => String(room.id ?? `space:${room.facilitySpaceId}`) === rawValue,
    );

    return {
        consulting_room_id: match?.id ? String(match.id) : '',
        facility_space_id: match?.facilitySpaceId
            ? String(match.facilitySpaceId)
            : '',
    };
}

function submit(): void {
    const computedMap: Record<string, AppointmentModalityValue> = {};

    for (const turn of dailyTurnsPreview.value) {
        computedMap[String(turn.queueNumber)] = turn.modality;
    }

    const spacePayload = resolveSelectedSpacePayload(form.consulting_room_id);

    form.transform((data) => ({
        ...data,
        consulting_room_id: spacePayload.consulting_room_id,
        facility_space_id: spacePayload.facility_space_id,
        break_start_time: hasBreak.value ? data.break_start_time : '',
        break_end_time: hasBreak.value ? data.break_end_time : '',
        slot_modalities: computedMap,
    })).post(storeScheduleRoute().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('notes');
            form.slot_modalities = {};
            form.modality_preset = '100_percent';
            form.appointment_modality = 'in_person';
            form.consulting_room_id = NONE_VALUE;
            roomResetNotice.value = null;
            emit('success');
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="schedule-sheet-content overflow-y-auto">
            <SheetHeader>
                <SheetTitle>Nueva Agenda de Citas</SheetTitle>
                <SheetDescription>
                    {{
                        hasManualAssignmentStep
                            ? 'Completa los campos pendientes para la asignación; luego elige el espacio físico disponible (si aplica) y define período, turno, descanso y cupos.'
                            : 'La asignación ya está preseleccionada para esta agenda. Elige el espacio físico disponible (si aplica) y define período, turno, descanso y cupos.'
                    }}
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-4 px-4 pt-3" @submit.prevent="submit">
                <!-- 1. Asignación y Espacio Físico -->
                <div class="d-flex flex-column gap-3">
                    <h3
                        class="clinic-text-sm fw-semibold text-body border-bottom border-secondary-subtle pb-2 mb-0"
                    >
                        1. Asignación y Espacio Físico
                    </h3>

                    <!-- Resumen compacto de valores auto-resueltos / bloqueados -->
                    <div
                        v-if="resolvedContextItems.length > 0"
                        class="schedule-context-card d-flex flex-column gap-2"
                        aria-label="Asignación preseleccionada"
                    >
                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                        >
                            <span class="clinic-text-xs fw-semibold text-body">
                                {{
                                    hasManualAssignmentStep
                                        ? 'Preseleccionado automáticamente'
                                        : 'Asignación preseleccionada'
                                }}
                            </span>
                            <span
                                v-if="isDoctorLockedByPersonalMode"
                                class="schedule-context-badge"
                            >
                                <Lock :size="12" aria-hidden="true" />
                                <span>Agenda personal</span>
                            </span>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <span
                                v-for="item in resolvedContextItems"
                                :key="item.key"
                                class="schedule-context-pill"
                                :class="{ 'is-locked': item.locked }"
                            >
                                <Lock
                                    v-if="item.locked"
                                    :size="11"
                                    aria-hidden="true"
                                />
                                <span class="schedule-context-pill-label">
                                    {{ item.label }}:
                                </span>
                                <span class="fw-semibold">
                                    {{ item.value }}
                                </span>
                            </span>
                        </div>

                        <InputError
                            v-if="isHealthCenterAutoResolved"
                            :message="form.errors.health_center_id"
                        />
                        <InputError
                            v-if="isBranchAutoResolved"
                            :message="form.errors.ambulatory_id"
                        />
                        <InputError
                            v-if="isSpecialtyAutoResolved"
                            :message="form.errors.medical_specialty_id"
                        />
                        <InputError
                            v-if="isDoctorAutoResolved"
                            :message="form.errors.doctor_id"
                        />
                    </div>

                    <div
                        v-if="hasManualAssignmentStep"
                        class="schedule-carousel-stack d-flex flex-column gap-3"
                    >
                        <!-- Centro de Salud -->
                        <div
                            v-if="!isHealthCenterAutoResolved"
                            class="schedule-carousel-item d-flex flex-column gap-1"
                        >
                            <SelectableCardCarousel
                                v-model="form.health_center_id"
                                :items="healthCenterCarouselItems"
                                label="Centro de salud"
                                :required="true"
                                input-id="schedule-health-center-search"
                                search-placeholder="Buscar centro de salud..."
                                empty-message="No hay centros de salud activos disponibles."
                                :badge-text="healthCentersBadgeText"
                            />
                            <InputError :message="form.errors.health_center_id" />
                        </div>

                        <!-- Sucursal -->
                        <div
                            v-if="!isBranchAutoResolved"
                            class="schedule-carousel-item d-flex flex-column gap-1"
                        >
                            <SelectableCardCarousel
                                v-model="form.ambulatory_id"
                                :items="branchCarouselItems"
                                label="Sucursal"
                                :required="true"
                                input-id="schedule-branch-search"
                                search-placeholder="Buscar sucursal..."
                                :empty-message="branchEmptyMessage"
                                :badge-text="branchesBadgeText"
                            />
                            <InputError :message="form.errors.ambulatory_id" />
                        </div>

                        <!-- Especialidad Médica -->
                        <div
                            v-if="!isSpecialtyAutoResolved"
                            class="schedule-carousel-item d-flex flex-column gap-1"
                        >
                            <SelectableCardCarousel
                                v-model="form.medical_specialty_id"
                                :items="specialtyCarouselItems"
                                label="Especialidad médica"
                                :required="true"
                                input-id="schedule-specialty-search"
                                search-placeholder="Buscar especialidad..."
                                :empty-message="specialtyEmptyMessage"
                                :badge-text="specialtiesBadgeText"
                            />
                            <InputError
                                :message="form.errors.medical_specialty_id"
                            />
                        </div>

                        <!-- Doctor -->
                        <div
                            v-if="!isDoctorAutoResolved"
                            class="schedule-carousel-item d-flex flex-column gap-1"
                        >
                            <SelectableCardCarousel
                                v-model="form.doctor_id"
                                :items="doctorCarouselItems"
                                label="Doctor"
                                :required="true"
                                input-id="schedule-doctor-search"
                                search-placeholder="Buscar doctor o matrícula..."
                                :empty-message="doctorEmptyMessage"
                                :badge-text="doctorsBadgeText"
                            />
                            <InputError :message="form.errors.doctor_id" />
                        </div>
                    </div>

                    <div
                        :class="{
                            'border-top border-secondary-subtle pt-3':
                                hasManualAssignmentStep,
                        }"
                    >
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <Label for="schedule-room">
                                    Consultorio (disponibles)
                                </Label>
                                <span
                                    v-if="loadingRooms"
                                    class="d-inline-flex align-items-center gap-1 clinic-text-xs text-body-secondary"
                                >
                                    <Loader2 :size="12" class="schedule-spin" aria-hidden="true" />
                                    <span>Verificando...</span>
                                </span>
                                <span
                                    v-else-if="totalActiveRooms > 0"
                                    class="clinic-text-xs fw-medium clinic-tabular"
                                    :class="
                                        availableRooms.length === 0
                                            ? 'text-danger'
                                            : 'text-primary'
                                    "
                                >
                                    {{ availableRooms.length }}/{{
                                        totalActiveRooms
                                    }}
                                    libre(s)
                                </span>
                            </div>

                            <Select
                                v-model="form.consulting_room_id"
                                :disabled="loadingRooms || !form.ambulatory_id"
                            >
                                <SelectTrigger
                                    id="schedule-room"
                                    class="w-100"
                                >
                                    <SelectValue
                                        :placeholder="
                                            !form.ambulatory_id
                                                ? 'Seleccione primero una sucursal'
                                                : requiresPhysicalSpace
                                                  ? 'Seleccione consultorio, cubículo o laboratorio (obligatorio)'
                                                  : 'Opcional (100% videollamada)'
                                        "
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-if="!requiresPhysicalSpace"
                                        :value="NONE_VALUE"
                                    >
                                        Sin espacio físico (100% videollamada)
                                    </SelectItem>
                                    <SelectItem
                                        v-for="room in availableRooms"
                                        :key="String(room.id ?? `space:${room.facilitySpaceId}`)"
                                        :value="String(room.id ?? `space:${room.facilitySpaceId}`)"
                                    >
                                        <span class="d-inline-flex align-items-center gap-1 flex-wrap">
                                            <Building2
                                                :size="14"
                                                class="text-primary"
                                                aria-hidden="true"
                                            />
                                            <span class="font-monospace clinic-text-xs">
                                                {{ room.code }}
                                            </span>
                                            <span>· {{ room.name }}</span>
                                            <span
                                                v-if="room.spaceTypeLabel"
                                                class="badge bg-primary-subtle text-primary-emphasis clinic-text-xs"
                                            >
                                                {{ room.spaceTypeLabel }}
                                            </span>
                                            <span
                                                v-if="room.floorCode || room.floor"
                                                class="clinic-text-xs text-body-secondary"
                                            >
                                                ({{ room.floorCode || room.floor }})
                                            </span>
                                        </span>
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <p
                                v-if="roomsLoadError"
                                class="clinic-text-xs text-danger mb-0"
                                role="alert"
                            >
                                {{ roomsLoadError }}
                            </p>
                            <p
                                v-else-if="!requiresPhysicalSpace"
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                Agenda 100% videollamada: no requiere reservar
                                consultorio físico.
                            </p>
                            <p
                                v-else-if="roomResetNotice"
                                class="clinic-text-xs text-warning-emphasis mb-0"
                                role="alert"
                            >
                                {{ roomResetNotice }}
                            </p>
                            <p
                                v-else-if="
                                    !loadingRooms &&
                                    form.ambulatory_id &&
                                    totalActiveRooms > 0 &&
                                    availableRooms.length === 0
                                "
                                class="clinic-text-xs text-danger mb-0"
                                role="alert"
                            >
                                Todos los espacios agendables de esta sucursal
                                están ocupados en los días y horarios
                                seleccionados.
                            </p>
                            <p
                                v-else-if="
                                    !loadingRooms &&
                                    form.ambulatory_id &&
                                    totalActiveRooms === 0
                                "
                                class="clinic-text-xs text-warning-emphasis mb-0"
                            >
                                Esta sucursal aún no tiene consultorios,
                                cubículos o laboratorios activos y agendables.
                                Regístralos en Centros de Salud.
                            </p>

                            <div
                                v-if="!loadingRooms && occupiedRooms.length > 0"
                                class="rounded-3 border border-secondary-subtle bg-body-tertiary p-2 d-flex flex-column gap-1"
                                aria-label="Espacios ocupados en este horario"
                            >
                                <span
                                    class="clinic-text-xs fw-semibold text-body-secondary"
                                >
                                    Espacios ocupados (no disponibles en este
                                    turno):
                                </span>
                                <div
                                    v-for="occ in occupiedRooms"
                                    :key="`occ-${occ.facilitySpaceId ?? occ.id}-${occ.code}`"
                                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-2 py-1 rounded-2 bg-body opacity-75 border border-secondary-subtle"
                                    aria-disabled="true"
                                >
                                    <span class="clinic-text-xs text-body">
                                        <span class="font-monospace fw-semibold">{{ occ.code }}</span>
                                        · {{ occ.name }}
                                        <span v-if="occ.floorCode || occ.floor" class="text-body-secondary">
                                            ({{ occ.floorCode || occ.floor }})
                                        </span>
                                    </span>
                                    <span
                                        v-if="occ.conflict"
                                        class="clinic-text-xs text-danger-emphasis fw-medium clinic-tabular"
                                    >
                                        Ocupado por {{ occ.conflict.doctorName }}
                                        ({{ occ.conflict.startTime }}–{{ occ.conflict.endTime }})
                                    </span>
                                </div>
                            </div>
                            <InputError
                                :message="form.errors.consulting_room_id"
                            />
                        </div>
                    </div>
                </div>

                <!-- 2. Período y Días Laborables -->
                <div class="d-flex flex-column gap-3">
                    <h3
                        class="clinic-text-sm fw-semibold text-body border-bottom border-secondary-subtle pb-2 mb-0"
                    >
                        2. Período y Días Laborables
                    </h3>

                    <div class="row g-3">
                        <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                            <Label for="schedule-period">
                                Período de generación
                                <span class="text-danger">*</span>
                            </Label>
                            <Select v-model="form.period_type">
                                <SelectTrigger
                                    id="schedule-period"
                                    class="w-100"
                                >
                                    <SelectValue placeholder="Seleccione" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="period in availablePeriods"
                                        :key="period.value"
                                        :value="period.value"
                                    >
                                        {{ period.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.period_type" />
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                            <Label for="schedule-start-date">
                                Fecha de inicio
                                <span class="text-danger">*</span>
                            </Label>
                            <Input
                                id="schedule-start-date"
                                name="start_date"
                                type="date"
                                v-model="form.start_date"
                                required
                            />
                            <InputError :message="form.errors.start_date" />
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <Label class="mb-0">Días hábiles</Label>
                            <span class="clinic-text-xs text-body-secondary">
                                Lunes a Viernes por defecto · Fines de semana
                                opcionales
                            </span>
                        </div>
                        <div class="schedule-weekdays-grid">
                            <button
                                v-for="day in WEEK_DAYS"
                                :key="day.iso"
                                type="button"
                                class="schedule-day-btn"
                                :class="{
                                    'is-selected': form.work_days.includes(day.iso),
                                    'is-weekend': !form.work_days.includes(day.iso) && day.weekend,
                                }"
                                :aria-pressed="form.work_days.includes(day.iso)"
                                @click="toggleWorkDay(day.iso)"
                            >
                                {{ day.short }}
                            </button>
                        </div>
                        <InputError :message="form.errors.work_days" />
                    </div>
                </div>

                <!-- 3. Turno, Horario Base y Descanso -->
                <div class="d-flex flex-column gap-3">
                    <h3
                        class="clinic-text-sm fw-semibold text-body border-bottom border-secondary-subtle pb-2 mb-0"
                    >
                        3. Turno, Horario y Bloque de Descanso
                    </h3>

                    <div class="schedule-presets-grid">
                        <button
                            v-for="preset in availableShiftPresets"
                            :key="preset.value"
                            type="button"
                            class="schedule-option-btn"
                            :class="{
                                'is-selected': form.shift_preset === preset.value,
                            }"
                            :aria-pressed="form.shift_preset === preset.value"
                            @click="applyShiftPreset(preset.value)"
                        >
                            <p class="clinic-text-xs fw-semibold mb-0">
                                {{ preset.label }}
                            </p>
                            <p class="schedule-option-sub clinic-tabular mb-0">
                                {{ preset.startTime }} – {{ preset.endTime }}
                            </p>
                        </button>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                            <Label for="schedule-start-time">
                                Hora de inicio
                            </Label>
                            <Select v-model="form.start_time">
                                <SelectTrigger
                                    id="schedule-start-time"
                                    class="w-100"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="t in TIME_OPTIONS"
                                        :key="t.value"
                                        :value="t.value"
                                    >
                                        {{ t.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.start_time" />
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                            <Label for="schedule-end-time">Hora de fin</Label>
                            <Select v-model="form.end_time">
                                <SelectTrigger
                                    id="schedule-end-time"
                                    class="w-100"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="t in TIME_OPTIONS"
                                        :key="t.value"
                                        :value="t.value"
                                    >
                                        {{ t.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.end_time" />
                        </div>
                    </div>

                    <!-- Bloque de descanso -->
                    <div class="schedule-break-box d-flex flex-column gap-3 p-3">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-2">
                                <Coffee
                                    :size="16"
                                    class="text-body-secondary flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <div>
                                    <Label for="schedule-has-break" class="mb-0">
                                        Incluir bloque de descanso
                                    </Label>
                                    <p class="clinic-text-xs text-body-secondary mb-0">
                                        Por defecto 1 hora al mediodía
                                        (12:00 PM – 1:00 PM).
                                    </p>
                                </div>
                            </div>
                            <button
                                id="schedule-has-break"
                                type="button"
                                role="switch"
                                :aria-checked="hasBreak"
                                aria-label="Incluir bloque de descanso"
                                class="status-switch flex-shrink-0"
                                :class="{ 'is-checked': hasBreak }"
                                @click="
                                    hasBreak = !hasBreak;
                                    if (hasBreak && !form.break_start_time) {
                                        form.break_start_time = '12:00';
                                        form.break_end_time = '13:00';
                                    }
                                "
                            >
                                <span class="status-switch-thumb" />
                            </button>
                        </div>

                        <div
                            v-if="hasBreak"
                            class="row g-3 pt-1"
                        >
                            <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                                <Label for="schedule-break-start">
                                    Inicio descanso
                                </Label>
                                <Select v-model="form.break_start_time">
                                    <SelectTrigger
                                        id="schedule-break-start"
                                        class="w-100"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="t in TIME_OPTIONS"
                                            :key="t.value"
                                            :value="t.value"
                                        >
                                            {{ t.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.break_start_time"
                                />
                            </div>
                            <div class="col-12 col-sm-6 d-flex flex-column gap-1">
                                <Label for="schedule-break-end">
                                    Fin descanso
                                </Label>
                                <Select v-model="form.break_end_time">
                                    <SelectTrigger
                                        id="schedule-break-end"
                                        class="w-100"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="t in TIME_OPTIONS"
                                            :key="t.value"
                                            :value="t.value"
                                        >
                                            {{ t.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.break_end_time"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Capacidad y Visibilidad -->
                <div class="d-flex flex-column gap-3">
                    <h3
                        class="clinic-text-sm fw-semibold text-body border-bottom border-secondary-subtle pb-2 mb-0"
                    >
                        4. Capacidad de Cupos y Visibilidad
                    </h3>

                    <div class="row g-3">
                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                            <Label class="mb-0">
                                Pacientes por hora (máx. 2)
                                <span class="text-danger">*</span>
                            </Label>
                            <div class="schedule-two-col-grid">
                                <button
                                    type="button"
                                    class="schedule-option-btn"
                                    :class="{
                                        'is-selected': form.patients_per_hour === 1,
                                    }"
                                    :aria-pressed="form.patients_per_hour === 1"
                                    @click="form.patients_per_hour = 1"
                                >
                                    <span class="d-inline-flex align-items-center gap-1 clinic-text-xs fw-semibold">
                                        <Users :size="14" aria-hidden="true" />
                                        <span>1 / hora</span>
                                    </span>
                                    <span class="schedule-option-sub d-block">
                                        Citas de 60 min
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="schedule-option-btn"
                                    :class="{
                                        'is-selected': form.patients_per_hour === 2,
                                    }"
                                    :aria-pressed="form.patients_per_hour === 2"
                                    @click="form.patients_per_hour = 2"
                                >
                                    <span class="d-inline-flex align-items-center gap-1 clinic-text-xs fw-semibold">
                                        <Users :size="14" aria-hidden="true" />
                                        <span>2 / hora (Máx.)</span>
                                    </span>
                                    <span class="schedule-option-sub d-block">
                                        Citas de 30 min
                                    </span>
                                </button>
                            </div>
                            <InputError
                                :message="form.errors.patients_per_hour"
                            />
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                            <Label class="mb-0">
                                Visibilidad de los cupos
                                <span class="text-danger">*</span>
                            </Label>
                            <div class="schedule-two-col-grid">
                                <button
                                    type="button"
                                    class="schedule-option-btn"
                                    :class="{
                                        'is-selected': form.visibility === 'public',
                                    }"
                                    :aria-pressed="form.visibility === 'public'"
                                    @click="form.visibility = 'public'"
                                >
                                    <span class="d-inline-flex align-items-center gap-1 clinic-text-xs fw-semibold">
                                        <Globe :size="14" aria-hidden="true" />
                                        <span>Público</span>
                                    </span>
                                    <span class="schedule-option-sub d-block">
                                        Portal pacientes
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="schedule-option-btn"
                                    :class="{
                                        'is-warning': form.visibility === 'private',
                                    }"
                                    :aria-pressed="form.visibility === 'private'"
                                    @click="form.visibility = 'private'"
                                >
                                    <span class="d-inline-flex align-items-center gap-1 clinic-text-xs fw-semibold">
                                        <Lock :size="14" aria-hidden="true" />
                                        <span>Privado</span>
                                    </span>
                                    <span class="schedule-option-sub d-block">
                                        Uso interno / VIP
                                    </span>
                                </button>
                            </div>
                            <InputError :message="form.errors.visibility" />
                        </div>
                    </div>

                    <div class="schedule-preview-summary d-flex flex-wrap align-items-center justify-content-between gap-2 clinic-text-xs">
                        <span class="text-body-secondary">
                            Cupos por orden de llegada por día hábil (omitiendo
                            días no laborables):
                        </span>
                        <strong class="fw-semibold text-primary clinic-tabular">
                            {{ slotsPerDayPreview }} turno(s) numerado(s) (#1 –
                            #{{ slotsPerDayPreview }})
                        </strong>
                    </div>
                </div>

                <!-- 5. Modalidad de atención por cupos -->
                <section
                    v-if="dailyTurnsPreview.length > 0"
                    class="d-flex flex-column gap-3"
                    aria-labelledby="schedule-modality-heading"
                >
                    <div class="d-flex flex-column gap-1">
                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                        >
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <h3
                                    id="schedule-modality-heading"
                                    class="schedule-section-heading fw-bold mb-0"
                                >
                                    Modalidad de atención por cupos
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </h3>
                                <span
                                    class="schedule-turns-pill rounded-pill clinic-tabular"
                                    aria-live="polite"
                                >
                                    {{
                                        slotsPerDayPreview === 1
                                            ? '1 turno'
                                            : `${slotsPerDayPreview} turnos`
                                    }}
                                </span>
                            </div>

                            <div
                                v-if="hasMixedModalities"
                                class="d-flex flex-wrap align-items-center gap-1 clinic-tabular"
                                aria-live="polite"
                                aria-label="Desglose de turnos por modalidad"
                            >
                                <span
                                    class="schedule-mix-pill schedule-mix-pill--in-person rounded-pill"
                                >
                                    Presencial: {{ modalityCountsPreview.in_person }}
                                </span>
                                <span
                                    class="schedule-mix-pill schedule-mix-pill--video rounded-pill"
                                >
                                    Videollamada: {{ modalityCountsPreview.video }}
                                </span>
                                <span
                                    class="schedule-mix-pill schedule-mix-pill--laboratory rounded-pill"
                                >
                                    Laboratorio: {{ modalityCountsPreview.laboratory }}
                                </span>
                            </div>
                        </div>

                        <p class="schedule-section-subtitle mb-0">
                            Elige una plantilla rápida o haz clic en cualquier
                            tarjeta de turno para alternar entre Presencial,
                            Videollamada o Laboratorio sin choques.
                        </p>
                    </div>

                    <!-- Plantillas rápidas de modalidad (3x2) -->
                    <div class="d-flex flex-column gap-2">
                        <p class="schedule-block-title fw-bold mb-0">
                            Plantillas rápidas de modalidad
                        </p>
                        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                            <div
                                v-for="preset in modalityPresetCards"
                                :key="preset.key"
                                class="col"
                            >
                                <button
                                    type="button"
                                    class="schedule-preset-card w-100 h-100"
                                    :class="{
                                        'is-active': activeModalityPreset === preset.key,
                                    }"
                                    :aria-pressed="activeModalityPreset === preset.key"
                                    :aria-label="`Plantilla ${preset.title}. ${preset.description}.${activeModalityPreset === preset.key ? ' Seleccionada.' : ''}`"
                                    @click="applyModalityPreset(preset.key)"
                                >
                                    <span
                                        class="schedule-preset-strip"
                                        :class="`is-${preset.theme}`"
                                        aria-hidden="true"
                                    >
                                        <template v-if="preset.key === 'split_50'">
                                            <span
                                                class="schedule-preset-split-half is-mint"
                                            >
                                                <Stethoscope :size="20" />
                                            </span>
                                            <span
                                                class="schedule-preset-split-half is-video-split"
                                            >
                                                <Video :size="20" />
                                            </span>
                                        </template>
                                        <Stethoscope
                                            v-else-if="preset.key === '100_in_person'"
                                            :size="20"
                                        />
                                        <Video
                                            v-else-if="preset.key === '100_video'"
                                            :size="20"
                                        />
                                        <TestTube
                                            v-else-if="preset.key === '100_laboratory'"
                                            :size="20"
                                        />
                                        <Sunrise
                                            v-else-if="preset.key === 'morning_video'"
                                            :size="20"
                                        />
                                        <Sunset v-else :size="20" />

                                        <span
                                            v-if="activeModalityPreset === preset.key"
                                            class="schedule-preset-check"
                                        >
                                            <Check :size="12" :stroke-width="3" />
                                        </span>
                                    </span>

                                    <span class="schedule-preset-body">
                                        <span class="schedule-preset-title fw-bold">
                                            {{ preset.title }}
                                        </span>
                                        <span class="schedule-preset-desc">
                                            {{ preset.description }}
                                        </span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Distribución individual de turnos -->
                    <div class="d-flex flex-column gap-2">
                        <p class="schedule-block-title fw-bold mb-0">
                            Distribución individual de turnos (clic para cambiar
                            modalidad)
                        </p>
                        <div class="schedule-turns-container">
                            <div class="schedule-turns-grid">
                                <button
                                    v-for="turn in dailyTurnsPreview"
                                    :key="turn.queueNumber"
                                    type="button"
                                    class="schedule-turn-card"
                                    :aria-label="`Turno ${turn.queueNumber}, modalidad actual ${modalityDisplayLabel(turn.modality)}. Clic para cambiar modalidad`"
                                    :title="`Turno #${turn.queueNumber} (${turn.shift === 'morning' ? 'Mañana' : 'Tarde'}) — Clic para cambiar modalidad`"
                                    @click="cycleTurnModality(turn)"
                                >
                                    <span
                                        class="schedule-turn-icon"
                                        :class="`is-${turn.modality.replace('_', '-')}`"
                                        aria-hidden="true"
                                    >
                                        <Video
                                            v-if="turn.modality === 'video'"
                                            :size="17"
                                        />
                                        <TestTube
                                            v-else-if="turn.modality === 'laboratory'"
                                            :size="17"
                                        />
                                        <Stethoscope v-else :size="17" />
                                    </span>
                                    <span class="schedule-turn-info">
                                        <span
                                            class="schedule-turn-number fw-bold clinic-tabular"
                                        >
                                            Turno #{{ turn.queueNumber }}
                                        </span>
                                        <span class="schedule-turn-modality">
                                            {{ modalityDisplayLabel(turn.modality) }}
                                        </span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Pre-CTA: Resumen de asignación obligatoria (2x2 sin truncar texto) -->
                <section
                    class="d-flex flex-column gap-2"
                    aria-labelledby="schedule-summary-heading"
                >
                    <p
                        id="schedule-summary-heading"
                        class="schedule-block-title fw-bold mb-0"
                    >
                        Resumen de asignación obligatoria
                    </p>
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div
                            v-for="item in assignmentSummaryCards"
                            :key="item.key"
                            class="col"
                        >
                            <div
                                v-if="item.value"
                                class="schedule-summary-card is-completed h-100"
                            >
                                <span
                                    class="schedule-summary-icon is-completed"
                                    aria-hidden="true"
                                >
                                    <component :is="item.icon" :size="18" />
                                </span>
                                <span class="schedule-summary-content">
                                    <span class="schedule-summary-label fw-bold">
                                        {{ item.label }}
                                    </span>
                                    <span class="schedule-summary-value">
                                        {{ item.value }}
                                    </span>
                                </span>
                            </div>

                            <button
                                v-else
                                type="button"
                                class="schedule-summary-card is-pending w-100 h-100"
                                :aria-label="`${item.label}: pendiente por seleccionar. Clic para ir al selector`"
                                @click="focusAssignmentStep(item.key)"
                            >
                                <span
                                    class="schedule-summary-icon is-pending"
                                    aria-hidden="true"
                                >
                                    <component :is="item.icon" :size="18" />
                                </span>
                                <span class="schedule-summary-content">
                                    <span class="schedule-summary-label fw-bold">
                                        {{ item.label }}
                                    </span>
                                    <span class="schedule-summary-pending-line">
                                        <span>Pendiente por seleccionar</span>
                                        <span class="schedule-pending-badge">
                                            <span
                                                class="schedule-pending-dot"
                                                aria-hidden="true"
                                            />
                                            <span>Pendiente</span>
                                        </span>
                                    </span>
                                </span>
                            </button>
                        </div>
                    </div>
                </section>

                <SheetFooter class="crud-sheet-footer schedule-sheet-footer">
                    <SheetClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            class="schedule-btn-cancel"
                        >
                            Cancelar
                        </Button>
                    </SheetClose>
                    <Button
                        type="submit"
                        class="schedule-btn-submit"
                        :disabled="
                            form.processing ||
                            slotsPerDayPreview === 0 ||
                            !isAssignmentComplete
                        "
                    >
                        <Loader2
                            v-if="form.processing"
                            :size="16"
                            class="schedule-spin"
                            aria-hidden="true"
                        />
                        <Lock
                            v-else-if="
                                !isAssignmentComplete ||
                                slotsPerDayPreview === 0
                            "
                            :size="16"
                            aria-hidden="true"
                        />
                        <span>Generar Agenda</span>
                    </Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>

<style>
@media (min-width: 768px) {
    .clinic-sheet-panel[data-side='right'].schedule-sheet-content {
        width: min(100vw, 68rem);
        max-width: 100vw;
    }
}
</style>

<style scoped>
.schedule-context-card {
    padding: 0.75rem 0.9rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
}

.schedule-context-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.schedule-context-pill {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.3rem;
    padding: 0.28rem 0.65rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
    font-size: var(--clinic-text-xs);
}

.schedule-context-pill.is-locked {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.schedule-context-pill-label {
    color: var(--bs-secondary-color);
}

.schedule-carousel-stack > .schedule-carousel-item + .schedule-carousel-item {
    border-top: 1px solid var(--bs-border-color-translucent);
    padding-top: 0.9rem;
}

.schedule-weekdays-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.375rem;
}

.schedule-day-btn {
    padding: 0.45rem 0.25rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-day-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-body-color);
}

.schedule-day-btn:focus-visible,
.schedule-option-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.schedule-day-btn:active,
.schedule-option-btn:active {
    transform: scale(0.985);
}

.schedule-day-btn.is-weekend {
    border-style: dashed;
    background-color: var(--bs-tertiary-bg);
}

.schedule-day-btn.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.schedule-presets-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

@media (max-width: 575.98px) {
    .schedule-presets-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

.schedule-two-col-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
}

.schedule-option-btn {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.1rem;
    padding: 0.55rem 0.7rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-secondary-color);
    text-align: left;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-option-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-body-color);
}

.schedule-option-btn.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.schedule-option-btn.is-warning {
    border-color: var(--bs-warning);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.schedule-option-sub {
    font-size: 0.7rem;
    opacity: 0.85;
}

.schedule-break-box {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-tertiary-bg);
}

.schedule-preview-summary {
    padding: 0.65rem 0.9rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: var(--bs-border-radius-lg);
    background-color: rgba(var(--bs-primary-rgb), 0.06);
}

.schedule-section-heading {
    color: var(--schedule-text-primary);
    font-size: var(--clinic-text-section);
    line-height: 1.25;
}

.schedule-section-subtitle {
    color: var(--schedule-text-secondary);
    font-size: var(--clinic-text-sm);
    line-height: 1.45;
}

.schedule-turns-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.22rem 0.68rem;
    background-color: var(--schedule-mint-bg);
    color: var(--schedule-mint-badge-text);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.2;
}

.schedule-mix-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.18rem 0.58rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.2;
}

.schedule-mix-pill--in-person {
    background-color: var(--schedule-mint-bg);
    color: var(--schedule-mint-badge-text);
}

.schedule-mix-pill--video {
    background-color: var(--schedule-video-bg);
    color: var(--schedule-video-fg);
}

.schedule-mix-pill--laboratory {
    background-color: var(--schedule-lab-bg);
    color: var(--schedule-lab-fg);
}

.schedule-block-title {
    color: var(--schedule-text-primary);
    font-size: var(--clinic-text-sm);
    line-height: 1.35;
}

/* Preset cards (3x2 grid) */
.schedule-preset-card {
    display: flex;
    flex-direction: column;
    padding: 0;
    overflow: hidden;
    border: 1px solid var(--schedule-border);
    border-radius: 12px;
    background-color: var(--schedule-surface);
    color: var(--schedule-text-primary);
    text-align: left;
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-preset-card:hover {
    border-color: var(--schedule-border-hover);
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
}

.schedule-preset-card:active {
    transform: scale(0.985);
}

.schedule-preset-card:focus-visible {
    outline: 3px solid var(--schedule-focus-ring);
    outline-offset: 2px;
}

.schedule-preset-card.is-active {
    border-color: var(--schedule-accent);
    box-shadow:
        0 0 0 1px var(--schedule-accent),
        var(--schedule-card-active-shadow);
}

.schedule-preset-strip {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: flex-start;
    width: 100%;
    height: 50px;
    padding: 0 16px;
}

.schedule-preset-strip.is-mint {
    background-color: var(--schedule-mint-bg);
    color: var(--schedule-accent);
}

.schedule-preset-strip.is-video {
    background-color: var(--schedule-video-bg);
    color: var(--schedule-video-fg);
}

.schedule-preset-strip.is-lab {
    background-color: var(--schedule-lab-bg);
    color: var(--schedule-lab-fg);
}

.schedule-preset-strip.is-morning {
    background-color: var(--schedule-morning-bg);
    color: var(--schedule-morning-fg);
}

.schedule-preset-strip.is-afternoon {
    background-color: var(--schedule-afternoon-bg);
    color: var(--schedule-afternoon-fg);
}

.schedule-preset-strip.is-split {
    padding: 0;
}

.schedule-preset-split-half {
    display: flex;
    flex: 1 1 50%;
    align-items: center;
    justify-content: center;
    height: 100%;
}

.schedule-preset-split-half.is-mint {
    background-color: var(--schedule-mint-bg);
    color: var(--schedule-accent);
}

.schedule-preset-split-half.is-video-split {
    background-color: var(--schedule-split-video-bg);
    color: var(--schedule-accent);
}

.schedule-preset-check {
    position: absolute;
    top: 10px;
    right: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 999px;
    background-color: var(--schedule-accent);
    color: var(--schedule-accent-fg);
}

.schedule-preset-body {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    padding: 12px 16px;
}

.schedule-preset-title {
    color: var(--schedule-text-primary);
    font-size: 0.95rem;
    line-height: 1.3;
}

.schedule-preset-desc {
    color: var(--schedule-text-secondary);
    font-size: 0.82rem;
    line-height: 1.35;
}

/* Individual turn mini-cards (7 columns on wide sheet) */
.schedule-turns-container {
    padding: 16px;
    border: 1px solid var(--schedule-border);
    border-radius: 12px;
    background-color: var(--schedule-turns-container-bg);
}

.schedule-turns-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(128px, 1fr));
    gap: 10px;
}

@media (min-width: 1100px) {
    .schedule-turns-grid {
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }
}

.schedule-turn-card {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    min-height: 48px;
    padding: 8px 10px;
    border: 1px solid var(--schedule-border);
    border-radius: 10px;
    background-color: var(--schedule-surface);
    color: var(--schedule-text-primary);
    text-align: left;
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-turn-card:hover {
    border-color: var(--schedule-accent);
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);
}

.schedule-turn-card:active {
    transform: scale(0.98);
}

.schedule-turn-card:focus-visible {
    outline: 3px solid var(--schedule-focus-ring);
    outline-offset: 2px;
}

.schedule-turn-icon {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 8px;
}

.schedule-turn-icon.is-in-person {
    background-color: var(--schedule-mint-bg);
    color: var(--schedule-accent);
}

.schedule-turn-icon.is-video {
    background-color: var(--schedule-video-bg);
    color: var(--schedule-video-fg);
}

.schedule-turn-icon.is-laboratory {
    background-color: var(--schedule-lab-bg);
    color: var(--schedule-lab-fg);
}

.schedule-turn-info {
    display: flex;
    flex-direction: column;
    min-width: 0;
    line-height: 1.25;
}

.schedule-turn-number {
    color: var(--schedule-text-primary);
    font-size: 0.85rem;
    white-space: nowrap;
}

.schedule-turn-modality {
    color: var(--schedule-text-secondary);
    font-size: 0.78rem;
    white-space: nowrap;
}

/* Mandatory assignment summary (2x2 grid, no truncation) */
.schedule-summary-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 10px;
    text-align: left;
}

.schedule-summary-card.is-completed {
    border: 1px solid var(--schedule-border);
    background-color: var(--schedule-surface);
    color: var(--schedule-text-primary);
}

.schedule-summary-card.is-pending {
    border: 1.5px dashed var(--schedule-pending-border);
    background-color: var(--schedule-pending-bg);
    color: var(--schedule-text-primary);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-summary-card.is-pending:hover {
    border-color: var(--schedule-pending-text);
    box-shadow: 0 2px 8px rgba(180, 83, 9, 0.12);
}

.schedule-summary-card.is-pending:active {
    transform: scale(0.99);
}

.schedule-summary-card.is-pending:focus-visible {
    outline: 3px solid var(--schedule-focus-ring);
    outline-offset: 2px;
}

.schedule-summary-icon {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 8px;
}

.schedule-summary-icon.is-completed {
    background-color: var(--schedule-mint-bg);
    color: var(--schedule-accent);
}

.schedule-summary-icon.is-pending {
    background-color: var(--schedule-lab-bg);
    color: var(--schedule-pending-text);
}

.schedule-summary-content {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}

.schedule-summary-label {
    color: var(--schedule-text-primary);
    font-size: 0.9rem;
    line-height: 1.3;
}

.schedule-summary-value {
    color: var(--schedule-text-secondary);
    font-size: 0.84rem;
    line-height: 1.35;
    white-space: normal;
    overflow-wrap: anywhere;
}

.schedule-summary-pending-line {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    color: var(--schedule-text-secondary);
    font-size: 0.84rem;
    line-height: 1.35;
}

.schedule-pending-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--schedule-pending-text);
    font-size: 0.8rem;
    font-weight: 600;
}

.schedule-pending-dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background-color: var(--schedule-pending-dot);
}

/* Footer actions */
.schedule-sheet-footer {
    gap: 0.75rem;
    padding-top: 1rem;
    padding-bottom: max(1rem, env(safe-area-inset-bottom, 0px));
}

.schedule-btn-cancel {
    min-height: 42px;
    padding-inline: 1.25rem;
    border-color: var(--schedule-cancel-border);
    background-color: var(--schedule-surface);
    color: var(--schedule-cancel-text);
    font-weight: 600;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-btn-cancel:hover {
    border-color: var(--schedule-cancel-text);
    background-color: var(--schedule-cancel-hover-bg);
    color: var(--schedule-text-primary);
}

.schedule-btn-cancel:active {
    transform: scale(0.985);
}

.schedule-btn-cancel:focus-visible,
.schedule-btn-submit:focus-visible {
    outline: 3px solid var(--schedule-focus-ring);
    outline-offset: 2px;
    box-shadow: none;
}

.schedule-btn-submit {
    min-height: 42px;
    padding-inline: 1.35rem;
    border-color: var(--schedule-accent);
    background-color: var(--schedule-accent);
    color: var(--schedule-accent-fg);
    font-weight: 600;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.schedule-btn-submit:hover:not(:disabled) {
    border-color: var(--schedule-accent-hover);
    background-color: var(--schedule-accent-hover);
    color: var(--schedule-accent-fg);
}

.schedule-btn-submit:active:not(:disabled) {
    transform: scale(0.985);
}

.schedule-btn-submit:disabled {
    opacity: 1;
    border-color: var(--schedule-disabled-border);
    background-color: var(--schedule-disabled-bg);
    color: var(--schedule-disabled-text);
    cursor: not-allowed;
}

@keyframes schedule-spin {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

.schedule-spin {
    animation: schedule-spin 0.8s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
    .schedule-day-btn,
    .schedule-option-btn,
    .schedule-preset-card,
    .schedule-turn-card,
    .schedule-summary-card.is-pending,
    .schedule-btn-cancel,
    .schedule-btn-submit {
        transition: none;
    }

    .schedule-day-btn:active,
    .schedule-option-btn:active,
    .schedule-preset-card:active,
    .schedule-turn-card:active,
    .schedule-summary-card.is-pending:active,
    .schedule-btn-cancel:active,
    .schedule-btn-submit:active {
        transform: none;
    }

    .schedule-spin {
        animation: none;
    }
}
</style>
