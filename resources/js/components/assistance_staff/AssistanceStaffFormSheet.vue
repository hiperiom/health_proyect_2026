<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    Search,
    UserCheck,
    UserPlus,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import DoctorPhotoCropper from '@/components/doctors/DoctorPhotoCropper.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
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
import { store, update } from '@/routes/assistance-staff';
import type {
    AssistanceStaffModel,
    AssistanceStaffOption,
    AssistanceStaffParishOption,
    LinkableAssistanceStaffUser,
} from '@/types/assistance_staff';
import type {
    AvatarPresetOption,
    DoctorHealthCenterOption,
} from '@/types/doctors';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
    UserStatusOption,
} from '@/types/users';

const props = withDefaults(
    defineProps<{
        open: boolean;
        editingItem: AssistanceStaffModel | null;
        availableStatuses: UserStatusOption[];
        availableNacionalities: UserNacionalityOption[];
        availableGenders: UserGenderOption[];
        availablePositions: AssistanceStaffOption[];
        availableServiceAreas: AssistanceStaffOption[];
        availableShifts: AssistanceStaffOption[];
        availableEmploymentTypes: AssistanceStaffOption[];
        availableStates: StateOption[];
        availableHealthCenters?: DoctorHealthCenterOption[];
        availableMunicipalities: MunicipalityOption[];
        availableParishes: AssistanceStaffParishOption[];
        availableAvatars: AvatarPresetOption[];
    }>(),
    {
        availableHealthCenters: () => [],
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    success: [];
}>();

const NONE_VALUE = '__none__';

const registrationMode = ref<'new' | 'existing'>('new');
const lookupEmail = ref<string>('');
const lookupChecking = ref(false);
const lookupStatus = ref<'idle' | 'available' | 'already_staff' | 'not_found'>(
    'idle',
);
const lookupConflictName = ref<string | null>(null);
const linkedUser = ref<LinkableAssistanceStaffUser | null>(null);
let lookupTimer: ReturnType<typeof setTimeout> | null = null;
let lookupAbort: AbortController | null = null;
let lookupSeq = 0;

const isHydrating = ref(false);

const profileOpen = ref(true);
const geoOpen = ref(false);
const operationalOpen = ref(true);

const photoCropperKey = ref(0);

const form = useForm<{
    existing_user_id: string;
    email: string;
    status: string;
    first_name: string;
    last_name: string;
    nacionality: string;
    dni: string;
    birth_date: string;
    gender: string;
    phone_mobile: string;
    phone_landline: string;
    state_id: string;
    municipality_id: string;
    parish_id: string;
    address: string;
    employee_code: string;
    position: string;
    service_area: string;
    shift: string;
    employment_type: string;
    hire_date: string;
    workstation: string;
    internal_extension: string;
    supervisor_name: string;
    has_biosecurity_training: boolean;
    emergency_contact_name: string;
    emergency_contact_phone: string;
    operational_notes: string;
    is_active: boolean;
    photo: File | null;
    avatar_preset: string;
    remove_photo: boolean;
    health_center_ids: number[];
    ambulatory_ids: number[];
}>({
    existing_user_id: '',
    email: '',
    status: 'active',
    first_name: '',
    last_name: '',
    nacionality: 'V',
    dni: '',
    birth_date: '',
    gender: 'M',
    phone_mobile: '',
    phone_landline: '',
    state_id: '',
    municipality_id: '',
    parish_id: '',
    address: '',
    employee_code: '',
    position: 'admission_reception',
    service_area: NONE_VALUE,
    shift: NONE_VALUE,
    employment_type: NONE_VALUE,
    hire_date: '',
    workstation: '',
    internal_extension: '',
    supervisor_name: '',
    has_biosecurity_training: false,
    emergency_contact_name: '',
    emergency_contact_phone: '',
    operational_notes: '',
    is_active: true,
    photo: null,
    avatar_preset: '',
    remove_photo: false,
    health_center_ids: [],
    ambulatory_ids: [],
});

function toggleHealthCenter(center: DoctorHealthCenterOption): void {
    form.clearErrors('health_center_ids');
    form.clearErrors('ambulatory_ids');

    if (form.health_center_ids.includes(center.id)) {
        const branchIdsToRemove = new Set(center.branches.map((b) => b.id));
        form.health_center_ids = form.health_center_ids.filter(
            (id) => id !== center.id,
        );
        form.ambulatory_ids = form.ambulatory_ids.filter(
            (id) => !branchIdsToRemove.has(id),
        );

        return;
    }

    form.health_center_ids = [...form.health_center_ids, center.id];
}

function toggleBranch(centerId: number, branchId: number): void {
    form.clearErrors('health_center_ids');
    form.clearErrors('ambulatory_ids');

    if (form.ambulatory_ids.includes(branchId)) {
        form.ambulatory_ids = form.ambulatory_ids.filter(
            (id) => id !== branchId,
        );

        return;
    }

    if (!form.health_center_ids.includes(centerId)) {
        form.health_center_ids = [...form.health_center_ids, centerId];
    }

    form.ambulatory_ids = [...form.ambulatory_ids, branchId];
}

const initialPhotoUrl = computed<string | null>(() => {
    if (props.editingItem) {
        return props.editingItem.photoUrl ?? null;
    }

    return linkedUser.value?.photoUrl ?? null;
});

const filteredMunicipalities = computed<MunicipalityOption[]>(() => {
    if (form.state_id === '') {
        return [];
    }

    const stateId = Number(form.state_id);

    return props.availableMunicipalities.filter((m) => m.state_id === stateId);
});

const filteredParishes = computed<AssistanceStaffParishOption[]>(() => {
    if (form.municipality_id === '') {
        return [];
    }

    const municipalityId = Number(form.municipality_id);

    return props.availableParishes.filter(
        (p) => p.municipality_id === municipalityId,
    );
});

// Live availability checks (email, DNI, employee_code)
const emailChecking = ref(false);
const emailExists = ref(false);
const emailMessage = ref<string | null>(null);
let emailTimer: ReturnType<typeof setTimeout> | null = null;
let emailAbort: AbortController | null = null;
let emailSeq = 0;

const dniChecking = ref(false);
const dniExists = ref(false);
const dniInvalid = ref(false);
const dniMessage = ref<string | null>(null);
let dniTimer: ReturnType<typeof setTimeout> | null = null;
let dniAbort: AbortController | null = null;
let dniSeq = 0;

const codeChecking = ref(false);
const codeExists = ref(false);
const codeMessage = ref<string | null>(null);
let codeTimer: ReturnType<typeof setTimeout> | null = null;
let codeAbort: AbortController | null = null;
let codeSeq = 0;

const EMAIL_FORMAT_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const DNI_DIGITS_REGEX = /^\d+$/;

function resetAsyncChecks(): void {
    emailSeq += 1;
    dniSeq += 1;
    codeSeq += 1;
    lookupSeq += 1;

    if (emailTimer) clearTimeout(emailTimer);
    if (dniTimer) clearTimeout(dniTimer);
    if (codeTimer) clearTimeout(codeTimer);
    if (lookupTimer) clearTimeout(lookupTimer);
    emailAbort?.abort();
    dniAbort?.abort();
    codeAbort?.abort();
    lookupAbort?.abort();

    emailChecking.value = false;
    emailExists.value = false;
    emailMessage.value = null;

    dniChecking.value = false;
    dniExists.value = false;
    dniInvalid.value = false;
    dniMessage.value = null;

    codeChecking.value = false;
    codeExists.value = false;
    codeMessage.value = null;

    lookupChecking.value = false;
}

function clearLinkedUser(): void {
    linkedUser.value = null;
    lookupStatus.value = 'idle';
    lookupConflictName.value = null;
    form.existing_user_id = '';
}

async function applyLinkedUser(
    user: LinkableAssistanceStaffUser,
): Promise<void> {
    isHydrating.value = true;
    resetAsyncChecks();
    linkedUser.value = user;
    lookupStatus.value = 'available';
    lookupConflictName.value = null;

    form.existing_user_id = String(user.id);
    form.email = user.email;
    form.status = user.status || 'active';
    form.first_name = user.firstName;
    form.last_name = user.lastName;
    form.nacionality = user.nacionality || 'V';
    form.dni = user.dni;
    form.birth_date = user.birthDate;
    form.gender = user.gender || 'M';
    form.phone_mobile = user.phoneMobile;
    form.phone_landline = user.phoneLandline;
    form.state_id = user.stateId ? String(user.stateId) : '';
    form.municipality_id = user.municipalityId
        ? String(user.municipalityId)
        : '';
    form.parish_id = user.parishId ? String(user.parishId) : '';
    form.address = user.address;
    form.photo = null;
    form.avatar_preset = '';
    form.remove_photo = false;
    geoOpen.value = Boolean(user.stateId || user.address);
    photoCropperKey.value += 1;

    await nextTick();
    isHydrating.value = false;
}

async function performUserLookup(): Promise<void> {
    const trimmed = lookupEmail.value.trim();

    if (lookupTimer) {
        clearTimeout(lookupTimer);
        lookupTimer = null;
    }

    lookupAbort?.abort();

    if (trimmed === '' || !EMAIL_FORMAT_REGEX.test(trimmed)) {
        clearLinkedUser();
        lookupChecking.value = false;

        return;
    }

    const controller = new AbortController();
    lookupAbort = controller;
    const seq = ++lookupSeq;
    lookupChecking.value = true;

    try {
        const res = await fetch(
            `/assistance-staff/lookup-user?email=${encodeURIComponent(trimmed)}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: controller.signal,
            },
        );

        if (seq !== lookupSeq || !res.ok) {
            return;
        }

        const payload = (await res.json()) as {
            status: 'available' | 'already_staff' | 'not_found';
            user: LinkableAssistanceStaffUser | null;
        };

        if (payload.status === 'available' && payload.user) {
            await applyLinkedUser(payload.user);
        } else if (payload.status === 'already_staff') {
            linkedUser.value = null;
            form.existing_user_id = '';
            lookupStatus.value = 'already_staff';
            lookupConflictName.value = payload.user?.name ?? trimmed;
        } else {
            linkedUser.value = null;
            form.existing_user_id = '';
            lookupStatus.value = 'not_found';
            lookupConflictName.value = null;
        }
    } catch {
        // ignore aborts
    } finally {
        if (seq === lookupSeq) {
            lookupChecking.value = false;
        }
    }
}

async function switchToNewWithLookupEmail(): Promise<void> {
    const emailToCarry = lookupEmail.value.trim();
    registrationMode.value = 'new';
    await hydrateFromItem(null);
    form.email = emailToCarry;
}

async function hydrateFromItem(
    item: AssistanceStaffModel | null,
): Promise<void> {
    isHydrating.value = true;
    resetAsyncChecks();
    form.clearErrors();

    registrationMode.value = 'new';
    lookupEmail.value = '';
    clearLinkedUser();
    profileOpen.value = true;
    operationalOpen.value = true;
    geoOpen.value = Boolean(item?.stateId || item?.address);

    form.existing_user_id = '';
    form.email = item?.email ?? '';
    form.status = item?.status ?? 'active';
    form.first_name = item?.firstName ?? '';
    form.last_name = item?.lastName ?? '';
    form.nacionality = item?.nacionality ?? 'V';
    form.dni = item?.dni ?? '';
    form.birth_date = item?.birthDate ?? '';
    form.gender = item?.gender ?? 'M';
    form.phone_mobile = item?.phoneMobile ?? '';
    form.phone_landline = item?.phoneLandline ?? '';
    form.state_id = item?.stateId ? String(item.stateId) : '';
    form.municipality_id = item?.municipalityId
        ? String(item.municipalityId)
        : '';
    form.parish_id = item?.parishId ? String(item.parishId) : '';
    form.address = item?.address ?? '';
    form.employee_code = item?.employeeCode ?? '';
    form.position = item?.position ?? 'admission_reception';
    form.service_area = item?.serviceArea ?? NONE_VALUE;
    form.shift = item?.shift ?? NONE_VALUE;
    form.employment_type = item?.employmentType ?? NONE_VALUE;
    form.hire_date = item?.hireDate ?? '';
    form.workstation = item?.workstation ?? '';
    form.internal_extension = item?.internalExtension ?? '';
    form.supervisor_name = item?.supervisorName ?? '';
    form.has_biosecurity_training = item?.hasBiosecurityTraining ?? false;
    form.emergency_contact_name = item?.emergencyContactName ?? '';
    form.emergency_contact_phone = item?.emergencyContactPhone ?? '';
    form.operational_notes = item?.operationalNotes ?? '';
    form.is_active = item?.isActive ?? true;
    form.photo = null;
    form.avatar_preset = '';
    form.remove_photo = false;
    form.health_center_ids = [...(item?.healthCenterIds ?? [])];
    form.ambulatory_ids = [...(item?.ambulatoryIds ?? [])];

    photoCropperKey.value += 1;

    await nextTick();
    isHydrating.value = false;
}

watch(
    () => [props.open, props.editingItem?.id ?? null] as const,
    ([isOpen]) => {
        if (isOpen) {
            void hydrateFromItem(props.editingItem);
        }
    },
    { immediate: true },
);

watch(registrationMode, (mode) => {
    if (isHydrating.value || props.editingItem) {
        return;
    }

    if (mode === 'new') {
        lookupEmail.value = '';
        clearLinkedUser();
        void hydrateFromItem(null);
    } else {
        clearLinkedUser();
    }
});

watch(lookupEmail, (value) => {
    if (isHydrating.value || registrationMode.value !== 'existing') {
        return;
    }

    if (lookupTimer) {
        clearTimeout(lookupTimer);
        lookupTimer = null;
    }

    if (
        linkedUser.value &&
        value.trim().toLowerCase() !== linkedUser.value.email.toLowerCase()
    ) {
        clearLinkedUser();
    } else if (!linkedUser.value) {
        lookupStatus.value = 'idle';
        lookupConflictName.value = null;
    }

    const trimmed = value.trim();
    if (trimmed === '' || !EMAIL_FORMAT_REGEX.test(trimmed)) {
        return;
    }

    lookupTimer = setTimeout(() => {
        void performUserLookup();
    }, 400);
});

watch(
    () => form.state_id,
    () => {
        if (isHydrating.value) {
            return;
        }

        if (
            form.municipality_id !== '' &&
            !filteredMunicipalities.value.some(
                (m) => String(m.id) === form.municipality_id,
            )
        ) {
            form.municipality_id = '';
            form.parish_id = '';
        }
    },
);

watch(
    () => form.municipality_id,
    () => {
        if (isHydrating.value) {
            return;
        }

        if (
            form.parish_id !== '' &&
            !filteredParishes.value.some(
                (p) => String(p.id) === form.parish_id,
            )
        ) {
            form.parish_id = '';
        }
    },
);

function currentIgnoreUserId(): number | null {
    if (props.editingItem) {
        return props.editingItem.userId;
    }

    if (registrationMode.value === 'existing' && linkedUser.value !== null) {
        return linkedUser.value.id;
    }

    return null;
}

watch(
    () => form.email,
    (value) => {
        if (isHydrating.value) {
            return;
        }

        if (emailTimer) clearTimeout(emailTimer);
        emailAbort?.abort();
        emailChecking.value = false;
        emailExists.value = false;
        emailMessage.value = null;

        const trimmed = value.trim();
        if (trimmed === '' || !EMAIL_FORMAT_REGEX.test(trimmed)) {
            return;
        }

        emailTimer = setTimeout(async () => {
            const controller = new AbortController();
            emailAbort = controller;
            const seq = ++emailSeq;
            emailChecking.value = true;

            try {
                const ignoreId = currentIgnoreUserId();
                const url = `/assistance-staff/check-email?email=${encodeURIComponent(trimmed)}${
                    ignoreId ? `&ignore_user_id=${ignoreId}` : ''
                }`;
                const res = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (seq !== emailSeq || !res.ok) return;
                const payload = (await res.json()) as { exists: boolean };
                emailExists.value = payload.exists;
                emailMessage.value = payload.exists
                    ? 'Este correo electrónico ya está registrado.'
                    : 'Correo disponible.';
            } catch {
                // ignore aborts
            } finally {
                if (seq === emailSeq) emailChecking.value = false;
            }
        }, 350);
    },
);

watch(
    () => form.dni,
    (value) => {
        if (isHydrating.value) {
            return;
        }

        if (dniTimer) clearTimeout(dniTimer);
        dniAbort?.abort();
        dniChecking.value = false;
        dniExists.value = false;
        dniInvalid.value = false;
        dniMessage.value = null;

        const trimmed = value.trim();
        if (trimmed === '') {
            return;
        }

        if (!DNI_DIGITS_REGEX.test(trimmed)) {
            dniInvalid.value = true;
            dniMessage.value =
                'El número de documento debe contener solo dígitos.';

            return;
        }

        dniTimer = setTimeout(async () => {
            const controller = new AbortController();
            dniAbort = controller;
            const seq = ++dniSeq;
            dniChecking.value = true;

            try {
                const ignoreId = currentIgnoreUserId();
                const url = `/assistance-staff/check-dni?dni=${encodeURIComponent(trimmed)}${
                    ignoreId ? `&ignore_user_id=${ignoreId}` : ''
                }`;
                const res = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (seq !== dniSeq || !res.ok) return;
                const payload = (await res.json()) as { exists: boolean };
                dniExists.value = payload.exists;
                dniMessage.value = payload.exists
                    ? 'Este documento ya está registrado.'
                    : 'Documento disponible.';
            } catch {
                // ignore aborts
            } finally {
                if (seq === dniSeq) dniChecking.value = false;
            }
        }, 350);
    },
);

watch(
    () => form.employee_code,
    (value) => {
        if (isHydrating.value) {
            return;
        }

        if (codeTimer) clearTimeout(codeTimer);
        codeAbort?.abort();
        codeChecking.value = false;
        codeExists.value = false;
        codeMessage.value = null;

        const trimmed = value.trim();
        if (trimmed.length < 3) {
            return;
        }

        codeTimer = setTimeout(async () => {
            const controller = new AbortController();
            codeAbort = controller;
            const seq = ++codeSeq;
            codeChecking.value = true;

            try {
                const ignoreId = props.editingItem?.id;
                const url = `/assistance-staff/check-code?employee_code=${encodeURIComponent(trimmed)}${
                    ignoreId ? `&ignore_staff_id=${ignoreId}` : ''
                }`;
                const res = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (seq !== codeSeq || !res.ok) return;
                const payload = (await res.json()) as { exists: boolean };
                codeExists.value = payload.exists;
                codeMessage.value = payload.exists
                    ? 'Este código de empleado ya está registrado.'
                    : 'Código disponible.';
            } catch {
                // ignore aborts
            } finally {
                if (seq === codeSeq) codeChecking.value = false;
            }
        }, 350);
    },
);

function submitForm(): void {
    const normalizeOptional = (val: string): string =>
        val === NONE_VALUE ? '' : val;

    if (props.editingItem) {
        form.transform((data) => ({
            ...data,
            service_area: normalizeOptional(data.service_area),
            shift: normalizeOptional(data.shift),
            employment_type: normalizeOptional(data.employment_type),
            has_biosecurity_training: data.has_biosecurity_training ? '1' : '0',
            is_active: data.is_active ? '1' : '0',
            remove_photo: data.remove_photo ? '1' : '0',
            health_center_ids: JSON.stringify(data.health_center_ids),
            ambulatory_ids: JSON.stringify(data.ambulatory_ids),
            _method: 'patch',
        })).post(update({ assistanceStaff: props.editingItem.id }).url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => emit('success'),
        });

        return;
    }

    form.transform((data) => ({
        ...data,
        existing_user_id:
            registrationMode.value === 'existing' ? data.existing_user_id : '',
        service_area: normalizeOptional(data.service_area),
        shift: normalizeOptional(data.shift),
        employment_type: normalizeOptional(data.employment_type),
        has_biosecurity_training: data.has_biosecurity_training ? '1' : '0',
        is_active: data.is_active ? '1' : '0',
        health_center_ids: JSON.stringify(data.health_center_ids),
        ambulatory_ids: JSON.stringify(data.ambulatory_ids),
    })).post(store().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('success'),
    });
}

onBeforeUnmount(() => resetAsyncChecks());

const currentYear = new Date().getFullYear();
const birthDateMin = '1900-01-01';
const birthDateMax = `${currentYear}-12-31`;
const hireDateMin = '1950-01-01';
const todayIso = new Date().toISOString().slice(0, 10);
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="overflow-y-auto sm:max-w-2xl">
            <SheetHeader>
                <SheetTitle>
                    {{ editingItem ? 'Editar' : 'Registrar' }} Personal
                    Asistencial
                </SheetTitle>
                <SheetDescription>
                    {{
                        editingItem
                            ? 'Actualiza los datos personales, código laboral, cargo asistencial, área, puesto y turno.'
                            : 'Crea una cuenta nueva con rol Asistencial o vincula un usuario existente del sistema.'
                    }}
                </SheetDescription>
            </SheetHeader>

            <form
                id="tour-form"
                class="space-y-5 px-4 pt-4"
                @submit.prevent="submitForm"
            >
                <!-- Selector de modo de alta (solo en creación) -->
                <div
                    v-if="!editingItem"
                    class="space-y-3 rounded-lg border border-border bg-muted/25 p-3"
                >
                    <Label>Origen de la cuenta</Label>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            class="flex items-center justify-center gap-2 rounded-md border px-3 py-2 text-xs font-medium transition-colors"
                            :class="
                                registrationMode === 'new'
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:text-foreground'
                            "
                            @click="registrationMode = 'new'"
                        >
                            <UserPlus class="size-4" />
                            Nueva cuenta
                        </button>
                        <button
                            type="button"
                            class="flex items-center justify-center gap-2 rounded-md border px-3 py-2 text-xs font-medium transition-colors"
                            :class="
                                registrationMode === 'existing'
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:text-foreground'
                            "
                            @click="registrationMode = 'existing'"
                        >
                            <UserCheck class="size-4" />
                            Vincular por correo
                        </button>
                    </div>

                    <div
                        v-if="registrationMode === 'existing'"
                        class="space-y-2.5"
                    >
                        <Label for="staff-lookup-email">
                            Correo electrónico del usuario existente
                            <span class="text-destructive">*</span>
                        </Label>
                        <div class="flex items-center gap-2">
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="staff-lookup-email"
                                    name="lookup_email"
                                    type="email"
                                    v-model="lookupEmail"
                                    placeholder="usuario@ejemplo.com"
                                    class="bg-card pl-8"
                                    @keydown.enter.prevent="performUserLookup"
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                class="shrink-0 bg-card"
                                :disabled="
                                    lookupChecking ||
                                    !EMAIL_FORMAT_REGEX.test(lookupEmail.trim())
                                "
                                @click="performUserLookup"
                            >
                                {{ lookupChecking ? 'Buscando...' : 'Buscar' }}
                            </Button>
                        </div>

                        <div
                            v-if="lookupStatus === 'available' && linkedUser"
                            class="flex items-center justify-between gap-3 rounded-md border border-emerald-500/40 bg-emerald-50/70 px-3 py-2 text-xs dark:bg-emerald-950/40"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <CheckCircle2
                                    class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-foreground">
                                        Usuario encontrado: {{ linkedUser.name }}
                                    </p>
                                    <p class="truncate text-muted-foreground">
                                        {{ linkedUser.email }} — datos de perfil
                                        precargados.
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="shrink-0 text-xs"
                                @click="
                                    lookupEmail = '';
                                    clearLinkedUser();
                                "
                            >
                                Cambiar
                            </Button>
                        </div>

                        <p
                            v-else-if="lookupStatus === 'already_staff'"
                            class="flex items-start gap-1.5 text-xs text-destructive"
                        >
                            <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                            <span>
                                El usuario «{{ lookupConflictName }}» ya se
                                encuentra registrado en Personal Asistencial.
                            </span>
                        </p>

                        <div
                            v-else-if="lookupStatus === 'not_found'"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-card px-3 py-2 text-xs"
                        >
                            <span
                                class="flex items-center gap-1.5 text-muted-foreground"
                            >
                                <AlertCircle
                                    class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400"
                                />
                                No existe ningún usuario con ese correo
                                electrónico.
                            </span>
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                class="h-auto p-0 text-xs"
                                @click="switchToNewWithLookupEmail"
                            >
                                Crear cuenta nueva con este correo
                            </Button>
                        </div>

                        <InputError :message="form.errors.existing_user_id" />
                    </div>
                </div>

                <!-- Sección: Cuenta y credenciales laborales -->
                <div class="space-y-4">
                    <h3
                        class="border-b border-border pb-2 text-sm font-semibold text-foreground"
                    >
                        Cuenta e identificación laboral
                    </h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="staff-email">
                                Correo electrónico
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="staff-email"
                                name="email"
                                type="email"
                                v-model="form.email"
                                placeholder="asistencial@medicalapp.com"
                                required
                            />
                            <p
                                v-if="emailChecking"
                                class="text-xs text-muted-foreground"
                            >
                                Verificando correo...
                            </p>
                            <p
                                v-else-if="emailExists && emailMessage"
                                class="flex items-start gap-1 text-xs text-destructive"
                            >
                                <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                                <span>{{ emailMessage }}</span>
                            </p>
                            <p
                                v-else-if="emailMessage && !emailExists"
                                class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-3.5 shrink-0" />
                                <span>{{ emailMessage }}</span>
                            </p>
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="staff-status">
                                Estatus de cuenta
                                <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.status">
                                <SelectTrigger id="staff-status" class="w-full">
                                    <SelectValue placeholder="Seleccione" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="option in availableStatuses"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.status" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="staff-code">
                                Código de empleado / Carnet
                            </Label>
                            <Input
                                id="staff-code"
                                name="employee_code"
                                v-model="form.employee_code"
                                placeholder="Ej. PA-00142"
                            />
                            <p
                                v-if="codeChecking"
                                class="text-xs text-muted-foreground"
                            >
                                Verificando código...
                            </p>
                            <p
                                v-else-if="codeExists && codeMessage"
                                class="flex items-start gap-1 text-xs text-destructive"
                            >
                                <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                                <span>{{ codeMessage }}</span>
                            </p>
                            <p
                                v-else-if="codeMessage && !codeExists"
                                class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-3.5 shrink-0" />
                                <span>{{ codeMessage }}</span>
                            </p>
                            <InputError :message="form.errors.employee_code" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="staff-hire-date">
                                Fecha de ingreso
                            </Label>
                            <Input
                                id="staff-hire-date"
                                name="hire_date"
                                type="date"
                                v-model="form.hire_date"
                                :min="hireDateMin"
                                :max="todayIso"
                            />
                            <InputError :message="form.errors.hire_date" />
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border border-border px-3 py-2"
                    >
                        <div class="space-y-0.5">
                            <Label for="staff-is-active">Personal activo</Label>
                            <p class="text-xs text-muted-foreground">
                                Disponible en la operación asistencial diaria.
                            </p>
                        </div>
                        <button
                            id="staff-is-active"
                            type="button"
                            role="switch"
                            :aria-checked="form.is_active"
                            aria-label="Alternar estado activo del personal asistencial"
                            class="status-switch"
                            :class="
                                form.is_active
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="form.is_active = !form.is_active"
                        >
                            <span
                                class="status-switch-thumb"
                                :class="
                                    form.is_active
                                        ? 'translate-x-4'
                                        : 'translate-x-0.5'
                                "
                            />
                        </button>
                    </div>
                </div>

                <!-- Collapsible: Perfil y Fotografía / Avatar -->
                <Collapsible
                    v-model:open="profileOpen"
                    class="rounded-md border border-border"
                >
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>Datos personales y fotografía</span>
                        <ChevronDown
                            class="size-4 transition-transform duration-200"
                            :class="profileOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent
                        class="space-y-4 border-t border-border px-4 py-4"
                    >
                        <div class="grid gap-2">
                            <Label>Fotografía o avatar (512×512 px)</Label>
                            <DoctorPhotoCropper
                                :key="photoCropperKey"
                                :initial-photo-url="initialPhotoUrl"
                                :avatar-presets="availableAvatars"
                                :error="form.errors.photo"
                                :avatar-error="form.errors.avatar_preset"
                                :output-width="512"
                                :output-height="512"
                                @update:file="(file) => (form.photo = file)"
                                @update:avatar-preset="
                                    (path) => (form.avatar_preset = path ?? '')
                                "
                                @update:removed="
                                    (val) => (form.remove_photo = val)
                                "
                            />
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-first-name">
                                    Nombres
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="staff-first-name"
                                    name="first_name"
                                    v-model="form.first_name"
                                    placeholder="Ej. Andrés Felipe"
                                    required
                                />
                                <InputError :message="form.errors.first_name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="staff-last-name">
                                    Apellidos
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="staff-last-name"
                                    name="last_name"
                                    v-model="form.last_name"
                                    placeholder="Ej. Navarro Ruiz"
                                    required
                                />
                                <InputError :message="form.errors.last_name" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-nacionality">
                                    Nacionalidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.nacionality">
                                    <SelectTrigger
                                        id="staff-nacionality"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in availableNacionalities"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.nacionality"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="staff-dni">
                                    Documento de Identidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="staff-dni"
                                    name="dni"
                                    inputmode="numeric"
                                    pattern="[0-9]+"
                                    v-model="form.dni"
                                    placeholder="12345678"
                                    required
                                />
                                <p
                                    v-if="dniChecking"
                                    class="text-xs text-muted-foreground"
                                >
                                    Verificando documento...
                                </p>
                                <p
                                    v-else-if="
                                        (dniExists || dniInvalid) && dniMessage
                                    "
                                    class="flex items-start gap-1 text-xs text-destructive"
                                >
                                    <AlertCircle
                                        class="mt-0.5 size-3.5 shrink-0"
                                    />
                                    <span>{{ dniMessage }}</span>
                                </p>
                                <p
                                    v-else-if="
                                        dniMessage && !dniExists && !dniInvalid
                                    "
                                    class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                                >
                                    <CheckCircle2 class="size-3.5 shrink-0" />
                                    <span>{{ dniMessage }}</span>
                                </p>
                                <InputError :message="form.errors.dni" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-birth-date">
                                    Fecha de Nacimiento
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="staff-birth-date"
                                    name="birth_date"
                                    type="date"
                                    v-model="form.birth_date"
                                    :min="birthDateMin"
                                    :max="birthDateMax"
                                    required
                                />
                                <InputError :message="form.errors.birth_date" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="staff-gender">
                                    Género
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.gender">
                                    <SelectTrigger
                                        id="staff-gender"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in availableGenders"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.gender" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-phone-mobile">
                                    Teléfono Móvil
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="staff-phone-mobile"
                                    name="phone_mobile"
                                    v-model="form.phone_mobile"
                                    placeholder="04141234567"
                                    required
                                />
                                <InputError
                                    :message="form.errors.phone_mobile"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="staff-phone-landline">
                                    Teléfono Local
                                </Label>
                                <Input
                                    id="staff-phone-landline"
                                    name="phone_landline"
                                    v-model="form.phone_landline"
                                    placeholder="02121234567"
                                />
                                <InputError
                                    :message="form.errors.phone_landline"
                                />
                            </div>
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <!-- Collapsible: Ubicación geográfica -->
                <Collapsible
                    v-model:open="geoOpen"
                    class="rounded-md border border-border"
                >
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>Ubicación geográfica</span>
                        <ChevronDown
                            class="size-4 transition-transform duration-200"
                            :class="geoOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent
                        class="space-y-4 border-t border-border px-4 py-4"
                    >
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="grid gap-2">
                                <Label for="staff-state">Estado</Label>
                                <Select v-model="form.state_id">
                                    <SelectTrigger
                                        id="staff-state"
                                        class="w-full"
                                    >
                                        <SelectValue
                                            placeholder="Seleccione estado"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="st in availableStates"
                                            :key="st.id"
                                            :value="String(st.id)"
                                        >
                                            {{ st.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.state_id" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="staff-municipality">
                                    Municipio
                                </Label>
                                <Select
                                    v-model="form.municipality_id"
                                    :disabled="form.state_id === ''"
                                >
                                    <SelectTrigger
                                        id="staff-municipality"
                                        class="w-full"
                                    >
                                        <SelectValue
                                            placeholder="Seleccione municipio"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="m in filteredMunicipalities"
                                            :key="m.id"
                                            :value="String(m.id)"
                                        >
                                            {{ m.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.municipality_id"
                                />
                            </div>

                            <div class="grid gap-2">
                                <Label for="staff-parish">Parroquia</Label>
                                <Select
                                    v-model="form.parish_id"
                                    :disabled="form.municipality_id === ''"
                                >
                                    <SelectTrigger
                                        id="staff-parish"
                                        class="w-full"
                                    >
                                        <SelectValue
                                            placeholder="Seleccione parroquia"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="p in filteredParishes"
                                            :key="p.id"
                                            :value="String(p.id)"
                                        >
                                            {{ p.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.parish_id" />
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="staff-address">Dirección</Label>
                            <textarea
                                id="staff-address"
                                name="address"
                                v-model="form.address"
                                placeholder="Dirección de residencia..."
                                class="crud-textarea"
                            />
                            <InputError :message="form.errors.address" />
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <!-- Collapsible: Asignación operativa y logística -->
                <Collapsible
                    v-model:open="operationalOpen"
                    class="rounded-md border border-border"
                >
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>
                            Asignación operativa (Cargo, Área, Puesto y Turno)
                        </span>
                        <ChevronDown
                            class="size-4 transition-transform duration-200"
                            :class="operationalOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent
                        class="space-y-4 border-t border-border px-4 py-4"
                    >
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-position">
                                    Cargo / Función asistencial
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.position">
                                    <SelectTrigger
                                        id="staff-position"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in availablePositions"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.position" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="staff-service-area">
                                    Área / Servicio asignado
                                </Label>
                                <Select v-model="form.service_area">
                                    <SelectTrigger
                                        id="staff-service-area"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Sin asignar" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="NONE_VALUE">
                                            Sin área asignada
                                        </SelectItem>
                                        <SelectItem
                                            v-for="option in availableServiceAreas"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.service_area"
                                />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-employment-type">
                                    Tipo de vinculación
                                </Label>
                                <Select v-model="form.employment_type">
                                    <SelectTrigger
                                        id="staff-employment-type"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Sin definir" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="NONE_VALUE">
                                            Sin definir
                                        </SelectItem>
                                        <SelectItem
                                            v-for="option in availableEmploymentTypes"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.employment_type"
                                />
                            </div>

                            <div class="grid gap-2">
                                <Label for="staff-shift">Turno habitual</Label>
                                <Select v-model="form.shift">
                                    <SelectTrigger
                                        id="staff-shift"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Sin asignar" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="NONE_VALUE">
                                            Sin turno asignado
                                        </SelectItem>
                                        <SelectItem
                                            v-for="option in availableShifts"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.shift" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="grid gap-2 sm:col-span-2">
                                <Label for="staff-workstation">
                                    Estación / Puesto interno
                                </Label>
                                <Input
                                    id="staff-workstation"
                                    name="workstation"
                                    v-model="form.workstation"
                                    placeholder="Ej. Taquilla 2 - Planta Baja"
                                />
                                <InputError
                                    :message="form.errors.workstation"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="staff-extension">
                                    Extensión interna
                                </Label>
                                <Input
                                    id="staff-extension"
                                    name="internal_extension"
                                    v-model="form.internal_extension"
                                    placeholder="Ej. Ext. 204"
                                />
                                <InputError
                                    :message="form.errors.internal_extension"
                                />
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="staff-supervisor">
                                Supervisor / Jefe inmediato
                            </Label>
                            <Input
                                id="staff-supervisor"
                                name="supervisor_name"
                                v-model="form.supervisor_name"
                                placeholder="Ej. Lic. Roberto Méndez (Coordinación de Admisiones)"
                            />
                            <InputError
                                :message="form.errors.supervisor_name"
                            />
                        </div>

                        <div
                            class="flex items-center justify-between rounded-lg border border-border px-3 py-2"
                        >
                            <div class="space-y-0.5">
                                <Label for="staff-biosecurity">
                                    Capacitación en Bioseguridad / Primeros
                                    Auxilios
                                </Label>
                                <p class="text-xs text-muted-foreground">
                                    Protocolos de bioseguridad hospitalaria y
                                    movilización segura de pacientes.
                                </p>
                            </div>
                            <button
                                id="staff-biosecurity"
                                type="button"
                                role="switch"
                                :aria-checked="form.has_biosecurity_training"
                                aria-label="Alternar capacitación en bioseguridad"
                                class="status-switch"
                                :class="
                                    form.has_biosecurity_training
                                        ? 'bg-primary'
                                        : 'bg-muted-foreground/30'
                                "
                                @click="
                                    form.has_biosecurity_training =
                                        !form.has_biosecurity_training
                                "
                            >
                                <span
                                    class="status-switch-thumb"
                                    :class="
                                        form.has_biosecurity_training
                                            ? 'translate-x-4'
                                            : 'translate-x-0.5'
                                    "
                                />
                            </button>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="staff-emergency-name">
                                    Contacto de emergencia (Nombre)
                                </Label>
                                <Input
                                    id="staff-emergency-name"
                                    name="emergency_contact_name"
                                    v-model="form.emergency_contact_name"
                                    placeholder="Ej. María Navarro"
                                />
                                <InputError
                                    :message="
                                        form.errors.emergency_contact_name
                                    "
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="staff-emergency-phone">
                                    Teléfono de emergencia
                                </Label>
                                <Input
                                    id="staff-emergency-phone"
                                    name="emergency_contact_phone"
                                    v-model="form.emergency_contact_phone"
                                    placeholder="04149876543"
                                />
                                <InputError
                                    :message="
                                        form.errors.emergency_contact_phone
                                    "
                                />
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="staff-notes">
                                Observaciones operativas
                            </Label>
                            <textarea
                                id="staff-notes"
                                name="operational_notes"
                                v-model="form.operational_notes"
                                placeholder="Manejo de sistemas de facturación/aseguradoras, disponibilidad para guardias, equipamiento..."
                                class="crud-textarea min-h-[88px]"
                            />
                            <InputError
                                :message="form.errors.operational_notes"
                            />
                        </div>

                        <div
                            v-if="availableHealthCenters.length > 0"
                            class="space-y-3 rounded-lg border border-border bg-muted/15 p-3"
                        >
                            <div class="space-y-0.5">
                                <Label>
                                    Centros de salud y sucursales asignados
                                    (opcional)
                                </Label>
                                <p class="text-xs text-muted-foreground">
                                    Si no seleccionas ninguno, la cuenta podrá
                                    operar en cualquier centro activo.
                                </p>
                            </div>

                            <div class="space-y-2">
                                <div
                                    v-for="center in availableHealthCenters"
                                    :key="center.id"
                                    class="space-y-2 rounded-md border border-border bg-card p-2.5"
                                >
                                    <label
                                        class="flex cursor-pointer items-center gap-2 text-sm font-medium"
                                    >
                                        <input
                                            type="checkbox"
                                            class="h-4 w-4 accent-primary"
                                            :checked="
                                                form.health_center_ids.includes(
                                                    center.id,
                                                )
                                            "
                                            @change="toggleHealthCenter(center)"
                                        />
                                        <span>{{ center.name }}</span>
                                        <span
                                            class="text-xs font-normal text-muted-foreground"
                                        >
                                            ({{ center.centerTypeLabel }})
                                        </span>
                                    </label>

                                    <div
                                        v-if="center.branches.length > 0"
                                        class="grid gap-1.5 pl-6 sm:grid-cols-2"
                                    >
                                        <label
                                            v-for="branch in center.branches"
                                            :key="branch.id"
                                            class="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground"
                                        >
                                            <input
                                                type="checkbox"
                                                class="h-3.5 w-3.5 accent-primary"
                                                :checked="
                                                    form.ambulatory_ids.includes(
                                                        branch.id,
                                                    )
                                                "
                                                @change="
                                                    toggleBranch(
                                                        center.id,
                                                        branch.id,
                                                    )
                                                "
                                            />
                                            <span>{{ branch.name }}</span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <InputError
                                :message="form.errors.health_center_ids"
                            />
                            <InputError :message="form.errors.ambulatory_ids" />
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <SheetFooter id="tour-sheet-footer" class="crud-sheet-footer">
                    <SheetClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </SheetClose>
                    <Button
                        type="submit"
                        :disabled="
                            form.processing ||
                            emailExists ||
                            dniExists ||
                            dniInvalid ||
                            codeExists ||
                            (!editingItem &&
                                registrationMode === 'existing' &&
                                !linkedUser)
                        "
                    >
                        {{
                            editingItem
                                ? 'Actualizar registro'
                                : 'Registrar personal'
                        }}
                    </Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
