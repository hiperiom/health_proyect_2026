<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    Building2,
    CheckCircle2,
    ChevronDown,
    Hospital,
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
import { RichTextEditor } from '@/components/ui/rich-text';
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
    DoctorHealthCenterOption,
    DoctorModel,
    DoctorParishOption,
    DoctorPrefixOption,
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

const props = withDefaults(
    defineProps<{
        open: boolean;
        editingItem: DoctorModel | null;
        availableStatuses: UserStatusOption[];
        availableNacionalities: UserNacionalityOption[];
        availableGenders: UserGenderOption[];
        availablePrefixes?: DoctorPrefixOption[];
        availableSpecialties: DoctorSpecialtyItem[];
        availableHealthCenters?: DoctorHealthCenterOption[];
        availableStates: StateOption[];
        availableMunicipalities: MunicipalityOption[];
        availableParishes: DoctorParishOption[];
        availableAvatars: AvatarPresetOption[];
    }>(),
    {
        availablePrefixes: () => [],
        availableHealthCenters: () => [],
    },
);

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
const facilitiesOpen = ref(true);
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
    professional_prefix: string;
    license_number: string;
    hire_date: string;
    bio: string;
    is_active: boolean;
    specialty_ids: number[];
    health_center_ids: number[];
    ambulatory_ids: number[];
    branch_specialties: Record<number, number[]>;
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
    professional_prefix: 'Dr.',
    license_number: '',
    hire_date: '',
    bio: '',
    is_active: true,
    specialty_ids: [],
    health_center_ids: [],
    ambulatory_ids: [],
    branch_specialties: {},
    titles: [],
    photo: null,
    avatar_preset: '',
    remove_photo: false,
    signature: null,
    remove_signature: false,
    stamp: null,
    remove_stamp: false,
});

const prefixOptions = computed<DoctorPrefixOption[]>(() =>
    props.availablePrefixes.length > 0
        ? props.availablePrefixes
        : [
              { value: 'Dr.', label: 'Dr. (Doctor)' },
              { value: 'Dra.', label: 'Dra. (Doctora)' },
              { value: 'Lic.', label: 'Lic. (Licenciado)' },
              { value: 'Licda.', label: 'Licda. (Licenciada)' },
              { value: 'Od.', label: 'Od. (Odontólogo/a)' },
              { value: 'Bioan.', label: 'Bioan. (Bioanalista)' },
              { value: 'T.S.U.', label: 'T.S.U. (Técnico Superior)' },
              { value: 'MSc.', label: 'MSc. (Magíster)' },
              { value: 'Esp.', label: 'Esp. (Especialista)' },
          ],
);

watch(
    () => form.gender,
    (newGender) => {
        if (isHydrating.value || props.editingItem) {
            return;
        }

        if (
            form.professional_prefix === 'Dr.' ||
            form.professional_prefix === 'Dra.'
        ) {
            form.professional_prefix = newGender === 'F' ? 'Dra.' : 'Dr.';
        }
    },
);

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

        const nextBranchSpecs: Record<number, number[]> = {};
        for (const [branchIdKey, specIds] of Object.entries(
            form.branch_specialties,
        )) {
            nextBranchSpecs[Number(branchIdKey)] = specIds.filter(
                (specId) => specId !== id,
            );
        }
        form.branch_specialties = nextBranchSpecs;
    } else {
        form.specialty_ids = [...form.specialty_ids, id];

        const nextBranchSpecs: Record<number, number[]> = {
            ...form.branch_specialties,
        };
        for (const branchId of form.ambulatory_ids) {
            const current = nextBranchSpecs[branchId] ?? [];
            if (!current.includes(id)) {
                nextBranchSpecs[branchId] = [...current, id];
            }
        }
        form.branch_specialties = nextBranchSpecs;
    }
}

const activeHealthCenters = computed<DoctorHealthCenterOption[]>(() =>
    props.availableHealthCenters.filter((center) => center.branches.length > 0),
);

const branchLookup = computed<
    Map<number, { id: number; name: string; health_center_id: number }>
>(() => {
    const map = new Map<
        number,
        { id: number; name: string; health_center_id: number }
    >();

    for (const center of props.availableHealthCenters) {
        for (const branch of center.branches) {
            map.set(branch.id, branch);
        }
    }

    return map;
});

function isHealthCenterSelected(centerId: number): boolean {
    return form.health_center_ids.includes(centerId);
}

function selectedBranchesForCenter(center: DoctorHealthCenterOption): number[] {
    return center.branches
        .map((branch) => branch.id)
        .filter((branchId) => form.ambulatory_ids.includes(branchId));
}

function toggleHealthCenter(center: DoctorHealthCenterOption): void {
    form.clearErrors('health_center_ids');
    form.clearErrors('ambulatory_ids');
    form.clearErrors('branch_specialties');

    if (isHealthCenterSelected(center.id)) {
        form.health_center_ids = form.health_center_ids.filter(
            (id) => id !== center.id,
        );

        const removedBranchIds = new Set(center.branches.map((b) => b.id));
        form.ambulatory_ids = form.ambulatory_ids.filter(
            (id) => !removedBranchIds.has(id),
        );

        const nextBranchSpecs: Record<number, number[]> = {
            ...form.branch_specialties,
        };
        for (const branchId of removedBranchIds) {
            delete nextBranchSpecs[branchId];
        }
        form.branch_specialties = nextBranchSpecs;

        return;
    }

    if (center.branches.length === 0) {
        return;
    }

    form.health_center_ids = [...form.health_center_ids, center.id];

    if (center.branches.length === 1) {
        const onlyBranchId = center.branches[0].id;
        if (!form.ambulatory_ids.includes(onlyBranchId)) {
            form.ambulatory_ids = [...form.ambulatory_ids, onlyBranchId];
        }
        form.branch_specialties = {
            ...form.branch_specialties,
            [onlyBranchId]: [...form.specialty_ids],
        };
    }
}

function toggleBranch(centerId: number, branchId: number): void {
    form.clearErrors('ambulatory_ids');
    form.clearErrors('branch_specialties');

    if (form.ambulatory_ids.includes(branchId)) {
        form.ambulatory_ids = form.ambulatory_ids.filter(
            (id) => id !== branchId,
        );
        const nextBranchSpecs: Record<number, number[]> = {
            ...form.branch_specialties,
        };
        delete nextBranchSpecs[branchId];
        form.branch_specialties = nextBranchSpecs;

        return;
    }

    if (!form.health_center_ids.includes(centerId)) {
        form.health_center_ids = [...form.health_center_ids, centerId];
    }

    form.ambulatory_ids = [...form.ambulatory_ids, branchId];
    form.branch_specialties = {
        ...form.branch_specialties,
        [branchId]: [...form.specialty_ids],
    };
}

function getBranchSpecialties(branchId: number): number[] {
    const raw = form.branch_specialties[branchId];
    if (!Array.isArray(raw)) {
        return [];
    }

    return raw.filter((specId) => form.specialty_ids.includes(specId));
}

function toggleBranchSpecialty(branchId: number, specialtyId: number): void {
    form.clearErrors('branch_specialties');
    const current = getBranchSpecialties(branchId);

    const next = current.includes(specialtyId)
        ? current.filter((id) => id !== specialtyId)
        : [...current, specialtyId];

    form.branch_specialties = {
        ...form.branch_specialties,
        [branchId]: next,
    };
}

function assignAllSpecialtiesToBranch(branchId: number): void {
    form.clearErrors('branch_specialties');
    form.branch_specialties = {
        ...form.branch_specialties,
        [branchId]: [...form.specialty_ids],
    };
}

const centersMissingBranch = computed<DoctorHealthCenterOption[]>(() =>
    props.availableHealthCenters.filter(
        (center) =>
            form.health_center_ids.includes(center.id) &&
            selectedBranchesForCenter(center).length === 0,
    ),
);

const branchesMissingSpecialty = computed<
    Array<{ id: number; name: string }>
>(() => {
    if (form.specialty_ids.length === 0) {
        return [];
    }

    return form.ambulatory_ids
        .filter((branchId) => getBranchSpecialties(branchId).length === 0)
        .map((branchId) => ({
            id: branchId,
            name: branchLookup.value.get(branchId)?.name ?? `Sucursal #${branchId}`,
        }));
});

const hasFacilityValidationIssue = computed<boolean>(
    () =>
        form.health_center_ids.length === 0 ||
        form.ambulatory_ids.length === 0 ||
        centersMissingBranch.value.length > 0 ||
        branchesMissingSpecialty.value.length > 0,
);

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
    facilitiesOpen.value = true;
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
    form.professional_prefix =
        item?.professionalPrefix ??
        item?.resolvedPrefix ??
        (item?.gender === 'F' ? 'Dra.' : 'Dr.');
    form.license_number = item?.licenseNumber ?? '';
    form.hire_date = item?.hireDate ?? '';
    form.bio = item?.bio ?? '';
    form.is_active = item?.isActive ?? true;
    form.specialty_ids = item?.specialtyIds ? [...item.specialtyIds] : [];

    if (item) {
        const centerIds = item.healthCenterIds
            ? [...item.healthCenterIds]
            : Array.from(
                  new Set(
                      item.practiceLocations
                          .map((loc) => loc.healthCenterId)
                          .filter((id): id is number => id !== null),
                  ),
              );
        const branchIds = item.ambulatoryIds
            ? [...item.ambulatoryIds]
            : item.practiceLocations.map((loc) => loc.id);
        const hydratedBranchSpecs: Record<number, number[]> = {};

        for (const branchId of branchIds) {
            const rawSpecs =
                item.branchSpecialties?.[branchId] ??
                item.practiceLocations.find((loc) => loc.id === branchId)
                    ?.specialtyIds ??
                form.specialty_ids;
            hydratedBranchSpecs[branchId] = rawSpecs.filter((id) =>
                form.specialty_ids.includes(id),
            );
        }

        form.health_center_ids = centerIds;
        form.ambulatory_ids = branchIds;
        form.branch_specialties = hydratedBranchSpecs;
    } else if (activeHealthCenters.value.length === 1) {
        const onlyCenter = activeHealthCenters.value[0];
        form.health_center_ids = [onlyCenter.id];

        if (onlyCenter.branches.length === 1) {
            const onlyBranch = onlyCenter.branches[0];
            form.ambulatory_ids = [onlyBranch.id];
            form.branch_specialties = {
                [onlyBranch.id]: [...form.specialty_ids],
            };
        } else {
            form.ambulatory_ids = [];
            form.branch_specialties = {};
        }
    } else {
        form.health_center_ids = [];
        form.ambulatory_ids = [];
        form.branch_specialties = {};
    }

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
            health_center_ids: JSON.stringify(data.health_center_ids),
            ambulatory_ids: JSON.stringify(data.ambulatory_ids),
            branch_specialties: JSON.stringify(
                Object.fromEntries(
                    data.ambulatory_ids.map((branchId) => [
                        branchId,
                        getBranchSpecialties(branchId),
                    ]),
                ),
            ),
            titles: JSON.stringify(data.titles),
            _method: 'patch',
        })).post(update({ doctor: props.editingItem.id }).url, {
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
        health_center_ids: JSON.stringify(data.health_center_ids),
        ambulatory_ids: JSON.stringify(data.ambulatory_ids),
        branch_specialties: JSON.stringify(
            Object.fromEntries(
                data.ambulatory_ids.map((branchId) => [
                    branchId,
                    getBranchSpecialties(branchId),
                ]),
            ),
        ),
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
        <SheetContent class="doctor-form-sheet overflow-y-auto">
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
                class="d-flex flex-column gap-4 px-3 pt-3"
                @submit.prevent="submitForm"
            >
                <!-- Selector de modo de alta (solo en creación) -->
                <div
                    v-if="!editingItem"
                    class="doctor-mode-box rounded-3 p-3 d-flex flex-column gap-3"
                >
                    <Label>Origen de la cuenta</Label>
                    <div class="doctor-mode-grid">
                        <button
                            type="button"
                            class="doctor-mode-btn"
                            :class="{ 'is-active': registrationMode === 'new' }"
                            :aria-pressed="registrationMode === 'new'"
                            @click="registrationMode = 'new'"
                        >
                            <UserPlus :size="15" aria-hidden="true" />
                            Nueva cuenta
                        </button>
                        <button
                            type="button"
                            class="doctor-mode-btn"
                            :class="{ 'is-active': registrationMode === 'existing' }"
                            :aria-pressed="registrationMode === 'existing'"
                            @click="registrationMode = 'existing'"
                        >
                            <UserCheck :size="15" aria-hidden="true" />
                            Vincular por correo
                        </button>
                    </div>

                    <div
                        v-if="registrationMode === 'existing'"
                        class="d-flex flex-column gap-2"
                    >
                        <Label for="doctor-lookup-email">
                            Correo electrónico del usuario existente
                            <span class="text-danger">*</span>
                        </Label>
                        <div class="d-flex align-items-center gap-2">
                            <div class="doctor-search-field flex-grow-1 min-w-0">
                                <Search
                                    :size="15"
                                    class="doctor-search-field-icon"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="doctor-lookup-email"
                                    name="lookup_email"
                                    type="email"
                                    v-model="lookupEmail"
                                    placeholder="usuario@ejemplo.com"
                                    class="doctor-search-field-input"
                                    @keydown.enter.prevent="performUserLookup"
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                class="doctor-surface-btn flex-shrink-0"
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
                            class="doctor-feedback-banner is-ok rounded-2 px-3 py-2 d-flex align-items-center justify-content-between gap-3 clinic-text-xs"
                        >
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <CheckCircle2
                                    :size="15"
                                    class="doctor-feedback-icon-ok flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <div class="min-w-0">
                                    <p class="mb-0 fw-medium text-body text-truncate">
                                        Usuario encontrado: {{ linkedUser.name }}
                                    </p>
                                    <p class="mb-0 text-body-secondary text-truncate">
                                        {{ linkedUser.email }} — datos de perfil precargados.
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="flex-shrink-0 clinic-text-xs"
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
                            class="d-flex align-items-start gap-1 clinic-text-xs text-danger-emphasis mb-0"
                        >
                            <AlertCircle :size="14" class="flex-shrink-0 mt-1" aria-hidden="true" />
                            <span>
                                El usuario «{{ lookupConflictName }}» ya se
                                encuentra registrado como doctor.
                            </span>
                        </p>

                        <div
                            v-else-if="lookupStatus === 'not_found'"
                            class="doctor-not-found-box rounded-2 px-3 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2 clinic-text-xs"
                        >
                            <span class="d-flex align-items-center gap-2 text-body-secondary">
                                <AlertCircle :size="14" class="doctor-feedback-icon-warn flex-shrink-0" aria-hidden="true" />
                                No existe ningún usuario con ese correo electrónico.
                            </span>
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                class="p-0 clinic-text-xs"
                                @click="switchToNewWithLookupEmail"
                            >
                                Crear cuenta nueva con este correo
                            </Button>
                        </div>

                        <InputError :message="form.errors.existing_user_id" />
                    </div>
                </div>

                <!-- Sección: Cuenta y credenciales médicas -->
                <div class="d-flex flex-column gap-3">
                    <h3 class="clinic-text-sm fw-semibold text-body border-bottom pb-2 mb-0">
                        Cuenta y credenciales médicas
                    </h3>
                    <div class="row g-3">
                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                            <Label for="doctor-email">
                                Correo electrónico
                                <span class="text-danger">*</span>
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
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                Verificando correo...
                            </p>
                            <p
                                v-else-if="emailExists && emailMessage"
                                class="d-flex align-items-start gap-1 clinic-text-xs text-danger-emphasis mb-0"
                            >
                                <AlertCircle :size="14" class="flex-shrink-0 mt-1" aria-hidden="true" />
                                <span>{{ emailMessage }}</span>
                            </p>
                            <p
                                v-else-if="emailMessage && !emailExists"
                                class="d-flex align-items-center gap-1 clinic-text-xs doctor-feedback-icon-ok mb-0"
                            >
                                <CheckCircle2 :size="14" class="flex-shrink-0" aria-hidden="true" />
                                <span>{{ emailMessage }}</span>
                            </p>
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                            <Label for="doctor-status">
                                Estatus de cuenta
                                <span class="text-danger">*</span>
                            </Label>
                            <Select v-model="form.status">
                                <SelectTrigger id="doctor-status" class="w-100">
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

                    <div class="row g-3">
                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                            <Label for="doctor-professional-prefix">
                                Prefijo profesional
                            </Label>
                            <Select v-model="form.professional_prefix">
                                <SelectTrigger
                                    id="doctor-professional-prefix"
                                    class="w-100"
                                >
                                    <SelectValue placeholder="Seleccione" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="option in prefixOptions"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="form.errors.professional_prefix"
                            />
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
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
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                Verificando matrícula...
                            </p>
                            <p
                                v-else-if="licenseExists && licenseMessage"
                                class="d-flex align-items-start gap-1 clinic-text-xs text-danger-emphasis mb-0"
                            >
                                <AlertCircle :size="14" class="flex-shrink-0 mt-1" aria-hidden="true" />
                                <span>{{ licenseMessage }}</span>
                            </p>
                            <p
                                v-else-if="licenseMessage && !licenseExists"
                                class="d-flex align-items-center gap-1 clinic-text-xs doctor-feedback-icon-ok mb-0"
                            >
                                <CheckCircle2 :size="14" class="flex-shrink-0" aria-hidden="true" />
                                <span>{{ licenseMessage }}</span>
                            </p>
                            <InputError :message="form.errors.license_number" />
                        </div>

                        <div class="col-12 col-sm-6 d-flex flex-column gap-2">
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

                    <div class="doctor-active-row rounded-3 px-3 py-2 d-flex align-items-center justify-content-between gap-3">
                        <div>
                            <Label for="doctor-is-active" class="mb-0">
                                Doctor activo
                            </Label>
                            <p class="clinic-text-xs text-body-secondary mb-0">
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
                            :class="{ 'is-checked': form.is_active }"
                            @click="form.is_active = !form.is_active"
                        >
                            <span class="status-switch-thumb" />
                        </button>
                    </div>
                </div>

                <!-- Collapsible: Perfil y Fotografía 512x512 -->
                <Collapsible
                    v-model:open="profileOpen"
                    class="doctor-collapsible rounded-3"
                >
                    <CollapsibleTrigger class="doctor-collapsible-trigger">
                        <span>Datos personales y fotografía</span>
                        <ChevronDown
                            :size="16"
                            class="doctor-collapsible-chevron"
                            :class="{ 'is-open': profileOpen }"
                            aria-hidden="true"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="doctor-collapsible-body border-top p-3 d-flex flex-column gap-3">
                        <div class="d-flex flex-column gap-2">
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

                        <div class="row g-3">
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-first-name">
                                    Nombres
                                    <span class="text-danger">*</span>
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
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-last-name">
                                    Apellidos
                                    <span class="text-danger">*</span>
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

                        <div class="row g-3">
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-nacionality">
                                    Nacionalidad
                                    <span class="text-danger">*</span>
                                </Label>
                                <Select v-model="form.nacionality">
                                    <SelectTrigger
                                        id="doctor-nacionality"
                                        class="w-100"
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
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-dni">
                                    Documento de Identidad
                                    <span class="text-danger">*</span>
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
                                    class="clinic-text-xs text-body-secondary mb-0"
                                >
                                    Verificando documento...
                                </p>
                                <p
                                    v-else-if="
                                        (dniExists || dniInvalid) && dniMessage
                                    "
                                    class="d-flex align-items-start gap-1 clinic-text-xs text-danger-emphasis mb-0"
                                >
                                    <AlertCircle :size="14" class="flex-shrink-0 mt-1" aria-hidden="true" />
                                    <span>{{ dniMessage }}</span>
                                </p>
                                <p
                                    v-else-if="
                                        dniMessage && !dniExists && !dniInvalid
                                    "
                                    class="d-flex align-items-center gap-1 clinic-text-xs doctor-feedback-icon-ok mb-0"
                                >
                                    <CheckCircle2 :size="14" class="flex-shrink-0" aria-hidden="true" />
                                    <span>{{ dniMessage }}</span>
                                </p>
                                <InputError :message="form.errors.dni" />
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-birth-date">
                                    Fecha de Nacimiento
                                    <span class="text-danger">*</span>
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
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-gender">
                                    Género
                                    <span class="text-danger">*</span>
                                </Label>
                                <Select v-model="form.gender">
                                    <SelectTrigger
                                        id="doctor-gender"
                                        class="w-100"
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

                        <div class="row g-3">
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
                                <Label for="doctor-phone-mobile">
                                    Teléfono Móvil
                                    <span class="text-danger">*</span>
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
                            <div class="col-12 col-sm-6 d-flex flex-column gap-2">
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

                <!-- Collapsible: Ubicación geográfica -->
                <Collapsible
                    v-model:open="geoOpen"
                    class="doctor-collapsible rounded-3"
                >
                    <CollapsibleTrigger class="doctor-collapsible-trigger">
                        <span>Ubicación geográfica</span>
                        <ChevronDown
                            :size="16"
                            class="doctor-collapsible-chevron"
                            :class="{ 'is-open': geoOpen }"
                            aria-hidden="true"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="doctor-collapsible-body border-top p-3 d-flex flex-column gap-3">
                        <div class="row g-3">
                            <div class="col-12 col-sm-4 d-flex flex-column gap-2">
                                <Label for="doctor-state">Estado</Label>
                                <Select v-model="form.state_id">
                                    <SelectTrigger
                                        id="doctor-state"
                                        class="w-100"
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

                            <div class="col-12 col-sm-4 d-flex flex-column gap-2">
                                <Label for="doctor-municipality">
                                    Municipio
                                </Label>
                                <Select
                                    v-model="form.municipality_id"
                                    :disabled="form.state_id === ''"
                                >
                                    <SelectTrigger
                                        id="doctor-municipality"
                                        class="w-100"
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

                            <div class="col-12 col-sm-4 d-flex flex-column gap-2">
                                <Label for="doctor-parish">Parroquia</Label>
                                <Select
                                    v-model="form.parish_id"
                                    :disabled="form.municipality_id === ''"
                                >
                                    <SelectTrigger
                                        id="doctor-parish"
                                        class="w-100"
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

                        <div class="d-flex flex-column gap-2">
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
                    class="doctor-collapsible rounded-3"
                >
                    <CollapsibleTrigger class="doctor-collapsible-trigger">
                        <span>
                            Perfil profesional (Especialidades, Títulos, Firma y
                            Sello)
                        </span>
                        <ChevronDown
                            :size="16"
                            class="doctor-collapsible-chevron"
                            :class="{ 'is-open': clinicalOpen }"
                            aria-hidden="true"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="doctor-collapsible-body border-top p-3 d-flex flex-column gap-4">
                        <!-- Especialidades médicas -->
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <Label class="mb-0">
                                    Especialidades médicas
                                    <span class="text-danger">*</span>
                                </Label>
                                <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                    {{ form.specialty_ids.length }}
                                    seleccionada(s)
                                </span>
                            </div>

                            <div
                                v-if="selectedSpecialties.length > 0"
                                class="d-flex flex-wrap gap-2"
                            >
                                <span
                                    v-for="spec in selectedSpecialties"
                                    :key="spec.id"
                                    class="doctor-spec-tag"
                                >
                                    {{ spec.name }}
                                    <button
                                        type="button"
                                        class="doctor-spec-tag-remove"
                                        :aria-label="`Quitar ${spec.name}`"
                                        @click="toggleSpecialty(spec.id)"
                                    >
                                        <X :size="12" aria-hidden="true" />
                                    </button>
                                </span>
                            </div>

                            <div class="doctor-search-field">
                                <Search
                                    :size="14"
                                    class="doctor-search-field-icon"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="doctor-specialty-search"
                                    name="specialty_search"
                                    v-model="specialtySearch"
                                    type="search"
                                    placeholder="Filtrar especialidades..."
                                    class="doctor-search-field-input is-sm"
                                />
                            </div>

                            <div class="doctor-specialty-listbox rounded-3 p-2 d-flex flex-column gap-1">
                                <label
                                    v-for="spec in filteredSpecialties"
                                    :key="spec.id"
                                    class="doctor-specialty-option rounded-2 px-2 py-1 d-flex align-items-center gap-2 clinic-text-sm mb-0"
                                >
                                    <Checkbox
                                        :model-value="
                                            form.specialty_ids.includes(spec.id)
                                        "
                                        @update:model-value="
                                            () => toggleSpecialty(spec.id)
                                        "
                                    />
                                    <span class="text-body">
                                        {{ spec.name }}
                                    </span>
                                </label>
                                <p
                                    v-if="filteredSpecialties.length === 0"
                                    class="py-3 text-center clinic-text-xs text-body-secondary mb-0"
                                >
                                    No hay especialidades que coincidan.
                                </p>
                            </div>
                            <InputError :message="form.errors.specialty_ids" />
                        </div>

                        <!-- Descripción personal -->
                        <div class="d-flex flex-column gap-2">
                            <Label for="doctor-bio">
                                Descripción personal / Biografía profesional
                            </Label>
                            <RichTextEditor
                                id="doctor-bio"
                                name="bio"
                                v-model="form.bio"
                                min-height="112px"
                                placeholder="Resumen de trayectoria clínica, enfoque de atención y experiencia del doctor..."
                            />
                            <InputError :message="form.errors.bio" />
                        </div>

                        <!-- Títulos profesionales -->
                        <div class="d-flex flex-column gap-2">
                            <Label>Títulos profesionales</Label>
                            <DoctorTitlesList
                                v-model="form.titles"
                                :error="form.errors.titles"
                            />
                        </div>

                        <!-- Firma digital -->
                        <div class="d-flex flex-column gap-2">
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

                        <!-- Sello médico -->
                        <div class="d-flex flex-column gap-2">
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

                <!-- Collapsible: Centros de salud, sucursales y especialidades por sede -->
                <Collapsible
                    v-model:open="facilitiesOpen"
                    class="doctor-collapsible rounded-3"
                >
                    <CollapsibleTrigger class="doctor-collapsible-trigger">
                        <span>
                            Centros de salud, sucursales y especialidades por
                            sede
                            <span class="text-danger">*</span>
                        </span>
                        <ChevronDown
                            :size="16"
                            class="doctor-collapsible-chevron"
                            :class="{ 'is-open': facilitiesOpen }"
                            aria-hidden="true"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="doctor-collapsible-body border-top p-3 d-flex flex-column gap-3">
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            Un médico debe estar asociado al menos a un centro de
                            salud y una sucursal activos para acceder al sistema
                            y habilitar agendas.
                        </p>

                        <div
                            v-if="availableHealthCenters.length === 0"
                            class="alert alert-warning mb-0 clinic-text-sm"
                            role="status"
                        >
                            No hay centros de salud activos registrados. Crea
                            primero un centro de salud y su sucursal.
                        </div>

                        <div
                            v-else
                            class="d-flex flex-column gap-3"
                        >
                            <div
                                v-for="center in availableHealthCenters"
                                :key="center.id"
                                class="card doctor-facility-card"
                                :class="{
                                    'doctor-facility-card-selected':
                                        isHealthCenterSelected(center.id),
                                    'clinic-border-dashed border-danger':
                                        isHealthCenterSelected(center.id) &&
                                        selectedBranchesForCenter(center)
                                            .length === 0,
                                }"
                            >
                                <div class="card-body p-3 d-flex flex-column gap-3">
                                    <div
                                        class="d-flex align-items-start justify-content-between gap-2"
                                    >
                                        <div class="form-check mb-0 flex-grow-1">
                                            <input
                                                :id="`doctor-center-${center.id}`"
                                                type="checkbox"
                                                class="form-check-input"
                                                :checked="
                                                    isHealthCenterSelected(
                                                        center.id,
                                                    )
                                                "
                                                :disabled="
                                                    center.branches.length === 0
                                                "
                                                @change="
                                                    toggleHealthCenter(center)
                                                "
                                            />
                                            <label
                                                :for="`doctor-center-${center.id}`"
                                                class="form-check-label d-flex flex-wrap align-items-center gap-2 fw-semibold clinic-text-sm"
                                            >
                                                <Hospital
                                                    :size="15"
                                                    class="text-primary flex-shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <span>{{ center.name }}</span>
                                                <span
                                                    class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis clinic-text-xs fw-normal"
                                                >
                                                    {{ center.centerTypeLabel }}
                                                </span>
                                            </label>
                                        </div>

                                        <span
                                            v-if="center.branches.length === 0"
                                            class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle clinic-text-xs"
                                        >
                                            Sin sucursales activas
                                        </span>
                                        <span
                                            v-else
                                            class="clinic-text-xs text-body-secondary clinic-tabular text-nowrap"
                                        >
                                            {{
                                                selectedBranchesForCenter(
                                                    center,
                                                ).length
                                            }}
                                            / {{ center.branches.length }}
                                            sucursal(es)
                                        </span>
                                    </div>

                                    <div
                                        v-if="
                                            isHealthCenterSelected(center.id) &&
                                            center.branches.length > 0
                                        "
                                        class="ps-4 d-flex flex-column gap-2 border-start border-2 border-primary-subtle"
                                    >
                                        <div
                                            v-for="branch in center.branches"
                                            :key="branch.id"
                                            class="rounded-3 border p-3 clinic-glass-subtle"
                                            :class="{
                                                'clinic-border-dashed border-danger':
                                                    form.ambulatory_ids.includes(
                                                        branch.id,
                                                    ) &&
                                                    form.specialty_ids.length >
                                                        1 &&
                                                    getBranchSpecialties(
                                                        branch.id,
                                                    ).length === 0,
                                            }"
                                        >
                                            <div
                                                class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                                            >
                                                <div class="form-check mb-0">
                                                    <input
                                                        :id="`doctor-branch-${branch.id}`"
                                                        type="checkbox"
                                                        class="form-check-input"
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
                                                    <label
                                                        :for="`doctor-branch-${branch.id}`"
                                                        class="form-check-label d-inline-flex align-items-center gap-2 fw-medium clinic-text-sm"
                                                    >
                                                        <Building2
                                                            :size="14"
                                                            class="text-body-secondary"
                                                            aria-hidden="true"
                                                        />
                                                        <span>{{
                                                            branch.name
                                                        }}</span>
                                                    </label>
                                                </div>

                                                <span
                                                    v-if="
                                                        form.ambulatory_ids.includes(
                                                            branch.id,
                                                        ) &&
                                                        form.specialty_ids
                                                            .length > 0
                                                    "
                                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                                >
                                                    {{
                                                        getBranchSpecialties(
                                                            branch.id,
                                                        ).length
                                                    }}
                                                    /
                                                    {{
                                                        form.specialty_ids
                                                            .length
                                                    }}
                                                    especialidad(es)
                                                </span>
                                            </div>

                                            <div
                                                v-if="
                                                    form.ambulatory_ids.includes(
                                                        branch.id,
                                                    )
                                                "
                                                class="mt-2 pt-2 border-top d-flex flex-column gap-2"
                                            >
                                                <p
                                                    v-if="
                                                        selectedSpecialties.length ===
                                                        0
                                                    "
                                                    class="clinic-text-xs text-body-secondary mb-0"
                                                >
                                                    Selecciona al menos una
                                                    especialidad médica en el
                                                    bloque superior para
                                                    vincularla a esta sucursal.
                                                </p>

                                                <template
                                                    v-else-if="
                                                        selectedSpecialties.length ===
                                                        1
                                                    "
                                                >
                                                    <div
                                                        class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary"
                                                    >
                                                        <span>
                                                            Especialidad
                                                            habilitada en esta
                                                            sucursal:
                                                        </span>
                                                        <span
                                                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                                                        >
                                                            {{
                                                                selectedSpecialties[0]
                                                                    .name
                                                            }}
                                                        </span>
                                                    </div>
                                                </template>

                                                <template v-else>
                                                    <div
                                                        class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                                                    >
                                                        <span
                                                            class="clinic-text-xs fw-medium text-body-secondary"
                                                        >
                                                            Especialidades que
                                                            atenderá en esta
                                                            sucursal:
                                                        </span>
                                                        <button
                                                            v-if="
                                                                getBranchSpecialties(
                                                                    branch.id,
                                                                ).length <
                                                                selectedSpecialties.length
                                                            "
                                                            type="button"
                                                            class="btn btn-link btn-sm p-0 clinic-text-xs text-decoration-none"
                                                            @click="
                                                                assignAllSpecialtiesToBranch(
                                                                    branch.id,
                                                                )
                                                            "
                                                        >
                                                            Seleccionar todas
                                                        </button>
                                                    </div>

                                                    <div
                                                        class="d-flex flex-wrap gap-2"
                                                    >
                                                        <button
                                                            v-for="spec in selectedSpecialties"
                                                            :key="`${branch.id}-${spec.id}`"
                                                            type="button"
                                                            class="btn btn-sm rounded-pill doctor-branch-spec-chip"
                                                            :class="
                                                                getBranchSpecialties(
                                                                    branch.id,
                                                                ).includes(
                                                                    spec.id,
                                                                )
                                                                    ? 'btn-primary'
                                                                    : 'btn-outline-secondary'
                                                            "
                                                            :aria-pressed="
                                                                getBranchSpecialties(
                                                                    branch.id,
                                                                ).includes(
                                                                    spec.id,
                                                                )
                                                            "
                                                            @click="
                                                                toggleBranchSpecialty(
                                                                    branch.id,
                                                                    spec.id,
                                                                )
                                                            "
                                                        >
                                                            {{ spec.name }}
                                                        </button>
                                                    </div>

                                                    <div
                                                        v-if="
                                                            getBranchSpecialties(
                                                                branch.id,
                                                            ).length === 0
                                                        "
                                                        class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-danger-emphasis"
                                                        role="alert"
                                                    >
                                                        <span>
                                                            Debes asignar al
                                                            menos una
                                                            especialidad en esta
                                                            sucursal.
                                                        </span>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-danger rounded-pill py-0 px-2 clinic-text-xs"
                                                            @click="
                                                                assignAllSpecialtiesToBranch(
                                                                    branch.id,
                                                                )
                                                            "
                                                        >
                                                            Restaurar todas
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="
                                centersMissingBranch.length > 0 ||
                                form.errors.health_center_ids ||
                                form.errors.ambulatory_ids ||
                                form.errors.branch_specialties
                            "
                            class="alert bg-danger-subtle text-danger-emphasis border border-danger-subtle mb-0 clinic-text-sm"
                            role="alert"
                        >
                            {{
                                form.errors.health_center_ids ||
                                form.errors.ambulatory_ids ||
                                form.errors.branch_specialties ||
                                `Selecciona al menos una sucursal para ${centersMissingBranch[0]?.name}.`
                            }}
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
                            hasFacilityValidationIssue ||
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

<style scoped>
:deep(.doctor-form-sheet) {
    max-width: 42rem;
}

.doctor-mode-box {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.doctor-mode-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
}

.doctor-mode-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.5rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctor-mode-btn:hover {
    color: var(--bs-body-color);
    border-color: var(--bs-primary-border-subtle);
}

.doctor-mode-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-mode-btn.is-active {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.doctor-search-field {
    position: relative;
}

.doctor-search-field-icon {
    position: absolute;
    top: 50%;
    left: 0.65rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
    z-index: 1;
}

:deep(.doctor-search-field-input) {
    padding-left: 2rem;
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

:deep(.doctor-search-field-input.is-sm) {
    min-height: 2rem;
    font-size: var(--clinic-text-xs);
}

.doctor-surface-btn {
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.doctor-feedback-banner.is-ok {
    border: 1px solid var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
}

.doctor-feedback-icon-ok {
    color: var(--bs-success-text-emphasis);
}

.doctor-feedback-icon-warn {
    color: var(--bs-warning-text-emphasis);
}

.doctor-not-found-box {
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.doctor-active-row {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.doctor-collapsible {
    border: 1px solid var(--bs-border-color);
    overflow: hidden;
}

:deep(.doctor-collapsible-trigger) {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.75rem 1rem;
    border: 0;
    background-color: transparent;
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

:deep(.doctor-collapsible-trigger:hover) {
    background-color: var(--bs-tertiary-bg);
}

:deep(.doctor-collapsible-trigger:focus-visible) {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-focus-ring-color);
}

.doctor-collapsible-chevron {
    flex-shrink: 0;
    transition: transform var(--clinic-duration-fast, 180ms) var(--clinic-ease-out, ease-out);
}

.doctor-collapsible-chevron.is-open {
    transform: rotate(180deg);
}

.doctor-spec-tag {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-size: 0.72rem;
    font-weight: 600;
}

.doctor-spec-tag-remove {
    border: 0;
    padding: 0.1rem;
    border-radius: 9999px;
    background: transparent;
    color: inherit;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.doctor-spec-tag-remove:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.2);
}

.doctor-specialty-listbox {
    max-height: 10rem;
    overflow-y: auto;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.doctor-specialty-option {
    cursor: pointer;
    transition: background-color var(--clinic-duration-fast, 120ms) var(--clinic-ease-out, ease-out);
}

.doctor-specialty-option:hover {
    background-color: var(--bs-tertiary-bg);
}

.doctor-facility-card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    transition:
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctor-facility-card-selected {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
}

.doctor-branch-spec-chip {
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctor-branch-spec-chip:active:not(:disabled) {
    transform: scale(0.98);
}

@media (prefers-reduced-motion: reduce) {
    .doctor-mode-btn,
    :deep(.doctor-collapsible-trigger),
    .doctor-collapsible-chevron,
    .doctor-specialty-option,
    .doctor-facility-card,
    .doctor-branch-spec-chip {
        transition: none;
    }

    .doctor-branch-spec-chip:active:not(:disabled) {
        transform: none;
    }
}
</style>
