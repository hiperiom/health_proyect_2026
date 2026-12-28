<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Calendar,
    CalendarPlus,
    Check,
    CheckCircle2,
    ChevronDown,
    IdCard,
    Mail,
    MapPin,
    Phone,
    ShieldCheck,
    User,
    UserPlus,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    checkDni as checkDniRoute,
    checkEmail as checkEmailRoute,
    store as storePatientRoute,
} from '@/routes/patient-registration';
import type { RegisteredPatientSummary } from '@/types/patient_registration';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            {
                title: 'Registro de Pacientes',
                href: '/patient-registration',
            },
        ],
    }),
});

const props = withDefaults(
    defineProps<{
        availableNacionalities: UserNacionalityOption[];
        availableGenders: UserGenderOption[];
        availableStates: StateOption[];
        availableMunicipalities: MunicipalityOption[];
        recentPatients: RegisteredPatientSummary[];
        canCreate: boolean;
    }>(),
    {
        availableNacionalities: () => [],
        availableGenders: () => [],
        availableStates: () => [],
        availableMunicipalities: () => [],
        recentPatients: () => [],
        canCreate: false,
    },
);

const page = usePage();
const { roleSlug, homeUrl: dashboardHomeUrl, moduleUrl } = useRoleRouting();

const newAppointmentUrl = computed(() => moduleUrl('new-appointment'));

const confirmedPatient = ref<RegisteredPatientSummary | null>(null);
const geoOpen = ref(false);

const form = useForm({
    email: '',
    first_name: '',
    last_name: '',
    nacionality: 'V',
    dni: '',
    birth_date: '',
    gender: '',
    phone_mobile: '',
    phone_landline: '',
    state_id: '',
    municipality_id: '',
    address: '',
});

const selectedStateModel = computed<string | undefined>({
    get: () => (form.state_id !== '' ? form.state_id : undefined),
    set: (value) => {
        form.state_id = value ?? '';
    },
});

const selectedMunicipalityModel = computed<string | undefined>({
    get: () => (form.municipality_id !== '' ? form.municipality_id : undefined),
    set: (value) => {
        form.municipality_id = value ?? '';
    },
});

const filteredMunicipalities = computed<MunicipalityOption[]>(() => {
    if (form.state_id === '') {
        return [];
    }

    const stateIdNum = parseInt(form.state_id, 10);

    return props.availableMunicipalities.filter(
        (m) => m.state_id === stateIdNum,
    );
});

watch(
    () => form.state_id,
    () => {
        if (
            form.municipality_id !== '' &&
            !filteredMunicipalities.value.some(
                (m) => String(m.id) === form.municipality_id,
            )
        ) {
            form.municipality_id = '';
        }
    },
);

// Live email validation
const emailChecking = ref(false);
const emailExists = ref(false);
const emailInvalid = ref(false);
const emailMessage = ref<string | null>(null);
let emailAbort: AbortController | null = null;
let emailTimer: ReturnType<typeof setTimeout> | null = null;
let emailSeq = 0;
const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function resetEmailState(): void {
    emailExists.value = false;
    emailInvalid.value = false;
    emailMessage.value = null;
}

watch(
    () => form.email,
    (value) => {
        if (emailTimer) {
            clearTimeout(emailTimer);
            emailTimer = null;
        }

        if (emailAbort) {
            emailAbort.abort();
            emailAbort = null;
        }

        emailChecking.value = false;
        resetEmailState();

        const trimmed = value.trim().toLowerCase();

        if (trimmed.length === 0) {
            return;
        }

        if (!EMAIL_REGEX.test(trimmed)) {
            emailInvalid.value = true;
            emailMessage.value = 'Ingresa un correo electrónico válido.';

            return;
        }

        emailTimer = setTimeout(() => {
            void validateEmail();
        }, 380);
    },
);

async function validateEmail(): Promise<void> {
    const value = form.email.trim().toLowerCase();

    if (value === '' || !EMAIL_REGEX.test(value)) {
        return;
    }

    if (emailAbort) {
        emailAbort.abort();
    }

    const controller = new AbortController();
    emailAbort = controller;
    const seq = ++emailSeq;
    emailChecking.value = true;

    try {
        const url = checkEmailRoute.url(
            { role: roleSlug.value },
            { query: { email: value } },
        );
        const response = await fetch(url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (seq !== emailSeq) {
            return;
        }

        if (!response.ok) {
            resetEmailState();

            return;
        }

        const payload = (await response.json()) as { exists: boolean };

        if (payload.exists) {
            emailExists.value = true;
            emailMessage.value = 'Este correo ya está registrado.';
        } else {
            resetEmailState();
            emailMessage.value = 'Correo electrónico disponible.';
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        resetEmailState();
    } finally {
        if (seq === emailSeq) {
            emailChecking.value = false;
        }
    }
}

// Live DNI validation
const dniChecking = ref(false);
const dniExists = ref(false);
const dniInvalid = ref(false);
const dniMessage = ref<string | null>(null);
let dniAbort: AbortController | null = null;
let dniTimer: ReturnType<typeof setTimeout> | null = null;
let dniSeq = 0;
const DNI_DIGITS_REGEX = /^\d+$/;

function resetDniState(): void {
    dniExists.value = false;
    dniInvalid.value = false;
    dniMessage.value = null;
}

watch(
    () => form.dni,
    (value) => {
        if (dniTimer) {
            clearTimeout(dniTimer);
            dniTimer = null;
        }

        if (dniAbort) {
            dniAbort.abort();
            dniAbort = null;
        }

        dniChecking.value = false;
        resetDniState();

        const trimmed = value.trim();

        if (trimmed.length === 0) {
            return;
        }

        if (!DNI_DIGITS_REGEX.test(trimmed)) {
            dniInvalid.value = true;
            dniMessage.value =
                'El número de documento debe contener solo dígitos.';

            return;
        }

        dniTimer = setTimeout(() => {
            void validateDni();
        }, 350);
    },
);

async function validateDni(): Promise<void> {
    const value = form.dni.trim();

    if (value === '' || !DNI_DIGITS_REGEX.test(value)) {
        return;
    }

    if (dniAbort) {
        dniAbort.abort();
    }

    const controller = new AbortController();
    dniAbort = controller;
    const seq = ++dniSeq;
    dniChecking.value = true;

    try {
        const url = checkDniRoute.url(
            { role: roleSlug.value },
            { query: { dni: value } },
        );
        const response = await fetch(url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (seq !== dniSeq) {
            return;
        }

        if (!response.ok) {
            resetDniState();

            return;
        }

        const payload = (await response.json()) as { exists: boolean };

        if (payload.exists) {
            dniExists.value = true;
            dniMessage.value = 'Este número de documento ya está registrado.';
        } else {
            resetDniState();
            dniMessage.value = 'Número de documento disponible.';
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        resetDniState();
    } finally {
        if (seq === dniSeq) {
            dniChecking.value = false;
        }
    }
}

onBeforeUnmount(() => {
    if (emailTimer) {
        clearTimeout(emailTimer);
    }

    if (emailAbort) {
        emailAbort.abort();
    }

    if (dniTimer) {
        clearTimeout(dniTimer);
    }

    if (dniAbort) {
        dniAbort.abort();
    }
});

const currentYear = new Date().getFullYear();
const birthDateMin = '1900-01-01';
const birthDateMax = `${currentYear}-12-31`;

const checklistItems = computed(() => [
    {
        key: 'email',
        label: 'Correo electrónico válido y disponible',
        done:
            form.email.trim().length > 0 &&
            EMAIL_REGEX.test(form.email.trim()) &&
            !emailInvalid.value &&
            !emailExists.value,
    },
    {
        key: 'name',
        label: 'Nombres y apellidos',
        done:
            form.first_name.trim().length > 0 &&
            form.last_name.trim().length > 0,
    },
    {
        key: 'dni',
        label: 'Documento de identidad válido',
        done:
            form.nacionality.trim().length > 0 &&
            form.dni.trim().length > 0 &&
            !dniInvalid.value &&
            !dniExists.value,
    },
    {
        key: 'birthDate',
        label: 'Fecha de nacimiento',
        done: form.birth_date.trim().length > 0,
    },
    {
        key: 'gender',
        label: 'Género',
        done: form.gender.trim().length > 0,
    },
    {
        key: 'phone',
        label: 'Teléfono móvil',
        done: form.phone_mobile.trim().length > 0,
    },
]);

const completedChecklistCount = computed(
    () => checklistItems.value.filter((item) => item.done).length,
);

const canSubmit = computed(
    () =>
        props.canCreate &&
        !form.processing &&
        !emailChecking.value &&
        !emailExists.value &&
        !emailInvalid.value &&
        !dniChecking.value &&
        !dniExists.value &&
        !dniInvalid.value &&
        completedChecklistCount.value === checklistItems.value.length,
);

function clearGeoSelection(): void {
    form.state_id = '';
    form.municipality_id = '';
}

function registerAnother(): void {
    confirmedPatient.value = null;
    form.reset();
    form.clearErrors();
    resetEmailState();
    resetDniState();
    geoOpen.value = false;
}

function submitPatient(): void {
    if (!canSubmit.value) {
        return;
    }

    const url = storePatientRoute.url({
        role: roleSlug.value,
    });

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            const flash = page.flash as
                | { registeredPatient?: RegisteredPatientSummary }
                | undefined;

            if (flash?.registeredPatient) {
                confirmedPatient.value = flash.registeredPatient;
            } else {
                confirmedPatient.value = {
                    id: 0,
                    fullName:
                        `${form.first_name.trim()} ${form.last_name.trim()}`.trim(),
                    email: form.email.trim().toLowerCase(),
                    dniFormatted: `${form.nacionality}-${form.dni.trim()}`,
                    phoneMobile: form.phone_mobile.trim(),
                    passwordResetSent: true,
                };
            }

            form.reset();
            resetEmailState();
            resetDniState();
            geoOpen.value = false;
        },
    });
}

function formatDateTime(iso?: string | null): string {
    if (!iso) {
        return 'Reciente';
    }

    try {
        return new Date(iso).toLocaleString('es-VE', {
            dateStyle: 'short',
            timeStyle: 'short',
        });
    } catch {
        return 'Reciente';
    }
}
</script>

<template>
    <div class="preg-page container-fluid px-3 px-md-4 py-3 py-md-4">
        <Head title="Registro de Pacientes" />

        <header class="preg-header">
            <div class="preg-header-copy">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="preg-badge clinic-text-xs">
                        <UserPlus :size="14" aria-hidden="true" />
                        <span>Admisión Interna</span>
                    </span>
                </div>
                <Heading variant="page" title="Registro de Pacientes" />
                <p class="preg-subtitle clinic-text-sm mb-0">
                    Registra nuevos pacientes con su ficha clínica completa. La
                    cuenta se activa con una contraseña temporal interna y se
                    envía automáticamente un enlace seguro por correo para que
                    el paciente cree su contraseña.
                </p>
            </div>

            <div class="preg-header-actions">
                <Link :href="dashboardHomeUrl" class="preg-btn preg-btn--ghost">
                    <ArrowLeft :size="16" aria-hidden="true" />
                    <span>Volver al Dashboard</span>
                </Link>
            </div>
        </header>

        <div class="row g-4 align-items-start">
            <div class="col-12 col-lg-8">
                <Transition name="preg-fade" mode="out-in">
                    <!-- Confirmación post-registro -->
                    <section
                        v-if="confirmedPatient"
                        key="confirmation"
                        class="app-surface-card preg-card preg-confirmation"
                        aria-labelledby="preg-confirmed-heading"
                    >
                        <div class="preg-confirm-icon" aria-hidden="true">
                            <CheckCircle2 :size="36" />
                        </div>

                        <div class="text-center">
                            <h2
                                id="preg-confirmed-heading"
                                class="clinic-text-section fw-semibold mb-1"
                            >
                                ¡Paciente registrado exitosamente!
                            </h2>
                            <p class="clinic-text-sm text-body-secondary mb-0">
                                Se creó la cuenta y se envió un enlace seguro a
                                <strong class="text-body">{{
                                    confirmedPatient.email
                                }}</strong>
                                para que pueda establecer su contraseña de
                                acceso.
                            </p>
                        </div>

                        <dl class="preg-summary-grid mb-0">
                            <div class="preg-summary-item">
                                <dt class="clinic-text-xs text-body-secondary">
                                    Paciente
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold mb-0 text-break"
                                >
                                    {{ confirmedPatient.fullName }}
                                </dd>
                            </div>
                            <div class="preg-summary-item">
                                <dt class="clinic-text-xs text-body-secondary">
                                    Documento
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold clinic-tabular mb-0"
                                >
                                    {{ confirmedPatient.dniFormatted }}
                                </dd>
                            </div>
                            <div class="preg-summary-item">
                                <dt class="clinic-text-xs text-body-secondary">
                                    Correo electrónico
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold mb-0 text-break"
                                >
                                    {{ confirmedPatient.email }}
                                </dd>
                            </div>
                            <div class="preg-summary-item">
                                <dt class="clinic-text-xs text-body-secondary">
                                    Teléfono móvil
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold clinic-tabular mb-0"
                                >
                                    {{ confirmedPatient.phoneMobile || '—' }}
                                </dd>
                            </div>
                        </dl>

                        <div class="preg-confirm-notice clinic-text-sm">
                            <ShieldCheck
                                :size="18"
                                class="flex-shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                Por seguridad, la contraseña temporal generada
                                no se muestra ni se envía en texto plano. El
                                paciente usará el enlace de su correo para
                                configurar su propia contraseña.
                            </span>
                        </div>

                        <div class="preg-confirm-actions">
                            <Button
                                type="button"
                                class="preg-action-btn"
                                @click="registerAnother"
                            >
                                <UserPlus :size="16" aria-hidden="true" />
                                <span>Registrar otro paciente</span>
                            </Button>

                            <Link
                                :href="newAppointmentUrl"
                                class="preg-btn preg-btn--outline"
                            >
                                <CalendarPlus :size="16" aria-hidden="true" />
                                <span>Agendar cita</span>
                            </Link>

                            <Link
                                :href="dashboardHomeUrl"
                                class="preg-btn preg-btn--ghost"
                            >
                                <ArrowLeft :size="16" aria-hidden="true" />
                                <span>Volver al Dashboard Asistencial</span>
                            </Link>
                        </div>
                    </section>

                    <!-- Formulario de registro -->
                    <section
                        v-else
                        key="form"
                        class="app-surface-card preg-card"
                        aria-labelledby="preg-form-heading"
                    >
                        <div class="preg-card-head">
                            <div>
                                <h2
                                    id="preg-form-heading"
                                    class="clinic-text-section fw-semibold mb-1"
                                >
                                    Datos del nuevo paciente
                                </h2>
                                <p
                                    class="clinic-text-sm text-body-secondary mb-0"
                                >
                                    Todos los campos con
                                    <span class="preg-required">*</span> son
                                    obligatorios para habilitar su perfil.
                                </p>
                            </div>
                            <span class="preg-progress-pill clinic-tabular">
                                {{ completedChecklistCount }}/{{
                                    checklistItems.length
                                }}
                                completados
                            </span>
                        </div>

                        <div class="preg-security-banner clinic-text-sm">
                            <Mail
                                :size="18"
                                class="flex-shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                No necesitas ingresar una contraseña: el sistema
                                generará una clave temporal aleatoria y enviará
                                un correo al paciente con el enlace directo para
                                establecer su contraseña.
                            </span>
                        </div>

                        <form
                            class="preg-form"
                            novalidate
                            @submit.prevent="submitPatient"
                        >
                            <div class="preg-section">
                                <div class="preg-section-head">
                                    <User
                                        :size="17"
                                        class="preg-section-icon"
                                        aria-hidden="true"
                                    />
                                    <h3 class="preg-section-title mb-0">
                                        Cuenta y datos personales obligatorios
                                    </h3>
                                </div>

                                <div class="row g-3">
                                    <div class="col-12">
                                        <Label for="email" class="preg-label">
                                            Correo electrónico
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <div class="preg-input-wrap">
                                            <span
                                                class="preg-input-icon"
                                                aria-hidden="true"
                                            >
                                                <Mail :size="16" />
                                            </span>
                                            <Input
                                                id="email"
                                                v-model="form.email"
                                                name="email"
                                                type="email"
                                                required
                                                autofocus
                                                autocomplete="off"
                                                placeholder="paciente@correo.com"
                                                class="preg-control preg-control--with-icon"
                                                :class="{
                                                    'preg-control--conflict':
                                                        emailExists ||
                                                        emailInvalid,
                                                }"
                                            />
                                        </div>
                                        <InputError
                                            :message="form.errors.email"
                                        />
                                        <Transition name="preg-fade">
                                            <p
                                                v-if="emailChecking"
                                                class="preg-hint mb-0"
                                            >
                                                Verificando correo
                                                electrónico...
                                            </p>
                                            <p
                                                v-else-if="
                                                    (emailExists ||
                                                        emailInvalid) &&
                                                    emailMessage
                                                "
                                                role="alert"
                                                class="preg-feedback preg-feedback--error mb-0"
                                            >
                                                <AlertCircle
                                                    :size="15"
                                                    aria-hidden="true"
                                                />
                                                <span>{{ emailMessage }}</span>
                                            </p>
                                            <p
                                                v-else-if="
                                                    emailMessage &&
                                                    !emailExists &&
                                                    !emailInvalid
                                                "
                                                class="preg-feedback preg-feedback--success mb-0"
                                            >
                                                <CheckCircle2
                                                    :size="15"
                                                    aria-hidden="true"
                                                />
                                                <span>{{ emailMessage }}</span>
                                            </p>
                                        </Transition>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <Label
                                            for="first_name"
                                            class="preg-label"
                                        >
                                            Nombres
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <Input
                                            id="first_name"
                                            v-model="form.first_name"
                                            name="first_name"
                                            type="text"
                                            required
                                            placeholder="Ej. María José"
                                            class="preg-control"
                                        />
                                        <InputError
                                            :message="form.errors.first_name"
                                        />
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <Label
                                            for="last_name"
                                            class="preg-label"
                                        >
                                            Apellidos
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <Input
                                            id="last_name"
                                            v-model="form.last_name"
                                            name="last_name"
                                            type="text"
                                            required
                                            placeholder="Ej. Pérez García"
                                            class="preg-control"
                                        />
                                        <InputError
                                            :message="form.errors.last_name"
                                        />
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <Label
                                            for="nacionality"
                                            class="preg-label"
                                        >
                                            Nacionalidad
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <Select v-model="form.nacionality">
                                            <SelectTrigger
                                                id="nacionality"
                                                class="preg-select-trigger w-100"
                                            >
                                                <SelectValue
                                                    placeholder="Seleccione"
                                                />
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

                                    <div class="col-12 col-md-8">
                                        <Label for="dni" class="preg-label">
                                            Documento de identidad
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <div class="preg-input-wrap">
                                            <span
                                                class="preg-input-icon"
                                                aria-hidden="true"
                                            >
                                                <IdCard :size="16" />
                                            </span>
                                            <Input
                                                id="dni"
                                                v-model="form.dni"
                                                name="dni"
                                                inputmode="numeric"
                                                pattern="[0-9]+"
                                                required
                                                placeholder="12345678"
                                                class="preg-control preg-control--with-icon clinic-tabular"
                                                :class="{
                                                    'preg-control--conflict':
                                                        dniExists || dniInvalid,
                                                }"
                                            />
                                        </div>
                                        <InputError
                                            :message="form.errors.dni"
                                        />
                                        <Transition name="preg-fade">
                                            <p
                                                v-if="dniChecking"
                                                class="preg-hint mb-0"
                                            >
                                                Verificando número de
                                                documento...
                                            </p>
                                            <p
                                                v-else-if="
                                                    (dniExists || dniInvalid) &&
                                                    dniMessage
                                                "
                                                role="alert"
                                                class="preg-feedback preg-feedback--error mb-0"
                                            >
                                                <AlertCircle
                                                    :size="15"
                                                    aria-hidden="true"
                                                />
                                                <span>{{ dniMessage }}</span>
                                            </p>
                                            <p
                                                v-else-if="
                                                    dniMessage &&
                                                    !dniExists &&
                                                    !dniInvalid
                                                "
                                                class="preg-feedback preg-feedback--success mb-0"
                                            >
                                                <CheckCircle2
                                                    :size="15"
                                                    aria-hidden="true"
                                                />
                                                <span>{{ dniMessage }}</span>
                                            </p>
                                        </Transition>
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <Label
                                            for="birth_date"
                                            class="preg-label"
                                        >
                                            Fecha de nacimiento
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <div class="preg-input-wrap">
                                            <span
                                                class="preg-input-icon"
                                                aria-hidden="true"
                                            >
                                                <Calendar :size="16" />
                                            </span>
                                            <Input
                                                id="birth_date"
                                                v-model="form.birth_date"
                                                name="birth_date"
                                                type="date"
                                                :min="birthDateMin"
                                                :max="birthDateMax"
                                                required
                                                class="preg-control preg-control--with-icon clinic-tabular"
                                            />
                                        </div>
                                        <InputError
                                            :message="form.errors.birth_date"
                                        />
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <Label for="gender" class="preg-label">
                                            Género
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <Select v-model="form.gender">
                                            <SelectTrigger
                                                id="gender"
                                                class="preg-select-trigger w-100"
                                            >
                                                <SelectValue
                                                    placeholder="Seleccione género"
                                                />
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
                                        <InputError
                                            :message="form.errors.gender"
                                        />
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <Label
                                            for="phone_mobile"
                                            class="preg-label"
                                        >
                                            Teléfono móvil
                                            <span class="preg-required">*</span>
                                        </Label>
                                        <div class="preg-input-wrap">
                                            <span
                                                class="preg-input-icon"
                                                aria-hidden="true"
                                            >
                                                <Phone :size="16" />
                                            </span>
                                            <Input
                                                id="phone_mobile"
                                                v-model="form.phone_mobile"
                                                name="phone_mobile"
                                                type="tel"
                                                required
                                                placeholder="04141234567"
                                                class="preg-control preg-control--with-icon clinic-tabular"
                                            />
                                        </div>
                                        <InputError
                                            :message="form.errors.phone_mobile"
                                        />
                                    </div>
                                </div>
                            </div>

                            <Collapsible
                                v-model:open="geoOpen"
                                class="preg-collapsible"
                            >
                                <CollapsibleTrigger
                                    class="preg-collapsible-trigger"
                                >
                                    <span class="preg-collapsible-title">
                                        <MapPin
                                            :size="16"
                                            class="preg-section-icon"
                                            aria-hidden="true"
                                        />
                                        <span
                                            >Ubicación y teléfono local
                                            (opcional)</span
                                        >
                                    </span>
                                    <ChevronDown
                                        :size="18"
                                        class="preg-chevron"
                                        :class="{
                                            'preg-chevron--open': geoOpen,
                                        }"
                                        aria-hidden="true"
                                    />
                                </CollapsibleTrigger>

                                <CollapsibleContent
                                    class="preg-collapsible-body"
                                >
                                    <div class="row g-3">
                                        <div class="col-12 col-md-4">
                                            <Label
                                                for="phone_landline"
                                                class="preg-label"
                                            >
                                                Teléfono local
                                            </Label>
                                            <Input
                                                id="phone_landline"
                                                v-model="form.phone_landline"
                                                name="phone_landline"
                                                type="tel"
                                                placeholder="02121234567"
                                                class="preg-control clinic-tabular"
                                            />
                                            <InputError
                                                :message="
                                                    form.errors.phone_landline
                                                "
                                            />
                                        </div>

                                        <div class="col-12 col-md-4">
                                            <div
                                                class="d-flex align-items-center justify-content-between mb-1"
                                            >
                                                <Label
                                                    for="state_id"
                                                    class="preg-label mb-0"
                                                >
                                                    Estado
                                                </Label>
                                                <button
                                                    v-if="form.state_id"
                                                    type="button"
                                                    class="preg-clear-chip"
                                                    @click="clearGeoSelection"
                                                >
                                                    <X
                                                        :size="12"
                                                        aria-hidden="true"
                                                    />
                                                    <span>Limpiar</span>
                                                </button>
                                            </div>
                                            <Select
                                                v-model="selectedStateModel"
                                            >
                                                <SelectTrigger
                                                    id="state_id"
                                                    class="preg-select-trigger w-100"
                                                >
                                                    <SelectValue
                                                        placeholder="Seleccione un estado"
                                                    />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem
                                                        v-for="state in availableStates"
                                                        :key="state.id"
                                                        :value="
                                                            String(state.id)
                                                        "
                                                    >
                                                        {{ state.name }}
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                :message="form.errors.state_id"
                                            />
                                        </div>

                                        <div class="col-12 col-md-4">
                                            <Label
                                                for="municipality_id"
                                                class="preg-label"
                                            >
                                                Municipio
                                            </Label>
                                            <Select
                                                v-model="
                                                    selectedMunicipalityModel
                                                "
                                                :disabled="
                                                    form.state_id === '' ||
                                                    filteredMunicipalities.length ===
                                                        0
                                                "
                                            >
                                                <SelectTrigger
                                                    id="municipality_id"
                                                    class="preg-select-trigger w-100"
                                                >
                                                    <SelectValue
                                                        placeholder="Seleccione municipio"
                                                    />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem
                                                        v-for="municipality in filteredMunicipalities"
                                                        :key="municipality.id"
                                                        :value="
                                                            String(
                                                                municipality.id,
                                                            )
                                                        "
                                                    >
                                                        {{ municipality.name }}
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                :message="
                                                    form.errors.municipality_id
                                                "
                                            />
                                        </div>

                                        <div class="col-12">
                                            <Label
                                                for="address"
                                                class="preg-label"
                                            >
                                                Dirección de habitación
                                            </Label>
                                            <Input
                                                id="address"
                                                v-model="form.address"
                                                name="address"
                                                type="text"
                                                placeholder="Av., calle, edificio, referencia..."
                                                class="preg-control"
                                            />
                                            <InputError
                                                :message="form.errors.address"
                                            />
                                        </div>
                                    </div>
                                </CollapsibleContent>
                            </Collapsible>

                            <div class="preg-checklist">
                                <p
                                    class="clinic-text-xs fw-semibold text-body-secondary mb-2"
                                >
                                    Requisitos previos para registrar:
                                </p>
                                <ul class="preg-checklist-grid mb-0">
                                    <li
                                        v-for="item in checklistItems"
                                        :key="item.key"
                                        class="preg-checklist-item clinic-text-xs"
                                        :class="{ 'is-done': item.done }"
                                    >
                                        <span
                                            class="preg-check-dot"
                                            aria-hidden="true"
                                        >
                                            <Check v-if="item.done" :size="12" />
                                        </span>
                                        <span>{{ item.label }}</span>
                                    </li>
                                </ul>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-end gap-2 pt-2"
                            >
                                <Link
                                    :href="dashboardHomeUrl"
                                    class="preg-btn preg-btn--ghost"
                                >
                                    Cancelar
                                </Link>

                                <Button
                                    type="submit"
                                    class="preg-submit-btn"
                                    :disabled="!canSubmit"
                                    data-test="register-patient-submit"
                                >
                                    <Spinner v-if="form.processing" />
                                    <UserPlus
                                        v-else
                                        :size="16"
                                        aria-hidden="true"
                                    />
                                    <span>Registrar Paciente</span>
                                </Button>
                            </div>
                        </form>
                    </section>
                </Transition>
            </div>

            <!-- Panel inspector lateral -->
            <aside class="col-12 col-lg-4 preg-aside-sticky">
                <section class="app-surface-card preg-side-card mb-3">
                    <h2 class="clinic-text-title fw-semibold mb-2">
                        ¿Cómo funciona este registro?
                    </h2>
                    <ol class="preg-steps-list clinic-text-sm mb-0">
                        <li>
                            Se crea la cuenta con rol <strong>Paciente</strong> y
                            perfil completo listo para agendar citas.
                        </li>
                        <li>
                            El sistema asigna automáticamente una
                            <strong>contraseña temporal segura</strong> (no
                            visible en texto plano).
                        </li>
                        <li>
                            El paciente recibe un
                            <strong>correo con un enlace único</strong> para
                            definir su propia contraseña.
                        </li>
                    </ol>
                </section>

                <section class="app-surface-card preg-side-card">
                    <div
                        class="d-flex align-items-center justify-content-between mb-3"
                    >
                        <h2 class="clinic-text-title fw-semibold mb-0">
                            Registrados recientemente
                        </h2>
                        <span
                            class="badge rounded-pill text-bg-secondary clinic-tabular"
                        >
                            {{ recentPatients.length }}
                        </span>
                    </div>

                    <div
                        v-if="recentPatients.length === 0"
                        class="preg-empty clinic-text-sm text-body-secondary"
                    >
                        Aún no has registrado pacientes en esta cuenta.
                    </div>

                    <ul v-else class="preg-recent-list mb-0">
                        <li
                            v-for="patient in recentPatients"
                            :key="patient.id"
                            class="preg-recent-item"
                        >
                            <div class="fw-semibold clinic-text-sm text-break">
                                {{ patient.fullName }}
                            </div>
                            <div
                                class="clinic-text-xs text-body-secondary clinic-tabular"
                            >
                                {{ patient.dniFormatted }} ·
                                {{ patient.phoneMobile || 'Sin móvil' }}
                            </div>
                            <div
                                class="clinic-text-xs text-body-secondary text-break"
                            >
                                {{ patient.email }}
                            </div>
                            <div class="clinic-text-xs text-body-secondary">
                                {{ formatDateTime(patient.createdAt) }}
                            </div>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.preg-page {
    max-width: 1380px;
    overflow-x: clip;
}

.preg-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.preg-header-copy {
    min-width: 0;
    max-width: 48rem;
}

.preg-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-weight: 600;
}

.preg-subtitle {
    color: var(--bs-secondary-color);
    margin-top: 0.35rem;
    line-height: 1.5;
}

.preg-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.preg-card,
.preg-side-card {
    padding: clamp(1.1rem, 2.2vw, 1.65rem);
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background: var(--clinic-glass-surface-bg);
    box-shadow: var(--clinic-shadow-xs);
}

.preg-aside-sticky {
    position: static;
}

@media (min-width: 992px) {
    .preg-aside-sticky {
        position: sticky;
        top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
    }
}

.preg-card-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1.1rem;
}

.preg-progress-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.3rem 0.75rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.preg-security-banner {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.85rem 1rem;
    margin-bottom: 1.25rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border: 1px solid var(--bs-info-border-subtle);
    line-height: 1.45;
}

.preg-form {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.preg-section {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.preg-section-head {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding-bottom: 0.45rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.preg-section-icon {
    color: var(--bs-primary);
    flex-shrink: 0;
}

.preg-section-title {
    font-size: var(--clinic-text-base);
    font-weight: 600;
    color: var(--bs-body-color);
}

.preg-label {
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    color: var(--bs-body-color);
    margin-bottom: 0.35rem;
    display: inline-block;
}

.preg-required {
    color: var(--bs-danger);
    font-weight: 700;
}

.preg-input-wrap {
    position: relative;
}

.preg-input-icon {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    padding-inline-start: 0.8rem;
    pointer-events: none;
    color: var(--bs-secondary-color);
    transition:
        color 180ms var(--clinic-ease-smooth),
        transform 200ms var(--clinic-ease-out);
}

.preg-input-wrap:focus-within .preg-input-icon {
    color: var(--bs-primary);
    transform: scale(1.06);
}

.preg-control,
.preg-select-trigger {
    min-height: 2.75rem;
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
    transition:
        border-color 180ms var(--clinic-ease-smooth),
        box-shadow 180ms var(--clinic-ease-smooth);
}

.preg-control--with-icon {
    padding-inline-start: 2.45rem;
}

.preg-control--conflict {
    border-style: dashed;
    border-width: 2px;
    border-color: var(--bs-danger);
    background-color: color-mix(
        in srgb,
        var(--bs-danger-bg-subtle) 50%,
        var(--clinic-input-bg)
    );
}

.preg-hint {
    margin-top: 0.3rem;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.preg-feedback {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    margin-top: 0.3rem;
    font-size: var(--clinic-text-xs);
    font-weight: 500;
}

.preg-feedback--error {
    color: var(--bs-danger-text-emphasis);
}

.preg-feedback--success {
    color: var(--bs-success-text-emphasis);
}

.preg-collapsible {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-glass-subtle-bg);
}

.preg-collapsible-trigger {
    width: 100%;
    min-height: 2.85rem;
    padding: 0.65rem 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    background: transparent;
    border: 0;
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    cursor: pointer;
}

.preg-collapsible-title {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.preg-chevron {
    transition: transform 200ms var(--clinic-ease-out);
}

.preg-chevron--open {
    transform: rotate(180deg);
}

.preg-collapsible-body {
    padding: 0.85rem 1rem 1rem;
    border-top: 1px solid var(--bs-border-color);
}

.preg-clear-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.5rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    cursor: pointer;
}

.preg-clear-chip:hover {
    color: var(--bs-body-color);
    border-color: var(--bs-primary-border-subtle);
}

.preg-checklist {
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.preg-checklist-grid {
    list-style: none;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
    gap: 0.45rem 0.75rem;
}

.preg-checklist-item {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    color: var(--bs-secondary-color);
}

.preg-checklist-item.is-done {
    color: var(--bs-success-text-emphasis);
    font-weight: 500;
}

.preg-check-dot {
    width: 1.125rem;
    height: 1.125rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.preg-checklist-item.is-done .preg-check-dot {
    border-color: var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.preg-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding: 0.5rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    text-decoration: none;
    border: 1px solid transparent;
    transition:
        background-color 180ms var(--clinic-ease-smooth),
        border-color 180ms var(--clinic-ease-smooth),
        color 180ms var(--clinic-ease-smooth),
        transform 140ms var(--clinic-ease-out);
}

.preg-btn--ghost {
    border-color: var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
}

.preg-btn--ghost:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.preg-btn--outline {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.preg-btn--outline:hover {
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.preg-submit-btn,
.preg-action-btn {
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-weight: 600;
}

.preg-submit-btn:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

/* Confirmation card */
.preg-confirmation {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1.25rem;
    padding-block: 2rem;
}

.preg-confirm-icon {
    width: 4.5rem;
    height: 4.5rem;
    border-radius: 9999px;
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.preg-summary-grid {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr));
    gap: 0.85rem;
}

.preg-summary-item {
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.preg-confirm-notice {
    width: 100%;
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border: 1px solid var(--bs-info-border-subtle);
}

.preg-confirm-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.65rem;
    width: 100%;
}

/* Sidebar cards */
.preg-steps-list {
    padding-inline-start: 1.2rem;
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    color: var(--bs-secondary-color);
    line-height: 1.5;
}

.preg-empty {
    padding: 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-border-color);
    text-align: center;
}

.preg-recent-list {
    list-style: none;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.preg-recent-item {
    padding: 0.7rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}

.preg-fade-enter-active,
.preg-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-smooth),
        transform 180ms var(--clinic-ease-out);
}

.preg-fade-enter-from,
.preg-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .preg-fade-enter-active,
    .preg-fade-leave-active,
    .preg-btn,
    .preg-control,
    .preg-select-trigger,
    .preg-input-icon,
    .preg-chevron {
        transition: none;
    }
}
</style>
