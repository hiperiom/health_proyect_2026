<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2, ChevronDown } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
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
import UsersProfilePhotoUploader from '@/components/UsersProfilePhotoUploader.vue';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

type ProfileData = {
    usersProfileId: number | null;
    photoUrl: string | null;
    firstName: string | null;
    lastName: string | null;
    nacionality: string | null;
    dni: string | null;
    birthDate: string | null;
    gender: string | null;
    phoneMobile: string | null;
    phoneLandline: string | null;
    stateId: number | null;
    municipalityId: number | null;
    address: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
};

const props = defineProps<{
    mustVerifyEmail: boolean;
    status?: string;
    profile: ProfileData;
    availableNacionalities: UserNacionalityOption[];
    availableGenders: UserGenderOption[];
    availableStates: StateOption[];
    availableMunicipalities: MunicipalityOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Configuración del perfil',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const profileOpen = ref(true);
const geoOpen = ref(
    Boolean(
        props.profile.stateId ||
            props.profile.municipalityId ||
            props.profile.address,
    ),
);

const photoUrlValue = ref<string | null>(props.profile.photoUrl);
const emailValue = ref<string>(user.value.email ?? '');
const firstNameValue = ref<string>(props.profile.firstName ?? '');
const lastNameValue = ref<string>(props.profile.lastName ?? '');
const nacionalityValue = ref<string>(props.profile.nacionality ?? 'V');
const dniValue = ref<string>(props.profile.dni ?? '');
const birthDateValue = ref<string>(props.profile.birthDate ?? '');
const genderValue = ref<string>(props.profile.gender ?? 'M');
const phoneMobileValue = ref<string>(props.profile.phoneMobile ?? '');
const phoneLandlineValue = ref<string>(props.profile.phoneLandline ?? '');
const selectedStateId = ref<string | null>(
    props.profile.stateId ? String(props.profile.stateId) : null,
);
const municipalityIdValue = ref<string>(
    props.profile.municipalityId ? String(props.profile.municipalityId) : '',
);
const addressValue = ref<string>(props.profile.address ?? '');

const computedUserName = computed<string>(() => {
    const composed = `${firstNameValue.value.trim()} ${lastNameValue.value.trim()}`.trim();

    return composed !== '' ? composed : (user.value.name ?? '');
});

const filteredMunicipalities = computed<MunicipalityOption[]>(() => {
    if (selectedStateId.value === null) {
        return [];
    }

    const stateIdNum = parseInt(selectedStateId.value, 10);

    return props.availableMunicipalities.filter(
        (m) => m.state_id === stateIdNum,
    );
});

watch(
    () => props.profile,
    (next) => {
        photoUrlValue.value = next.photoUrl;
        firstNameValue.value = next.firstName ?? '';
        lastNameValue.value = next.lastName ?? '';
        nacionalityValue.value = next.nacionality ?? 'V';
        dniValue.value = next.dni ?? '';
        birthDateValue.value = next.birthDate ?? '';
        genderValue.value = next.gender ?? 'M';
        phoneMobileValue.value = next.phoneMobile ?? '';
        phoneLandlineValue.value = next.phoneLandline ?? '';
        selectedStateId.value = next.stateId ? String(next.stateId) : null;
        municipalityIdValue.value = next.municipalityId
            ? String(next.municipalityId)
            : '';
        addressValue.value = next.address ?? '';
    },
    { deep: true },
);

watch(
    () => user.value.email,
    (nextEmail) => {
        emailValue.value = nextEmail ?? '';
    },
);

watch(selectedStateId, () => {
    if (
        municipalityIdValue.value !== '' &&
        !filteredMunicipalities.value.some(
            (m) => String(m.id) === municipalityIdValue.value,
        )
    ) {
        municipalityIdValue.value = '';
    }
});

const emailChecking = ref(false);
const emailExists = ref(false);
const emailMessage = ref<string | null>(null);

let emailCheckAbort: AbortController | null = null;
let emailCheckTimer: ReturnType<typeof setTimeout> | null = null;
let emailCheckSeq = 0;

const dniChecking = ref(false);
const dniExists = ref(false);
const dniInvalid = ref(false);
const dniMessage = ref<string | null>(null);

let dniCheckAbort: AbortController | null = null;
let dniCheckTimer: ReturnType<typeof setTimeout> | null = null;
let dniCheckSeq = 0;

const EMAIL_FORMAT_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const DNI_DIGITS_REGEX = /^\d+$/;

function resetEmailState(): void {
    emailExists.value = false;
    emailMessage.value = null;
}

function resetDniState(): void {
    dniExists.value = false;
    dniInvalid.value = false;
    dniMessage.value = null;
}

watch(emailValue, (value) => {
    if (emailCheckTimer) {
        clearTimeout(emailCheckTimer);
        emailCheckTimer = null;
    }

    if (emailCheckAbort) {
        emailCheckAbort.abort();
        emailCheckAbort = null;
    }

    emailChecking.value = false;

    if (emailMessage.value !== null || emailExists.value) {
        emailMessage.value = null;
        emailExists.value = false;
    }

    const trimmed = value.trim();
    const originalEmail = (user.value.email ?? '').trim();

    if (trimmed.length === 0 || !EMAIL_FORMAT_REGEX.test(trimmed)) {
        return;
    }

    if (trimmed === originalEmail) {
        return;
    }

    emailCheckTimer = setTimeout(() => {
        validateEmail();
    }, 350);
});

watch(dniValue, (value) => {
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
        dniMessage.value = null;
        dniExists.value = false;
        dniInvalid.value = false;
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

    if (trimmed === (props.profile.dni ?? '').trim()) {
        return;
    }

    dniCheckTimer = setTimeout(() => {
        validateDni();
    }, 350);
});

onBeforeUnmount(() => {
    if (emailCheckTimer) {
        clearTimeout(emailCheckTimer);
    }

    if (dniCheckTimer) {
        clearTimeout(dniCheckTimer);
    }

    if (emailCheckAbort) {
        emailCheckAbort.abort();
    }

    if (dniCheckAbort) {
        dniCheckAbort.abort();
    }
});

async function validateEmail(): Promise<void> {
    const value = emailValue.value.trim();

    if (value.length === 0) {
        resetEmailState();

        return;
    }

    if (emailCheckAbort) {
        emailCheckAbort.abort();
    }

    const controller = new AbortController();
    emailCheckAbort = controller;
    const seq = ++emailCheckSeq;

    emailChecking.value = true;

    try {
        const url = `/settings/profile/check-email?email=${encodeURIComponent(value)}`;

        const response = await fetch(url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (seq !== emailCheckSeq) {
            return;
        }

        if (!response.ok) {
            resetEmailState();

            return;
        }

        const payload = (await response.json()) as { exists: boolean };

        if (payload.exists) {
            emailExists.value = true;
            emailMessage.value = 'Este correo electrónico ya está registrado.';
        } else {
            resetEmailState();
            emailMessage.value = 'Correo disponible.';
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        resetEmailState();
    } finally {
        if (seq === emailCheckSeq) {
            emailChecking.value = false;
        }
    }
}

async function validateDni(): Promise<void> {
    const value = dniValue.value.trim();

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
        const url = `/settings/profile/check-dni?dni=${encodeURIComponent(value)}`;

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
            dniMessage.value = 'Este número de documento ya está en uso.';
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

function onPhotoUpdated(url: string | null): void {
    photoUrlValue.value = url;
}

function clearGeoSelection(): void {
    selectedStateId.value = null;
    municipalityIdValue.value = '';
}

const currentYear = new Date().getFullYear();
const birthDateMin = '1900-01-01';
const birthDateMax = `${currentYear}-12-31`;
</script>

<template>
    <div class="space-y-10">
        <Head title="Configuración del perfil" />

        <div class="flex flex-col space-y-6">
            <Heading
                variant="small"
                title="Perfil"
                description="Actualiza los datos de tu cuenta, información personal y ubicación geográfica"
            />

            <Form
                v-bind="ProfileController.update.form()"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <input
                    type="hidden"
                    name="nacionality"
                    :value="nacionalityValue"
                />
                <input type="hidden" name="gender" :value="genderValue" />
                <input
                    type="hidden"
                    name="state_id"
                    :value="selectedStateId ?? ''"
                />
                <input
                    type="hidden"
                    name="municipality_id"
                    :value="municipalityIdValue"
                />

                <!-- Sección: Datos del usuario -->
                <div class="space-y-4">
                    <div
                        class="flex items-center justify-between border-b pb-2"
                    >
                        <h3 class="text-sm font-semibold text-foreground">
                            Datos del usuario
                        </h3>
                        <Badge
                            v-if="profile.statusLabel"
                            :class="profile.statusColorClass ?? ''"
                        >
                            {{ profile.statusLabel }}
                        </Badge>
                    </div>

                    <div class="grid gap-2">
                        <Label for="name">Nombre de usuario</Label>
                        <Input
                            id="name"
                            class="mt-1 block w-full cursor-not-allowed bg-muted/50 text-muted-foreground"
                            name="name"
                            :model-value="computedUserName"
                            readonly
                            autocomplete="name"
                            placeholder="Se autocompleta con nombres y apellidos"
                        />
                        <p class="text-xs text-muted-foreground">
                            Se genera automáticamente a partir de tus nombres y
                            apellidos.
                        </p>
                        <InputError class="mt-1" :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">
                            Dirección de correo electrónico
                            <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="email"
                            type="email"
                            class="mt-1 block w-full"
                            name="email"
                            v-model="emailValue"
                            required
                            autocomplete="username"
                            placeholder="usuario@ejemplo.com"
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
                            <AlertCircle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            <span>{{ emailMessage }}</span>
                        </p>
                        <p
                            v-else-if="emailMessage && !emailExists"
                            class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ emailMessage }}</span>
                        </p>
                        <InputError class="mt-1" :message="errors.email" />
                    </div>

                    <div v-if="mustVerifyEmail && !user.email_verified_at">
                        <p class="-mt-2 text-sm text-muted-foreground">
                            Tu dirección de correo electrónico no está
                            verificada.
                            <Link
                                :href="send()"
                                as="button"
                                class="text-foreground underline decoration-border underline-offset-4 transition-colors duration-150 ease-out hover:decoration-current!"
                            >
                                Haz clic aquí para reenviar el correo de
                                verificación.
                            </Link>
                        </p>

                        <div
                            v-if="status === 'verification-link-sent'"
                            class="mt-2 text-sm font-medium text-emerald-600 dark:text-emerald-400"
                        >
                            Se ha enviado un nuevo enlace de verificación a tu
                            dirección de correo electrónico.
                        </div>
                    </div>
                </div>

                <!-- Collapsible: Perfil del usuario -->
                <Collapsible
                    v-model:open="profileOpen"
                    class="rounded-md border"
                >
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>Perfil del usuario</span>
                        <ChevronDown
                            class="h-4 w-4 transition-transform duration-200"
                            :class="profileOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="space-y-4 border-t px-4 py-4">
                        <div v-if="!profile.usersProfileId">
                            <Label>Fotografía</Label>
                            <p
                                class="mt-2 rounded-md border border-dashed border-border bg-muted/30 p-4 text-sm text-muted-foreground"
                            >
                                Guarda primero los datos del perfil para poder
                                cargar una fotografía.
                            </p>
                        </div>
                        <div v-else>
                            <UsersProfilePhotoUploader
                                :users-profile-id="profile.usersProfileId"
                                :initial-photo-url="photoUrlValue"
                                upload-url="/settings/profile/photo"
                                destroy-url="/settings/profile/photo"
                                @updated="onPhotoUpdated"
                            />
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="first_name">
                                    Nombres
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="first_name"
                                    name="first_name"
                                    v-model="firstNameValue"
                                    placeholder="Ej. Juan"
                                    required
                                />
                                <InputError :message="errors.first_name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="last_name">
                                    Apellidos
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="last_name"
                                    name="last_name"
                                    v-model="lastNameValue"
                                    placeholder="Ej. Pérez García"
                                    required
                                />
                                <InputError :message="errors.last_name" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="nacionality">
                                    Nacionalidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="nacionalityValue">
                                    <SelectTrigger
                                        id="nacionality"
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
                                <InputError :message="errors.nacionality" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="dni">
                                    Documento de Identidad
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="dni"
                                    name="dni"
                                    inputmode="numeric"
                                    pattern="[0-9]+"
                                    v-model="dniValue"
                                    placeholder="12345678"
                                    required
                                />
                                <InputError :message="errors.dni" />
                                <p
                                    v-if="dniChecking"
                                    class="text-xs text-muted-foreground"
                                >
                                    Verificando número de documento...
                                </p>
                                <p
                                    v-else-if="
                                        (dniExists || dniInvalid) && dniMessage
                                    "
                                    class="flex items-start gap-1 text-xs text-destructive"
                                >
                                    <AlertCircle
                                        class="mt-0.5 h-3.5 w-3.5 shrink-0"
                                    />
                                    <span>{{ dniMessage }}</span>
                                </p>
                                <p
                                    v-else-if="
                                        dniMessage && !dniExists && !dniInvalid
                                    "
                                    class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                                    <span>{{ dniMessage }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="birth_date">
                                    Fecha de Nacimiento
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="birth_date"
                                    name="birth_date"
                                    type="date"
                                    v-model="birthDateValue"
                                    :min="birthDateMin"
                                    :max="birthDateMax"
                                    required
                                />
                                <InputError :message="errors.birth_date" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="gender">
                                    Género
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Select v-model="genderValue">
                                    <SelectTrigger id="gender" class="w-full">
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
                                <InputError :message="errors.gender" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="phone_mobile">
                                    Teléfono Móvil
                                    <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="phone_mobile"
                                    name="phone_mobile"
                                    v-model="phoneMobileValue"
                                    placeholder="04141234567"
                                    required
                                />
                                <InputError :message="errors.phone_mobile" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="phone_landline">
                                    Teléfono Local
                                </Label>
                                <Input
                                    id="phone_landline"
                                    name="phone_landline"
                                    v-model="phoneLandlineValue"
                                    placeholder="02121234567"
                                />
                                <InputError :message="errors.phone_landline" />
                            </div>
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <!-- Collapsible: Ubicación geográfica -->
                <Collapsible v-model:open="geoOpen" class="rounded-md border">
                    <CollapsibleTrigger
                        class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold hover:bg-muted/50"
                    >
                        <span>Ubicación geográfica</span>
                        <ChevronDown
                            class="h-4 w-4 transition-transform duration-200"
                            :class="geoOpen ? 'rotate-180' : ''"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="space-y-4 border-t px-4 py-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <div class="flex items-center justify-between">
                                    <Label for="state_id">Estado</Label>
                                    <button
                                        v-if="selectedStateId"
                                        type="button"
                                        class="text-xs text-muted-foreground underline hover:text-foreground"
                                        @click="clearGeoSelection"
                                    >
                                        Limpiar
                                    </button>
                                </div>
                                <Select v-model="selectedStateId">
                                    <SelectTrigger id="state_id" class="w-full">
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
                                <InputError :message="errors.state_id" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="municipality_id">Municipio</Label>
                                <Select
                                    v-model="municipalityIdValue"
                                    :disabled="!selectedStateId"
                                >
                                    <SelectTrigger
                                        id="municipality_id"
                                        class="w-full"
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
                                <InputError :message="errors.municipality_id" />
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="address">Domicilio</Label>
                            <Input
                                id="address"
                                name="address"
                                v-model="addressValue"
                                placeholder="Ej. Av. Principal, Edif. Los Andes, Piso 2, Apto 2B"
                            />
                            <InputError :message="errors.address" />
                        </div>
                    </CollapsibleContent>
                </Collapsible>

                <div class="flex items-center gap-4">
                    <Button
                        :disabled="
                            processing || emailExists || dniExists || dniInvalid
                        "
                        data-test="update-profile-button"
                    >
                        Guardar
                    </Button>
                </div>
            </Form>
        </div>

        <DeleteUser />
    </div>
</template>
