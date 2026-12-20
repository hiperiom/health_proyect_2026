<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    Calendar,
    Check,
    CheckCircle2,
    ChevronDown,
    IdCard,
    LogOut,
    MapPin,
    Phone,
    ShieldCheck,
    User,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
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
import { useAppName } from '@/composables/useAppName';
import { store as storeCompleteProfile } from '@/routes/patient/profile/complete';
import { checkDni } from '@/routes/profile';
import { login as logoutToLogin } from '@/routes/register/welcome';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

type InitialProfile = {
    firstName: string;
    lastName: string;
    nacionality: string;
    dni: string;
    birthDate: string;
    gender: string;
    phoneMobile: string;
    phoneLandline: string;
    stateId: number | null;
    municipalityId: number | null;
    address: string;
};

const props = defineProps<{
    userEmail: string;
    profile: InitialProfile;
    availableNacionalities: UserNacionalityOption[];
    availableGenders: UserGenderOption[];
    availableStates: StateOption[];
    availableMunicipalities: MunicipalityOption[];
}>();

const { appName } = useAppName();
const loggingOut = ref(false);
const geoOpen = ref(
    Boolean(
        props.profile.phoneLandline ||
            props.profile.stateId ||
            props.profile.municipalityId ||
            props.profile.address,
    ),
);

const form = useForm({
    first_name: props.profile.firstName ?? '',
    last_name: props.profile.lastName ?? '',
    nacionality: props.profile.nacionality || 'V',
    dni: props.profile.dni ?? '',
    birth_date: props.profile.birthDate ?? '',
    gender: props.profile.gender ?? '',
    phone_mobile: props.profile.phoneMobile ?? '',
    phone_landline: props.profile.phoneLandline ?? '',
    state_id: props.profile.stateId ? String(props.profile.stateId) : '',
    municipality_id: props.profile.municipalityId
        ? String(props.profile.municipalityId)
        : '',
    address: props.profile.address ?? '',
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

const dniChecking = ref(false);
const dniExists = ref(false);
const dniInvalid = ref(false);
const dniMessage = ref<string | null>(null);

let dniCheckAbort: AbortController | null = null;
let dniCheckTimer: ReturnType<typeof setTimeout> | null = null;
let dniCheckSeq = 0;

const DNI_DIGITS_REGEX = /^\d+$/;

function resetDniState(): void {
    dniExists.value = false;
    dniInvalid.value = false;
    dniMessage.value = null;
}

watch(
    () => form.dni,
    (value) => {
        if (dniCheckTimer) {
            clearTimeout(dniCheckTimer);
            dniCheckTimer = null;
        }

        if (dniCheckAbort) {
            dniCheckAbort.abort();
            dniCheckAbort = null;
        }

        dniChecking.value = false;

        if (dniMessage.value !== null || dniExists.value || dniInvalid.value) {
            resetDniState();
        }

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

        dniCheckTimer = setTimeout(() => {
            void validateDni();
        }, 350);
    },
);

onBeforeUnmount(() => {
    if (dniCheckTimer) {
        clearTimeout(dniCheckTimer);
    }

    if (dniCheckAbort) {
        dniCheckAbort.abort();
    }
});

async function validateDni(): Promise<void> {
    const value = form.dni.trim();

    if (value.length === 0) {
        resetDniState();

        return;
    }

    if (dniCheckAbort) {
        dniCheckAbort.abort();
    }

    const controller = new AbortController();
    dniCheckAbort = controller;
    const seq = ++dniCheckSeq;

    dniChecking.value = true;

    try {
        const url = checkDni.url({ query: { dni: value } });
        const response = await fetch(url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (seq !== dniCheckSeq) {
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
        if (seq === dniCheckSeq) {
            dniChecking.value = false;
        }
    }
}

const currentYear = new Date().getFullYear();
const birthDateMin = '1900-01-01';
const birthDateMax = `${currentYear}-12-31`;

const checklistItems = computed(() => [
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
        !form.processing &&
        !loggingOut.value &&
        !dniChecking.value &&
        !dniExists.value &&
        !dniInvalid.value &&
        completedChecklistCount.value === checklistItems.value.length,
);

function clearGeoSelection(): void {
    form.state_id = '';
    form.municipality_id = '';
}

function submitProfile(): void {
    if (!canSubmit.value) {
        return;
    }

    form.post(storeCompleteProfile().url, {
        preserveScroll: true,
    });
}

function handleLogoutToLogin(): void {
    if (loggingOut.value || form.processing) {
        return;
    }

    router.post(
        logoutToLogin().url,
        {},
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                loggingOut.value = true;
            },
            onFinish: () => {
                loggingOut.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="onboarding-stage">
        <Head title="Completa tu perfil de paciente" />
        <AppBackground />

        <main class="onboarding-viewport">
            <header class="onboarding-topbar">
                <button
                    type="button"
                    class="onboarding-logout-btn"
                    :disabled="loggingOut || form.processing"
                    data-test="onboarding-logout-login"
                    @click="handleLogoutToLogin"
                >
                    <Spinner v-if="loggingOut" />
                    <LogOut
                        v-else
                        class="onboarding-icon-sm"
                        aria-hidden="true"
                    />
                    <span>Ir al inicio de sesión</span>
                </button>

                <div class="onboarding-brand">
                    <span class="onboarding-brand-mark" aria-hidden="true">
                        <AppLogoIcon class="onboarding-brand-svg" />
                    </span>
                    <span class="onboarding-brand-name">{{ appName }}</span>
                </div>

                <div class="onboarding-topbar-spacer" aria-hidden="true" />
            </header>

            <section
                class="onboarding-shell"
                aria-labelledby="complete-profile-heading"
            >
                <nav
                    aria-label="Progreso de configuración de paciente"
                    class="onboarding-stepper-wrap"
                >
                    <ol class="onboarding-stepper">
                        <li class="onboarding-step">
                            <span
                                class="onboarding-step-dot onboarding-step-dot--done"
                                aria-hidden="true"
                            >
                                <Check class="onboarding-step-icon" />
                            </span>
                            <span
                                class="onboarding-step-label onboarding-step-label--done"
                            >
                                Cuenta creada
                            </span>
                        </li>

                        <li
                            class="onboarding-step-line onboarding-step-line--active"
                            aria-hidden="true"
                        />

                        <li class="onboarding-step" aria-current="step">
                            <span
                                class="onboarding-step-dot onboarding-step-dot--active"
                                aria-hidden="true"
                            >
                                2
                            </span>
                            <span
                                class="onboarding-step-label onboarding-step-label--active"
                            >
                                Perfil de paciente
                            </span>
                        </li>

                        <li class="onboarding-step-line" aria-hidden="true" />

                        <li class="onboarding-step">
                            <span
                                class="onboarding-step-dot"
                                aria-hidden="true"
                            >
                                3
                            </span>
                            <span class="onboarding-step-label">
                                Dashboard Pacientes
                            </span>
                        </li>
                    </ol>
                </nav>

                <header class="onboarding-header">
                    <div class="onboarding-header-row">
                        <div>
                            <h1
                                id="complete-profile-heading"
                                class="onboarding-title"
                            >
                                Completa tu perfil de paciente
                            </h1>
                            <p class="onboarding-subtitle">
                                Necesitamos tus datos básicos de identificación y
                                contacto para habilitar tu Dashboard de
                                Pacientes (<strong class="onboarding-email">{{
                                    userEmail
                                }}</strong
                                >).
                            </p>
                        </div>

                        <span class="onboarding-progress-pill">
                            {{ completedChecklistCount }}/{{
                                checklistItems.length
                            }}
                            completados
                        </span>
                    </div>
                </header>

                <form
                    class="onboarding-form"
                    novalidate
                    @submit.prevent="submitProfile"
                >
                    <div class="onboarding-section">
                        <div class="onboarding-section-head">
                            <User
                                class="onboarding-section-icon"
                                aria-hidden="true"
                            />
                            <h2 class="onboarding-section-title">
                                Datos personales obligatorios
                            </h2>
                        </div>

                        <div class="onboarding-grid-2">
                            <div class="onboarding-field">
                                <Label
                                    for="first_name"
                                    class="onboarding-label"
                                >
                                    Nombres
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <Input
                                    id="first_name"
                                    v-model="form.first_name"
                                    name="first_name"
                                    type="text"
                                    required
                                    autocomplete="given-name"
                                    placeholder="Ej. María José"
                                    class="onboarding-control"
                                />
                                <InputError :message="form.errors.first_name" />
                            </div>

                            <div class="onboarding-field">
                                <Label
                                    for="last_name"
                                    class="onboarding-label"
                                >
                                    Apellidos
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <Input
                                    id="last_name"
                                    v-model="form.last_name"
                                    name="last_name"
                                    type="text"
                                    required
                                    autocomplete="family-name"
                                    placeholder="Ej. Pérez García"
                                    class="onboarding-control"
                                />
                                <InputError :message="form.errors.last_name" />
                            </div>
                        </div>

                        <div class="onboarding-grid-2">
                            <div class="onboarding-field">
                                <Label
                                    for="nacionality"
                                    class="onboarding-label"
                                >
                                    Nacionalidad
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <Select v-model="form.nacionality">
                                    <SelectTrigger
                                        id="nacionality"
                                        class="onboarding-select-trigger"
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

                            <div class="onboarding-field">
                                <Label for="dni" class="onboarding-label">
                                    Documento de identidad
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <div class="onboarding-input-wrap">
                                    <span
                                        class="onboarding-input-icon"
                                        aria-hidden="true"
                                    >
                                        <IdCard class="onboarding-icon-sm" />
                                    </span>
                                    <Input
                                        id="dni"
                                        v-model="form.dni"
                                        name="dni"
                                        inputmode="numeric"
                                        pattern="[0-9]+"
                                        required
                                        placeholder="12345678"
                                        class="onboarding-control onboarding-control--with-icon"
                                        :class="{
                                            'onboarding-control--conflict':
                                                dniExists || dniInvalid,
                                        }"
                                    />
                                </div>
                                <InputError :message="form.errors.dni" />
                                <p
                                    v-if="dniChecking"
                                    class="onboarding-hint"
                                >
                                    Verificando número de documento...
                                </p>
                                <p
                                    v-else-if="
                                        (dniExists || dniInvalid) && dniMessage
                                    "
                                    role="alert"
                                    class="onboarding-feedback onboarding-feedback--error"
                                >
                                    <AlertCircle
                                        class="onboarding-feedback-icon"
                                        aria-hidden="true"
                                    />
                                    <span>{{ dniMessage }}</span>
                                </p>
                                <p
                                    v-else-if="
                                        dniMessage && !dniExists && !dniInvalid
                                    "
                                    class="onboarding-feedback onboarding-feedback--success"
                                >
                                    <CheckCircle2
                                        class="onboarding-feedback-icon"
                                        aria-hidden="true"
                                    />
                                    <span>{{ dniMessage }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="onboarding-grid-3">
                            <div class="onboarding-field">
                                <Label
                                    for="birth_date"
                                    class="onboarding-label"
                                >
                                    Fecha de nacimiento
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <div class="onboarding-input-wrap">
                                    <span
                                        class="onboarding-input-icon"
                                        aria-hidden="true"
                                    >
                                        <Calendar class="onboarding-icon-sm" />
                                    </span>
                                    <Input
                                        id="birth_date"
                                        v-model="form.birth_date"
                                        name="birth_date"
                                        type="date"
                                        :min="birthDateMin"
                                        :max="birthDateMax"
                                        required
                                        class="onboarding-control onboarding-control--with-icon"
                                    />
                                </div>
                                <InputError :message="form.errors.birth_date" />
                            </div>

                            <div class="onboarding-field">
                                <Label for="gender" class="onboarding-label">
                                    Género
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <Select v-model="form.gender">
                                    <SelectTrigger
                                        id="gender"
                                        class="onboarding-select-trigger"
                                    >
                                        <SelectValue
                                            placeholder="Seleccione tu género"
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
                                <InputError :message="form.errors.gender" />
                            </div>

                            <div class="onboarding-field">
                                <Label
                                    for="phone_mobile"
                                    class="onboarding-label"
                                >
                                    Teléfono móvil
                                    <span class="onboarding-required">*</span>
                                </Label>
                                <div class="onboarding-input-wrap">
                                    <span
                                        class="onboarding-input-icon"
                                        aria-hidden="true"
                                    >
                                        <Phone class="onboarding-icon-sm" />
                                    </span>
                                    <Input
                                        id="phone_mobile"
                                        v-model="form.phone_mobile"
                                        name="phone_mobile"
                                        type="tel"
                                        required
                                        autocomplete="tel"
                                        placeholder="04141234567"
                                        class="onboarding-control onboarding-control--with-icon"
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
                        class="onboarding-collapsible"
                    >
                        <CollapsibleTrigger class="onboarding-collapsible-trigger">
                            <span class="onboarding-collapsible-title">
                                <MapPin
                                    class="onboarding-section-icon"
                                    aria-hidden="true"
                                />
                                <span>
                                    Ubicación y teléfono local (opcional)
                                </span>
                            </span>
                            <ChevronDown
                                class="onboarding-chevron"
                                :class="{ 'onboarding-chevron--open': geoOpen }"
                                aria-hidden="true"
                            />
                        </CollapsibleTrigger>

                        <CollapsibleContent class="onboarding-collapsible-body">
                            <div class="onboarding-grid-3">
                                <div class="onboarding-field">
                                    <Label
                                        for="phone_landline"
                                        class="onboarding-label"
                                    >
                                        Teléfono local
                                    </Label>
                                    <Input
                                        id="phone_landline"
                                        v-model="form.phone_landline"
                                        name="phone_landline"
                                        type="tel"
                                        placeholder="02121234567"
                                        class="onboarding-control"
                                    />
                                    <InputError
                                        :message="form.errors.phone_landline"
                                    />
                                </div>

                                <div class="onboarding-field">
                                    <div class="onboarding-label-row">
                                        <Label
                                            for="state_id"
                                            class="onboarding-label"
                                        >
                                            Estado
                                        </Label>
                                        <button
                                            v-if="form.state_id"
                                            type="button"
                                            class="onboarding-clear-chip"
                                            @click="clearGeoSelection"
                                        >
                                            <X
                                                class="onboarding-chip-icon"
                                                aria-hidden="true"
                                            />
                                            <span>Limpiar</span>
                                        </button>
                                    </div>
                                    <Select v-model="selectedStateModel">
                                        <SelectTrigger
                                            id="state_id"
                                            class="onboarding-select-trigger"
                                        >
                                            <SelectValue
                                                placeholder="Seleccione un estado"
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                v-for="state in availableStates"
                                                :key="state.id"
                                                :value="String(state.id)"
                                            >
                                                {{ state.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        :message="form.errors.state_id"
                                    />
                                </div>

                                <div class="onboarding-field">
                                    <Label
                                        for="municipality_id"
                                        class="onboarding-label"
                                    >
                                        Municipio
                                    </Label>
                                    <Select
                                        v-model="selectedMunicipalityModel"
                                        :disabled="!form.state_id"
                                    >
                                        <SelectTrigger
                                            id="municipality_id"
                                            class="onboarding-select-trigger"
                                        >
                                            <SelectValue
                                                placeholder="Seleccione un municipio"
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                v-for="municipality in filteredMunicipalities"
                                                :key="municipality.id"
                                                :value="String(municipality.id)"
                                            >
                                                {{ municipality.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        :message="form.errors.municipality_id"
                                    />
                                </div>
                            </div>

                            <div class="onboarding-field">
                                <Label for="address" class="onboarding-label">
                                    Domicilio
                                </Label>
                                <Input
                                    id="address"
                                    v-model="form.address"
                                    name="address"
                                    type="text"
                                    placeholder="Ej. Av. Principal, Edif. Salud, Piso 2, Apto 2B"
                                    class="onboarding-control"
                                />
                                <InputError :message="form.errors.address" />
                            </div>
                        </CollapsibleContent>
                    </Collapsible>

                    <div class="onboarding-footer">
                        <ul
                            class="onboarding-checklist"
                            aria-label="Requisitos previos del perfil"
                        >
                            <li
                                v-for="item in checklistItems"
                                :key="item.key"
                                class="onboarding-check-item"
                                :class="{
                                    'onboarding-check-item--done': item.done,
                                }"
                            >
                                <CheckCircle2
                                    v-if="item.done"
                                    class="onboarding-check-icon"
                                    aria-hidden="true"
                                />
                                <span
                                    v-else
                                    class="onboarding-check-dot"
                                    aria-hidden="true"
                                />
                                <span>{{ item.label }}</span>
                            </li>
                        </ul>

                        <div class="onboarding-cta-row">
                            <p class="onboarding-security-note">
                                <ShieldCheck
                                    class="onboarding-icon-sm"
                                    aria-hidden="true"
                                />
                                <span>
                                    Luego podrás actualizar estos datos o subir
                                    tu fotografía en Configuración de Perfil.
                                </span>
                            </p>

                            <Button
                                type="submit"
                                class="onboarding-submit-btn"
                                :disabled="!canSubmit"
                                data-test="complete-patient-profile-button"
                            >
                                <Spinner v-if="form.processing" />
                                <span>
                                    Guardar y entrar al Dashboard de Pacientes
                                </span>
                            </Button>
                        </div>
                    </div>
                </form>
            </section>
        </main>
    </div>
</template>

<style scoped>
.onboarding-stage {
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.onboarding-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1.25rem;
    padding: clamp(1rem, 3vw, 2.25rem) clamp(0.875rem, 3vw, 2rem);
}

.onboarding-topbar {
    width: 100%;
    max-width: 58rem;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    gap: 0.75rem;
}

.onboarding-logout-btn {
    justify-self: start;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.5rem;
    padding: 0.45rem 0.9rem;
    border-radius: 0.75rem;
    background: var(--clinic-glass-shell-bg);
    border: 1px solid var(--clinic-glass-shell-border);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    cursor: pointer;
    -webkit-backdrop-filter: blur(14px);
    backdrop-filter: blur(14px);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.onboarding-logout-btn:hover:not(:disabled) {
    border-color: var(--bs-primary);
    background: var(--clinic-glass-surface-bg);
    transform: translate3d(0, -1px, 0);
}

.onboarding-logout-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.onboarding-logout-btn:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.onboarding-logout-btn:disabled {
    cursor: not-allowed;
    background: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.onboarding-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    background: var(--clinic-glass-shell-bg);
    border: 1px solid var(--clinic-glass-shell-border);
    -webkit-backdrop-filter: blur(14px);
    backdrop-filter: blur(14px);
}

.onboarding-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.875rem;
    height: 1.875rem;
    border-radius: 0.5rem;
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.onboarding-brand-svg {
    width: 1.05rem;
    height: 1.05rem;
}

.onboarding-brand-name {
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-body-color);
}

.onboarding-topbar-spacer {
    display: block;
}

@media (max-width: 639px) {
    .onboarding-topbar {
        grid-template-columns: auto 1fr;
    }

    .onboarding-brand {
        justify-self: end;
    }

    .onboarding-topbar-spacer {
        display: none;
    }
}

.onboarding-shell {
    width: 100%;
    max-width: 58rem;
    padding: clamp(1.25rem, 3.5vw, 2.25rem);
    border-radius: 1.375rem;
    background: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    backdrop-filter: blur(16px) saturate(140%);
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    animation: onboarding-enter 260ms var(--clinic-ease-page) both;
}

@supports not (backdrop-filter: blur(1px)) {
    .onboarding-logout-btn,
    .onboarding-brand,
    .onboarding-shell {
        background: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .onboarding-logout-btn,
    .onboarding-brand,
    .onboarding-shell {
        background: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}

.onboarding-stepper-wrap {
    display: flex;
    justify-content: center;
}

.onboarding-stepper {
    list-style: none;
    margin: 0;
    padding: 0.45rem 0.875rem;
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border-radius: 999px;
    background: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
}

.onboarding-step {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.onboarding-step-dot {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.onboarding-step-dot--done {
    background: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.onboarding-step-dot--active {
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
    border-color: var(--bs-primary);
}

.onboarding-step-icon {
    width: 0.875rem;
    height: 0.875rem;
}

.onboarding-step-label {
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.onboarding-step-label--done {
    color: var(--bs-success-text-emphasis);
}

.onboarding-step-label--active {
    color: var(--bs-body-color);
    font-weight: 600;
}

.onboarding-step-line {
    width: 1.25rem;
    height: 2px;
    border-radius: 999px;
    background: var(--bs-border-color);
}

.onboarding-step-line--active {
    background: var(--bs-primary);
}

.onboarding-header-row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem 1.25rem;
}

.onboarding-title {
    margin: 0;
    font-size: var(--clinic-text-page);
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--bs-body-color);
    line-height: 1.25;
}

.onboarding-subtitle {
    margin: 0.375rem 0 0;
    font-size: var(--clinic-text-sm);
    color: var(--bs-secondary-color);
    line-height: 1.5;
}

.onboarding-email {
    color: var(--bs-body-color);
    font-weight: 600;
}

.onboarding-progress-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.35rem 0.8rem;
    border-radius: 999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    white-space: nowrap;
    background: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.onboarding-form {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.onboarding-section {
    padding: 1.25rem;
    border-radius: 1rem;
    background: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.onboarding-section-head {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.onboarding-section-icon {
    width: 1.05rem;
    height: 1.05rem;
    color: var(--bs-primary);
    flex-shrink: 0;
}

.onboarding-section-title {
    margin: 0;
    font-size: var(--clinic-text-title);
    font-weight: 600;
    color: var(--bs-body-color);
}

.onboarding-grid-2 {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
}

.onboarding-grid-3 {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
}

@media (min-width: 768px) {
    .onboarding-grid-2 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .onboarding-grid-3 {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

.onboarding-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    min-width: 0;
}

.onboarding-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.onboarding-label {
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    color: var(--bs-body-color);
}

.onboarding-required {
    color: var(--bs-danger);
    font-weight: 600;
}

.onboarding-input-wrap {
    position: relative;
}

.onboarding-input-icon {
    position: absolute;
    inset-block: 0;
    left: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    padding-left: 0.85rem;
    pointer-events: none;
    color: var(--bs-secondary-color);
}

.onboarding-icon-sm {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
}

.onboarding-control,
:deep(.onboarding-select-trigger) {
    min-height: 2.75rem;
    border-radius: 0.75rem;
    background-color: var(--clinic-input-bg);
    border: 1px solid var(--clinic-input-border);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.onboarding-control--with-icon {
    padding-left: 2.45rem;
}

.onboarding-control:hover:not(:focus):not(:disabled),
:deep(.onboarding-select-trigger:hover:not(:focus):not(:disabled)) {
    border-color: rgba(var(--bs-primary-rgb), 0.48);
}

.onboarding-control:focus,
:deep(.onboarding-select-trigger:focus),
:deep(.onboarding-select-trigger:focus-visible) {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    outline: none;
}

.onboarding-control--conflict {
    border-width: 2px;
    border-style: dashed;
    border-color: var(--bs-danger);
    background-color: var(--bs-danger-bg-subtle);
}

.onboarding-hint {
    margin: 0;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.onboarding-feedback {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 0.35rem;
    font-size: var(--clinic-text-xs);
    font-weight: 500;
}

.onboarding-feedback--error {
    color: var(--bs-danger-text-emphasis);
}

.onboarding-feedback--success {
    color: var(--bs-success-text-emphasis);
}

.onboarding-feedback-icon {
    width: 0.9375rem;
    height: 0.9375rem;
    margin-top: 0.1rem;
    flex-shrink: 0;
}

.onboarding-collapsible {
    border-radius: 1rem;
    background: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    overflow: hidden;
}

.onboarding-collapsible-trigger {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.95rem 1.25rem;
    background: transparent;
    border: none;
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    cursor: pointer;
    text-align: left;
    transition: background-color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.onboarding-collapsible-trigger:hover {
    background: var(--clinic-surface-hover);
}

.onboarding-collapsible-trigger:focus-visible {
    outline: 2px solid transparent;
    box-shadow: inset 0 0 0 2px var(--bs-primary);
}

.onboarding-collapsible-title {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.onboarding-chevron {
    width: 1rem;
    height: 1rem;
    color: var(--bs-secondary-color);
    transition: transform var(--clinic-duration-panel) var(--clinic-ease-out);
}

.onboarding-chevron--open {
    transform: rotate(180deg);
}

.onboarding-collapsible-body {
    padding: 1rem 1.25rem 1.25rem;
    border-top: 1px solid var(--bs-border-color);
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.onboarding-clear-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.55rem;
    border-radius: 999px;
    border: 1px solid var(--bs-border-color);
    background: var(--clinic-surface);
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.onboarding-clear-chip:hover {
    color: var(--bs-body-color);
    border-color: var(--bs-primary);
}

.onboarding-clear-chip:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.onboarding-chip-icon {
    width: 0.75rem;
    height: 0.75rem;
}

.onboarding-footer {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding-top: 0.25rem;
}

.onboarding-checklist {
    list-style: none;
    margin: 0;
    padding: 0.75rem 1rem;
    border-radius: 0.875rem;
    background: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    display: flex;
    flex-wrap: wrap;
    gap: 0.625rem 1.25rem;
}

.onboarding-check-item {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.onboarding-check-item--done {
    color: var(--bs-success-text-emphasis);
}

.onboarding-check-icon {
    width: 0.9375rem;
    height: 0.9375rem;
    color: var(--bs-success);
    flex-shrink: 0;
}

.onboarding-check-dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 999px;
    border: 2px solid var(--bs-border-color);
    margin: 0 0.2rem;
    flex-shrink: 0;
}

.onboarding-cta-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.onboarding-security-note {
    margin: 0;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.onboarding-submit-btn {
    min-height: 2.875rem;
    padding: 0 1.4rem;
    border-radius: 0.75rem;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
    border: 1px solid var(--bs-primary);
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.onboarding-submit-btn:hover:not(:disabled) {
    transform: translate3d(0, -1px, 0);
    box-shadow: var(--clinic-shadow-glass);
}

.onboarding-submit-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.onboarding-submit-btn:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.onboarding-submit-btn:disabled {
    opacity: 1;
    cursor: not-allowed;
    background: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    transform: none;
}

@keyframes onboarding-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 12px, 0) scale(0.99);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .onboarding-shell {
        animation: none;
    }

    .onboarding-logout-btn,
    .onboarding-control,
    :deep(.onboarding-select-trigger),
    .onboarding-collapsible-trigger,
    .onboarding-chevron,
    .onboarding-clear-chip,
    .onboarding-submit-btn {
        transition: none;
    }
}
</style>
