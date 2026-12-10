<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    Search,
    UserCheck,
    UserPlus,
    X,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import DoctorPhotoCropper from '@/components/doctors/DoctorPhotoCropper.vue';
import DoctorSignatureField from '@/components/doctors/DoctorSignatureField.vue';
import DoctorStampField from '@/components/doctors/DoctorStampField.vue';
import DoctorTitlesList from '@/components/doctors/DoctorTitlesList.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { store, update } from '@/routes/doctors';
import type {
    AvatarPresetOption,
    DoctorModel,
    DoctorParishOption,
    DoctorSpecialtyItem,
    DoctorTitleItem,
    LinkableDoctorUser,
} from '@/types/doctors';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
    UserStatusOption,
} from '@/types/users';

const props = defineProps<{
    open: boolean;
    editingItem: DoctorModel | null;
    availableStatuses: UserStatusOption[];
    availableNacionalities: UserNacionalityOption[];
    availableGenders: UserGenderOption[];
    availableSpecialties: DoctorSpecialtyItem[];
    availableStates: StateOption[];
    availableMunicipalities: MunicipalityOption[];
    availableParishes: DoctorParishOption[];
    availableAvatars: AvatarPresetOption[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    success: [];
}>();

const registrationMode = ref<'new' | 'existing'>('new');
const lookupEmail = ref<string>('');
const lookupChecking = ref(false);
const lookupStatus = ref<'idle' | 'available' | 'already_doctor' | 'not_found'>('idle');
const lookupConflictName = ref<string | null>(null);
const linkedUser = ref<LinkableDoctorUser | null>(null);
let lookupTimer: ReturnType<typeof setTimeout> | null = null;
let lookupAbort: AbortController | null = null;
let lookupSeq = 0;

const isHydrating = ref(false);

const profileOpen = ref(true);
const geoOpen = ref(false);
const clinicalOpen = ref(true);
const specialtySearch = ref('');

const photoCropperKey = ref(0);
const signatureFieldKey = ref(0);
const stampFieldKey = ref(0);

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
    hire_date: string;
    bio: string;
    is_active: boolean;
    specialty_ids: number[];
    titles: DoctorTitleItem[];
    photo: File | null;
    avatar_preset: string;
    remove_photo: boolean;
    signature: File | null;
    remove_signature: boolean;
    stamp: File | null;
    remove_stamp: boolean;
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
    license_number: '',
    hire_date: '',
    bio: '',
    is_active: true,
    specialty_ids: [],
    titles: [],
    photo: null,
    avatar_preset: '',
    remove_photo: false,
    signature: null,
    remove_signature: false,
    stamp: null,
    remove_stamp: false,
});

const initialPhotoUrl = computed<string | null>(() => {
    if (props.editingItem) {
        return props.editingItem.photoUrl ?? null;
    }

    return linkedUser.value?.photoUrl ?? null;
});

const initialSignatureUrl = computed<string | null>(
    () => props.editingItem?.signatureUrl ?? null,
);

const initialStampUrl = computed<string | null>(
    () => props.editingItem?.stampUrl ?? null,
);

const filteredMunicipalities = computed<MunicipalityOption[]>(() => {
    if (form.state_id === '') {
        return [];
    }

    const stateId = Number(form.state_id);

    return props.availableMunicipalities.filter((m) => m.state_id === stateId);
});

const filteredParishes = computed<DoctorParishOption[]>(() => {
    if (form.municipality_id === '') {
        return [];
    }

    const municipalityId = Number(form.municipality_id);

    return props.availableParishes.filter(
        (p) => p.municipality_id === municipalityId,
    );
});

const filteredSpecialties = computed<DoctorSpecialtyItem[]>(() => {
    const query = specialtySearch.value.trim().toLowerCase();
    if (query === '') {
        return props.availableSpecialties;
    }

    return props.availableSpecialties.filter((spec) =>
        spec.name.toLowerCase().includes(query),
    );
});

const selectedSpecialties = computed<DoctorSpecialtyItem[]>(() =>
    props.availableSpecialties.filter((spec) =>
        form.specialty_ids.includes(spec.id),
    ),
);

function toggleSpecialty(id: number): void {
    if (form.specialty_ids.includes(id)) {
        form.specialty_ids = form.specialty_ids.filter((item) => item !== id);
    } else {
        form.specialty_ids = [...form.specialty_ids, id];
    }
}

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

async function applyLinkedUser(user: LinkableDoctorUser): Promise<void> {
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
            `/doctors/lookup-user?email=${encodeURIComponent(trimmed)}`,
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
            status: 'available' | 'already_doctor' | 'not_found';
            user: LinkableDoctorUser | null;
        };

        if (payload.status === 'available' && payload.user) {
            await applyLinkedUser(payload.user);
        } else if (payload.status === 'already_doctor') {
            linkedUser.value = null;
            form.existing_user_id = '';
            lookupStatus.value = 'already_doctor';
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

async function hydrateFromItem(item: DoctorModel | null): Promise<void> {
    isHydrating.value = true;
    resetAsyncChecks();
    form.clearErrors();

    registrationMode.value = 'new';
    lookupEmail.value = '';
    clearLinkedUser();
    specialtySearch.value = '';
    profileOpen.value = true;
    clinicalOpen.value = true;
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
    form.license_number = item?.licenseNumber ?? '';
    form.hire_date = item?.hireDate ?? '';
    form.bio = item?.bio ?? '';
    form.is_active = item?.isActive ?? true;
    form.specialty_ids = item?.specialtyIds ? [...item.specialtyIds] : [];
    form.titles = item?.titles
        ? item.titles.map((t) => ({ ...t }))
        : [];
    form.photo = null;
    form.avatar_preset = '';
    form.remove_photo = false;
    form.signature = null;
    form.remove_signature = false;
    form.stamp = null;
    form.remove_stamp = false;

    photoCropperKey.value += 1;
    signatureFieldKey.value += 1;
    stampFieldKey.value += 1;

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
                const url = `/doctors/check-email?email=${encodeURIComponent(trimmed)}${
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
                const url = `/doctors/check-dni?dni=${encodeURIComponent(trimmed)}${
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
                const url = `/doctors/check-license?license_number=${encodeURIComponent(trimmed)}${
                    ignoreId ? `&ignore_doctor_id=${ignoreId}` : ''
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
                    ? 'Esta matrícula / MPPS ya está registrada.'
                    : 'Matrícula disponible.';
            } catch {
                // ignore aborts
            } finally {
                if (seq === licenseSeq) licenseChecking.value = false;
            }
        }, 350);
    },
);

function submitForm(): void {
    if (props.editingItem) {
        form.transform((data) => ({
            ...data,
            is_active: data.is_active ? '1' : '0',
            remove_photo: data.remove_photo ? '1' : '0',
            remove_signature: data.remove_signature ? '1' : '0',
            remove_stamp: data.remove_stamp ? '1' : '0',
            specialty_ids: JSON.stringify(data.specialty_ids),
            titles: JSON.stringify(data.titles),
            _method: 'patch',
        })).post(update(props.editingItem.id).url, {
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
        is_active: data.is_active ? '1' : '0',
        specialty_ids: JSON.stringify(data.specialty_ids),
        titles: JSON.stringify(data.titles),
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
                    {{ editingItem ? 'Editar' : 'Registrar' }} Doctor
                </SheetTitle>
                <SheetDescription>
                    {{
                        editingItem
                            ? 'Actualiza los datos personales, especialidades, títulos profesionales y firma del doctor.'
                            : 'Crea una cuenta nueva con rol Doctor o vincula un usuario existente del sistema.'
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
                        <Label for="doctor-lookup-email">
                            Correo electrónico del usuario existente
                            <span class="text-destructive">*</span>
                        </Label>
                        <div class="flex items-center gap-2">
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="doctor-lookup-email"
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
                                        {{ linkedUser.email }} — datos de perfil precargados.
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
                            v-else-if="lookupStatus === 'already_doctor'"
                            class="flex items-start gap-1.5 text-xs text-destructive"
                        >
                            <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                            <span>
                                El usuario «{{ lookupConflictName }}» ya se
                                encuentra registrado como doctor.
                            </span>
                        </p>

                        <div
                            v-else-if="lookupStatus === 'not_found'"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-card px-3 py-2 text-xs"
                        >
                            <span class="flex items-center gap-1.5 text-muted-foreground">
                                <AlertCircle class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                                No existe ningún usuario con ese correo electrónico.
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

                <!-- Sección: Cuenta y credenciales médicas -->
                <div class="space-y-4">
                    <h3
                        class="border-b border-border pb-2 text-sm font-semibold text-foreground"
                    >
                        Cuenta y credenciales médicas
                    </h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="doctor-email">
                                Correo electrónico
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="doctor-email"
                                name="email"
                                type="email"
                                v-model="form.email"
                                placeholder="doctor@medicalapp.com"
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
                            <Label for="doctor-status">
                                Estatus de cuenta
                                <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.status">
                                <SelectTrigger id="doctor-status" class="w-full">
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
                            <Label for="doctor-license">
                                Matrícula / MPPS / Colegio Médico
                            </Label>
                            <Input
                                id="doctor-license"
                                name="license_number"
                                v-model="form.license_number"
                                placeholder="Ej. MPPS-124578"
                            />
                            <p
                                v-if="licenseChecking"
                                class="text-xs text-muted-foreground"
                            >
                                Verificando matrícula...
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
                            <Label for="doctor-hire-date">
                                Fecha de ingreso
                            </Label>
                            <Input
                                id="doctor-hire-date"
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
                            <Label for="doctor-is-active">
                                Doctor activo
                            </Label>
                            <p class="text-xs text-muted-foreground">
                                Disponible en el directorio médico.
                            </p>
                        </div>
                        <button
                            id="doctor-is-active"
                            type="button"
                            role="switch"
                            :aria-checked="form.is_active"
                            aria-label="Alternar estado activo del doctor"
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
                                <Label for="doctor-first-name">
                                    Nombres
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="doctor-first-name"
                                    name="first_name"
                                    v-model="form.first_name"
                                    placeholder="Ej. María Elena"
                                    required
                                />
                                <InputError :message="form.errors.first_name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="doctor-last-name">
                                    Apellidos
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="doctor-last-name"
                                    name="last_name"
                                    v-model="form.last_name"
                                    placeholder="Ej. González Rivas"
                                    required
                                />
                                <InputError :message="form.errors.last_name" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="doctor-nacionality">
                                    Nacionalidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.nacionality">
                                    <SelectTrigger
                                        id="doctor-nacionality"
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
                                <Label for="doctor-dni">
                                    Documento de Identidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="doctor-dni"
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
                                <Label for="doctor-birth-date">
                                    Fecha de Nacimiento
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="doctor-birth-date"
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
                                <Label for="doctor-gender">
                                    Género
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="form.gender">
                                    <SelectTrigger
                                        id="doctor-gender"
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
                                <Label for="doctor-phone-mobile">
                                    Teléfono Móvil
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="doctor-phone-mobile"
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
                                <Label for="doctor-phone-landline">
                                    Teléfono Local
                                </Label>
                                <Input
                                    id="doctor-phone-landline"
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
                                <Label for="doctor-state">Estado</Label>
                                <Select v-model="form.state_id">
                                    <SelectTrigger
                                        id="doctor-state"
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
                                <Label for="doctor-municipality">
                                    Municipio
                                </Label>
                                <Select
                                    v-model="form.municipality_id"
                                    :disabled="form.state_id === ''"
                                >
                                    <SelectTrigger
                                        id="doctor-municipality"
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
                                <Label for="doctor-parish">Parroquia</Label>
                                <Select
                                    v-model="form.parish_id"
                                    :disabled="form.municipality_id === ''"
                                >
                                    <SelectTrigger
                                        id="doctor-parish"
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
                            <Label for="doctor-address">Dirección</Label>
                            <textarea
                                id="doctor-address"
                                name="address"
                                v-model="form.address"
                                placeholder="Consultorio, clínica o dirección de residencia..."
                                class="crud-textarea"
                            />
                            <InputError :message="form.errors.address" />
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <!-- Collapsible: Perfil profesional médico -->
                <Collapsible
                    v-model:open="clinicalOpen"
                    class="rounded-md border border-border"
                >
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>
                            Perfil profesional (Especialidades, Títulos, Firma y
                            Sello)
                        </span>
                        <ChevronDown
                            class="size-4 transition-transform duration-200"
                            :class="clinicalOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent
                        class="space-y-5 border-t border-border px-4 py-4"
                    >
                        <!-- Especialidades médicas (selección múltiple) -->
                        <div class="grid gap-2">
                            <div class="flex items-center justify-between">
                                <Label>
                                    Especialidades médicas
                                    <span class="text-destructive">*</span>
                                </Label>
                                <span
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ form.specialty_ids.length }}
                                    seleccionada(s)
                                </span>
                            </div>

                            <div
                                v-if="selectedSpecialties.length > 0"
                                class="flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="spec in selectedSpecialties"
                                    :key="spec.id"
                                    class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                                >
                                    {{ spec.name }}
                                    <button
                                        type="button"
                                        class="rounded-full p-0.5 hover:bg-primary/20"
                                        :aria-label="`Quitar ${spec.name}`"
                                        @click="toggleSpecialty(spec.id)"
                                    >
                                        <X class="size-3" />
                                    </button>
                                </span>
                            </div>

                            <div class="relative">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="doctor-specialty-search"
                                    name="specialty_search"
                                    v-model="specialtySearch"
                                    type="search"
                                    placeholder="Filtrar especialidades..."
                                    class="h-8 bg-card pl-8 text-xs"
                                />
                            </div>

                            <div
                                class="max-h-40 space-y-1 overflow-y-auto rounded-lg border border-border bg-card p-2"
                            >
                                <label
                                    v-for="spec in filteredSpecialties"
                                    :key="spec.id"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted/50"
                                >
                                    <Checkbox
                                        :model-value="
                                            form.specialty_ids.includes(spec.id)
                                        "
                                        @update:model-value="
                                            () => toggleSpecialty(spec.id)
                                        "
                                    />
                                    <span class="text-foreground">
                                        {{ spec.name }}
                                    </span>
                                </label>
                                <p
                                    v-if="filteredSpecialties.length === 0"
                                    class="py-3 text-center text-xs text-muted-foreground"
                                >
                                    No hay especialidades que coincidan.
                                </p>
                            </div>
                            <InputError :message="form.errors.specialty_ids" />
                        </div>

                        <!-- Descripción personal -->
                        <div class="grid gap-2">
                            <Label for="doctor-bio">
                                Descripción personal / Biografía profesional
                            </Label>
                            <textarea
                                id="doctor-bio"
                                name="bio"
                                v-model="form.bio"
                                placeholder="Resumen de trayectoria clínica, enfoque de atención y experiencia del doctor..."
                                class="crud-textarea min-h-[104px]"
                            />
                            <InputError :message="form.errors.bio" />
                        </div>

                        <!-- Todolist estructurado de títulos profesionales -->
                        <div class="grid gap-2">
                            <Label>Títulos profesionales</Label>
                            <DoctorTitlesList
                                v-model="form.titles"
                                :error="form.errors.titles"
                            />
                        </div>

                        <!-- Firma digital (escribir a mano o subir fotografía) -->
                        <div class="grid gap-2">
                            <Label>Firma digital del doctor</Label>
                            <DoctorSignatureField
                                :key="signatureFieldKey"
                                :initial-signature-url="initialSignatureUrl"
                                :error="form.errors.signature"
                                :output-width="600"
                                :output-height="200"
                                @update:file="(file) => (form.signature = file)"
                                @update:removed="
                                    (val) => (form.remove_signature = val)
                                "
                            />
                        </div>

                        <!-- Sello médico (solo PNG con fondo transparente) -->
                        <div class="grid gap-2">
                            <Label>
                                Sello del doctor (PNG con fondo transparente)
                            </Label>
                            <DoctorStampField
                                :key="stampFieldKey"
                                :initial-stamp-url="initialStampUrl"
                                :error="form.errors.stamp"
                                @update:file="(file) => (form.stamp = file)"
                                @update:removed="
                                    (val) => (form.remove_stamp = val)
                                "
                            />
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
                                ? 'Actualizar doctor'
                                : 'Registrar doctor'
                        }}
                    </Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
