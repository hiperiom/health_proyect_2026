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
import { store, update } from '@/routes/nurses';
import type {
    AvatarPresetOption,
    DoctorHealthCenterOption,
} from '@/types/doctors';
import type {
    LinkableNurseUser,
    NurseModel,
    NurseOption,
    NurseParishOption,
} from '@/types/nurses';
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
        editingItem: NurseModel | null;
        availableStatuses: UserStatusOption[];
        availableNacionalities: UserNacionalityOption[];
        availableGenders: UserGenderOption[];
        availableNursingLevels: NurseOption[];
        availableServiceAreas: NurseOption[];
        availableShifts: NurseOption[];
        availableStates: StateOption[];
        availableHealthCenters?: DoctorHealthCenterOption[];
        availableMunicipalities: MunicipalityOption[];
        availableParishes: NurseParishOption[];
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
const lookupStatus = ref<'idle' | 'available' | 'already_nurse' | 'not_found'>(
    'idle',
);
const lookupConflictName = ref<string | null>(null);
const linkedUser = ref<LinkableNurseUser | null>(null);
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
    license_number: string;
    nursing_level: string;
    service_area: string;
    shift: string;
    hire_date: string;
    has_bls_certification: boolean;
    emergency_contact_name: string;
    emergency_contact_phone: string;
    shift_notes: string;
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
    gender: 'F',
    phone_mobile: '',
    phone_landline: '',
    state_id: '',
    municipality_id: '',
    parish_id: '',
    address: '',
    license_number: '',
    nursing_level: 'bachelor',
    service_area: NONE_VALUE,
    shift: NONE_VALUE,
    hire_date: '',
    has_bls_certification: false,
    emergency_contact_name: '',
    emergency_contact_phone: '',
    shift_notes: '',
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

const filteredParishes = computed<NurseParishOption[]>(() => {
    if (form.municipality_id === '') {
        return [];
    }

    const municipalityId = Number(form.municipality_id);

    return props.availableParishes.filter(
        (p) => p.municipality_id === municipalityId,
    );
});

// Live availability checks (email, DNI, license)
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

const licenseChecking = ref(false);
const licenseExists = ref(false);
const licenseMessage = ref<string | null>(null);
let licenseTimer: ReturnType<typeof setTimeout> | null = null;
let licenseAbort: AbortController | null = null;
let licenseSeq = 0;

const EMAIL_FORMAT_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const DNI_DIGITS_REGEX = /^\d+$/;

function resetAsyncChecks(): void {
    emailSeq += 1;
    dniSeq += 1;
    licenseSeq += 1;
    lookupSeq += 1;

    if (emailTimer) clearTimeout(emailTimer);
    if (dniTimer) clearTimeout(dniTimer);
    if (licenseTimer) clearTimeout(licenseTimer);
    if (lookupTimer) clearTimeout(lookupTimer);
    emailAbort?.abort();
    dniAbort?.abort();
    licenseAbort?.abort();
    lookupAbort?.abort();

    emailChecking.value = false;
    emailExists.value = false;
    emailMessage.value = null;

    dniChecking.value = false;
    dniExists.value = false;
    dniInvalid.value = false;
    dniMessage.value = null;

    licenseChecking.value = false;
    licenseExists.value = false;
    licenseMessage.value = null;

    lookupChecking.value = false;
}

function clearLinkedUser(): void {
    linkedUser.value = null;
    lookupStatus.value = 'idle';
    lookupConflictName.value = null;
    form.existing_user_id = '';
}

async function applyLinkedUser(user: LinkableNurseUser): Promise<void> {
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
    form.gender = user.gender || 'F';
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
            `/nurses/lookup-user?email=${encodeURIComponent(trimmed)}`,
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
            status: 'available' | 'already_nurse' | 'not_found';
            user: LinkableNurseUser | null;
        };

        if (payload.status === 'available' && payload.user) {
            await applyLinkedUser(payload.user);
        } else if (payload.status === 'already_nurse') {
            linkedUser.value = null;
            form.existing_user_id = '';
            lookupStatus.value = 'already_nurse';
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

async function hydrateFromItem(item: NurseModel | null): Promise<void> {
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
    form.gender = item?.gender ?? 'F';
    form.phone_mobile = item?.phoneMobile ?? '';
    form.phone_landline = item?.phoneLandline ?? '';
    form.state_id = item?.stateId ? String(item.stateId) : '';
    form.municipality_id = item?.municipalityId
        ? String(item.municipalityId)
        : '';
    form.parish_id = item?.parishId ? String(item.parishId) : '';
    form.address = item?.address ?? '';
    form.license_number = item?.licenseNumber ?? '';
    form.nursing_level = item?.nursingLevel ?? 'bachelor';
    form.service_area = item?.serviceArea ?? NONE_VALUE;
    form.shift = item?.shift ?? NONE_VALUE;
    form.hire_date = item?.hireDate ?? '';
    form.has_bls_certification = item?.hasBlsCertification ?? false;
    form.emergency_contact_name = item?.emergencyContactName ?? '';
    form.emergency_contact_phone = item?.emergencyContactPhone ?? '';
    form.shift_notes = item?.shiftNotes ?? '';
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
                const url = `/nurses/check-email?email=${encodeURIComponent(trimmed)}${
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
                const url = `/nurses/check-dni?dni=${encodeURIComponent(trimmed)}${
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
    () => form.license_number,
    (value) => {
        if (isHydrating.value) {
            return;
        }

        if (licenseTimer) clearTimeout(licenseTimer);
        licenseAbort?.abort();
        licenseChecking.value = false;
        licenseExists.value = false;
        licenseMessage.value = null;

        const trimmed = value.trim();
        if (trimmed.length < 3) {
            return;
        }

        licenseTimer = setTimeout(async () => {
            const controller = new AbortController();
            licenseAbort = controller;
            const seq = ++licenseSeq;
            licenseChecking.value = true;

            try {
                const ignoreId = props.editingItem?.id;
                const url = `/nurses/check-license?license_number=${encodeURIComponent(trimmed)}${
                    ignoreId ? `&ignore_nurse_id=${ignoreId}` : ''
                }`;
                const res = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (seq !== licenseSeq || !res.ok) return;
                const payload = (await res.json()) as { exists: boolean };
                licenseExists.value = payload.exists;
                licenseMessage.value = payload.exists
                    ? 'Esta colegiatura / MPPS ya está registrada.'
                    : 'Colegiatura disponible.';
            } catch {
                // ignore aborts
            } finally {
                if (seq === licenseSeq) licenseChecking.value = false;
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
            has_bls_certification: data.has_bls_certification ? '1' : '0',
            is_active: data.is_active ? '1' : '0',
            remove_photo: data.remove_photo ? '1' : '0',
            health_center_ids: JSON.stringify(data.health_center_ids),
            ambulatory_ids: JSON.stringify(data.ambulatory_ids),
            _method: 'patch',
        })).post(update({ nurse: props.editingItem.id }).url, {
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
        has_bls_certification: data.has_bls_certification ? '1' : '0',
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
                    {{ editingItem ? 'Editar' : 'Registrar' }} Personal de
                    Enfermería
                </SheetTitle>
                <SheetDescription>
                    {{
                        editingItem
                            ? 'Actualiza los datos personales, colegiatura, área clínica, turno y certificación BLS.'
                            : 'Crea una cuenta nueva con rol Enfermería o vincula un usuario existente del sistema.'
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
                        <Label for="nurse-lookup-email">
                            Correo electrónico del usuario existente
                            <span class="text-destructive">*</span>
                        </Label>
                        <div class="flex items-center gap-2">
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="nurse-lookup-email"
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
                            v-else-if="lookupStatus === 'already_nurse'"
                            class="flex items-start gap-1.5 text-xs text-destructive"
                        >
                            <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                            <span>
                                El usuario «{{ lookupConflictName }}» ya se
                                encuentra registrado en enfermería.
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

                <!-- Sección: Cuenta y credenciales de enfermería -->
                <div class="space-y-4">
                    <h3
                        class="border-b border-border pb-2 text-sm font-semibold text-foreground"
                    >
                        Cuenta y credenciales de enfermería
                    </h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="nurse-email">
                                Correo electrónico
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="nurse-email"
                                name="email"
                                type="email"
                                v-model="form.email"
                                placeholder="enfermeria@medicalapp.com"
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
                            <Label for="nurse-status">
                                Estatus de cuenta
                                <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.status">
                                <SelectTrigger id="nurse-status" class="w-full">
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
                            <Label for="nurse-license">
                                Colegiatura / MPPS
                            </Label>
                            <Input
                                id="nurse-license"
                                name="license_number"
                                v-model="form.license_number"
                                placeholder="Ej. CE-45821"
                            />
                            <p
                                v-if="licenseChecking"
                                class="text-xs text-muted-foreground"
                            >
                                Verificando colegiatura...
                            </p>
                            <p
                                v-else-if="licenseExists && licenseMessage"
                                class="flex items-start gap-1 text-xs text-destructive"
                            >
                                <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                                <span>{{ licenseMessage }}</span>
                            </p>
                            <p
                                v-else-if="licenseMessage && !licenseExists"
                                class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-3.5 shrink-0" />
                                <span>{{ licenseMessage }}</span>
                            </p>
                            <InputError :message="form.errors.license_number" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="nurse-hire-date">
                                Fecha de ingreso
                            </Label>
                            <Input
                                id="nurse-hire-date"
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
                            <Label for="nurse-is-active">
                                Personal activo
                            </Label>
                            <p class="text-xs text-muted-foreground">
                                Disponible en la asignación operativa de
                                enfermería.
                            </p>
                        </div>
                        <button
                            id="nurse-is-active"
                            type="button"
                            role="switch"
                            :aria-checked="form.is_active"
                            aria-label="Alternar estado activo del personal de enfermería"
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

                <!-- Collapsible: Perfil y Fotografía 512x512 -->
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
                                <Label for="nurse-first-name">
                                    Nombres
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="nurse-first-name"
                                    name="first_name"
                                    v-model="form.first_name"
                                    placeholder="Ej. Carmen Sofía"
                                    required
                                />
                                <InputError :message="form.errors.first_name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="nurse-last-name">
                                    Apellidos
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="nurse-last-name"
                                    name="last_name"
                                    v-model="form.last_name"
                                    placeholder="Ej. Morales Pérez"
                                    required
                                />
                                <InputError :message="form.errors.last_name" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="nurse-nacionality">
                                    Nacionalidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.nacionality">
                                    <SelectTrigger
                                        id="nurse-nacionality"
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
                                <Label for="nurse-dni">
                                    Documento de Identidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="nurse-dni"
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
                                <Label for="nurse-birth-date">
                                    Fecha de Nacimiento
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="nurse-birth-date"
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
                                <Label for="nurse-gender">
                                    Género
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.gender">
                                    <SelectTrigger
                                        id="nurse-gender"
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
                                <Label for="nurse-phone-mobile">
                                    Teléfono Móvil
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="nurse-phone-mobile"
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
                                <Label for="nurse-phone-landline">
                                    Teléfono Local
                                </Label>
                                <Input
                                    id="nurse-phone-landline"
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

                <!-- Collapsible: Ubicación geográfica (Estado → Municipio → Parroquia) -->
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
                                <Label for="nurse-state">Estado</Label>
                                <Select v-model="form.state_id">
                                    <SelectTrigger
                                        id="nurse-state"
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
                                <Label for="nurse-municipality">
                                    Municipio
                                </Label>
                                <Select
                                    v-model="form.municipality_id"
                                    :disabled="form.state_id === ''"
                                >
                                    <SelectTrigger
                                        id="nurse-municipality"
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
                                <Label for="nurse-parish">Parroquia</Label>
                                <Select
                                    v-model="form.parish_id"
                                    :disabled="form.municipality_id === ''"
                                >
                                    <SelectTrigger
                                        id="nurse-parish"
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
                            <Label for="nurse-address">Dirección</Label>
                            <textarea
                                id="nurse-address"
                                name="address"
                                v-model="form.address"
                                placeholder="Dirección de residencia..."
                                class="crud-textarea"
                            />
                            <InputError :message="form.errors.address" />
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <!-- Collapsible: Asignación operativa de enfermería -->
                <Collapsible
                    v-model:open="operationalOpen"
                    class="rounded-md border border-border"
                >
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>
                            Asignación operativa (Nivel, Área, Turno y BLS)
                        </span>
                        <ChevronDown
                            class="size-4 transition-transform duration-200"
                            :class="operationalOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent
                        class="space-y-4 border-t border-border px-4 py-4"
                    >
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="grid gap-2">
                                <Label for="nurse-level">
                                    Nivel profesional
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.nursing_level">
                                    <SelectTrigger
                                        id="nurse-level"
                                        class="w-full"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in availableNursingLevels"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.nursing_level"
                                />
                            </div>

                            <div class="grid gap-2">
                                <Label for="nurse-service-area">
                                    Área / Servicio
                                </Label>
                                <Select v-model="form.service_area">
                                    <SelectTrigger
                                        id="nurse-service-area"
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

                            <div class="grid gap-2">
                                <Label for="nurse-shift">Turno habitual</Label>
                                <Select v-model="form.shift">
                                    <SelectTrigger
                                        id="nurse-shift"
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

                        <div
                            class="flex items-center justify-between rounded-lg border border-border px-3 py-2"
                        >
                            <div class="space-y-0.5">
                                <Label for="nurse-bls">
                                    Certificación BLS / RCP vigente
                                </Label>
                                <p class="text-xs text-muted-foreground">
                                    Indica si cuenta con soporte vital básico al
                                    día para áreas críticas.
                                </p>
                            </div>
                            <button
                                id="nurse-bls"
                                type="button"
                                role="switch"
                                :aria-checked="form.has_bls_certification"
                                aria-label="Alternar certificación BLS / RCP"
                                class="status-switch"
                                :class="
                                    form.has_bls_certification
                                        ? 'bg-primary'
                                        : 'bg-muted-foreground/30'
                                "
                                @click="
                                    form.has_bls_certification =
                                        !form.has_bls_certification
                                "
                            >
                                <span
                                    class="status-switch-thumb"
                                    :class="
                                        form.has_bls_certification
                                            ? 'translate-x-4'
                                            : 'translate-x-0.5'
                                    "
                                />
                            </button>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="nurse-emergency-name">
                                    Contacto de emergencia (Nombre)
                                </Label>
                                <Input
                                    id="nurse-emergency-name"
                                    name="emergency_contact_name"
                                    v-model="form.emergency_contact_name"
                                    placeholder="Ej. Luis Morales (Hermano)"
                                />
                                <InputError
                                    :message="
                                        form.errors.emergency_contact_name
                                    "
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="nurse-emergency-phone">
                                    Teléfono de emergencia
                                </Label>
                                <Input
                                    id="nurse-emergency-phone"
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
                            <Label for="nurse-shift-notes">
                                Observaciones de turno / disponibilidad
                            </Label>
                            <textarea
                                id="nurse-shift-notes"
                                name="shift_notes"
                                v-model="form.shift_notes"
                                placeholder="Disponibilidad para guardias, alergias al látex, restricciones operativas..."
                                class="crud-textarea min-h-[88px]"
                            />
                            <InputError :message="form.errors.shift_notes" />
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
                            licenseExists ||
                            (!editingItem &&
                                registrationMode === 'existing' &&
                                !linkedUser)
                        "
                    >
                        {{
                            editingItem
                                ? 'Actualizar registro'
                                : 'Registrar enfermero/a'
                        }}
                    </Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
