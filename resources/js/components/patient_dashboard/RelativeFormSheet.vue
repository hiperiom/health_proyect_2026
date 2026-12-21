<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    Baby,
    CheckCircle2,
    FileUp,
    HelpCircle,
    MapPin,
    Phone,
    ShieldCheck,
    UserCheck,
    UserPlus,
} from '@lucide/vue';
import type { Driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, onUnmounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { buildRelativeFormTourSteps } from '@/lib/relativeFormTour';
import { store as storeRelativeRoute } from '@/routes/patient-dashboard/relatives';
import type {
    FamilyRelationshipOption,
    FamilyRelationshipValue,
    GeoMunicipalityOption,
    GeoStateOption,
    PatientRelativesSummary,
    SelectOption,
} from '@/types/patient_relatives';

const props = withDefaults(
    defineProps<{
        open: boolean;
        defaultRelationship?: FamilyRelationshipValue | null;
        summary: PatientRelativesSummary;
        availableRelationships: FamilyRelationshipOption[];
        availableNacionalities: SelectOption[];
        availableGenders: SelectOption[];
        availableDelegationReasons?: SelectOption[];
        availableStates: GeoStateOption[];
        availableMunicipalities: GeoMunicipalityOption[];
        today: string;
        titularPhone?: string | null;
    }>(),
    {
        defaultRelationship: null,
        availableDelegationReasons: () => [],
        titularPhone: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [];
}>();

const supportFileInputRef = ref<HTMLInputElement | null>(null);
let activeTour: Driver | null = null;
const isTourActive = ref(false);

function stopFormTour(): void {
    if (activeTour) {
        activeTour.destroy();
        activeTour = null;
    }

    isTourActive.value = false;
}

onUnmounted(() => {
    stopFormTour();
});

function handleSheetOutsideEvent(event: Event): void {
    if (isTourActive.value) {
        event.preventDefault();
    }
}

function handleSheetEscapeKeyDown(event: KeyboardEvent): void {
    if (isTourActive.value) {
        event.preventDefault();
        stopFormTour();
    }
}

const form = useForm({
    relationship_type: 'hijo' as FamilyRelationshipValue,
    first_name: '',
    last_name: '',
    nacionality: 'V',
    dni: '',
    birth_date: '',
    gender: 'M',
    email: '',
    phone_mobile: '',
    phone_landline: '',
    state_id: '',
    municipality_id: '',
    address: '',
    enable_delegation: false,
    delegation_reason: '',
    delegation_notes: '',
    sworn_declaration_accepted: false,
    support_document: null as File | null,
});

function isRelationshipTaken(type: FamilyRelationshipValue): boolean {
    if (type === 'padre') {
        return props.summary.hasFather;
    }

    if (type === 'madre') {
        return props.summary.hasMother;
    }

    return false;
}

function resolveInitialRelationship(): FamilyRelationshipValue {
    if (
        props.defaultRelationship &&
        !isRelationshipTaken(props.defaultRelationship)
    ) {
        return props.defaultRelationship;
    }

    const firstAvailable = props.availableRelationships.find(
        (opt) => !isRelationshipTaken(opt.value),
    );

    return firstAvailable?.value ?? 'hijo';
}

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            stopFormTour();

            return;
        }

        form.reset();
        form.clearErrors();
        form.relationship_type = resolveInitialRelationship();
        form.nacionality = props.availableNacionalities[0]?.value ?? 'V';
        form.gender = props.availableGenders[0]?.value ?? 'M';
        form.enable_delegation = false;
        form.delegation_reason = '';
        form.delegation_notes = '';
        form.sworn_declaration_accepted = false;
        form.support_document = null;

        if (supportFileInputRef.value) {
            supportFileInputRef.value.value = '';
        }
    },
);

const calculatedAge = computed<number | null>(() => {
    if (!form.birth_date) {
        return null;
    }

    const birth = new Date(`${form.birth_date}T00:00:00`);
    const refDate = new Date(`${props.today}T00:00:00`);

    if (Number.isNaN(birth.getTime()) || Number.isNaN(refDate.getTime())) {
        return null;
    }

    let age = refDate.getFullYear() - birth.getFullYear();
    const monthDiff = refDate.getMonth() - birth.getMonth();

    if (
        monthDiff < 0 ||
        (monthDiff === 0 && refDate.getDate() < birth.getDate())
    ) {
        age -= 1;
    }

    return Math.max(0, age);
});

const isMinorChild = computed<boolean>(
    () =>
        form.relationship_type === 'hijo' &&
        calculatedAge.value !== null &&
        calculatedAge.value < 18,
);

watch(isMinorChild, (minor) => {
    if (minor) {
        form.enable_delegation = false;
        form.sworn_declaration_accepted = false;
    }
});

function handleSupportFileChange(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    form.support_document = target?.files?.[0] ?? null;
    form.clearErrors('support_document');
}

const filteredMunicipalities = computed<GeoMunicipalityOption[]>(() => {
    if (!form.state_id) {
        return [];
    }

    const parsedStateId = Number(form.state_id);

    if (Number.isNaN(parsedStateId)) {
        return [];
    }

    return props.availableMunicipalities.filter(
        (m) => m.state_id === parsedStateId,
    );
});

watch(
    () => form.state_id,
    () => {
        if (!form.municipality_id) {
            return;
        }

        const existsInState = filteredMunicipalities.value.some(
            (m) => String(m.id) === form.municipality_id,
        );

        if (!existsInState) {
            form.municipality_id = '';
        }
    },
);

function selectRelationship(value: FamilyRelationshipValue): void {
    if (isRelationshipTaken(value)) {
        return;
    }

    form.relationship_type = value;

    if (value === 'padre') {
        form.gender = 'M';
    } else if (value === 'madre') {
        form.gender = 'F';
    }

    form.clearErrors('relationship_type');
}

function sanitizeDniInput(event: Event): void {
    const target = event.target as HTMLInputElement;

    form.dni = target.value.replace(/\D+/g, '');
}

const canSubmit = computed(() => {
    if (form.processing || isRelationshipTaken(form.relationship_type)) {
        return false;
    }

    const hasBaseIdentity =
        form.first_name.trim() !== '' &&
        form.last_name.trim() !== '' &&
        form.birth_date !== '';

    if (!hasBaseIdentity) {
        return false;
    }

    if (isMinorChild.value) {
        return true;
    }

    const hasAdultFields =
        form.dni.trim() !== '' &&
        form.email.trim() !== '' &&
        form.phone_mobile.trim() !== '';

    if (!hasAdultFields) {
        return false;
    }

    if (form.enable_delegation) {
        return (
            form.delegation_reason.trim() !== '' &&
            form.sworn_declaration_accepted === true
        );
    }

    return true;
});

function submitForm(): void {
    if (isRelationshipTaken(form.relationship_type)) {
        return;
    }

    form.post(storeRelativeRoute().url, {
        forceFormData: form.support_document !== null,
        preserveScroll: true,
        onSuccess: () => {
            toast.success('Familiar registrado correctamente.');
            emit('update:open', false);
            emit('created');
            form.reset();
        },
        onError: () => {
            toast.error('Revisa los datos ingresados antes de continuar.');
        },
    });
}

async function startFormTour(): Promise<void> {
    if (typeof window === 'undefined') {
        return;
    }

    stopFormTour();

    const prefersReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    const steps = buildRelativeFormTourSteps({
        relationshipType: form.relationship_type,
        isMinorChild: isMinorChild.value,
        calculatedAge: calculatedAge.value,
        hasFather: props.summary.hasFather,
        hasMother: props.summary.hasMother,
        enableDelegation: form.enable_delegation,
        hasTitularPhone: Boolean(props.titularPhone),
        canSubmit: canSubmit.value,
    });

    try {
        const { driver } = await import('driver.js');

        isTourActive.value = true;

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
                isTourActive.value = false;
            },
        });

        activeTour.drive();
    } catch {
        isTourActive.value = false;
        toast.error('No se pudo iniciar el recorrido guiado', {
            description: 'Recarga la página e inténtalo nuevamente.',
        });
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="p-0 relative-sheet-panel d-flex flex-column"
            @pointer-down-outside="handleSheetOutsideEvent"
            @focus-outside="handleSheetOutsideEvent"
            @interact-outside="handleSheetOutsideEvent"
            @escape-key-down="handleSheetEscapeKeyDown"
        >
            <SheetHeader class="p-4 border-bottom border-secondary-subtle">
                <div
                    class="d-flex align-items-center gap-2 mb-1 relative-sheet-title-row"
                >
                    <span class="relative-sheet-icon" aria-hidden="true">
                        <UserPlus :size="18" />
                    </span>
                    <SheetTitle class="clinic-text-title fw-semibold mb-0">
                        Registrar familiar
                    </SheetTitle>
                </div>
                <div class="relative-sheet-description-row">
                    <SheetDescription
                        class="clinic-text-sm text-body-secondary mb-0 relative-sheet-description"
                    >
                        Crea la ficha de usuario de tu familiar y vincúlalo a tu
                        árbol genealógico según su parentesco.
                    </SheetDescription>

                    <TooltipProvider :delay-duration="150">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <button
                                    id="tour-relative-form-help-btn"
                                    type="button"
                                    class="relative-form-tour-btn flex-shrink-0"
                                    aria-label="¿Cómo llenar el registro de familiar?"
                                    @click="startFormTour"
                                >
                                    <HelpCircle
                                        :size="16"
                                        class="relative-form-tour-icon"
                                        aria-hidden="true"
                                    />
                                </button>
                            </TooltipTrigger>
                            <TooltipContent side="left">
                                ¿Cómo llenar el formulario?
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </div>
            </SheetHeader>

            <form
                id="register-relative-form"
                class="d-flex flex-column flex-grow-1 overflow-hidden"
                novalidate
                @submit.prevent="submitForm"
            >
                <div class="p-4 flex-grow-1 overflow-y-auto d-flex flex-column gap-4">
                    <!-- Selección de parentesco -->
                    <section
                        id="tour-relative-relationship"
                        aria-labelledby="relationship-selector-label"
                    >
                        <span
                            id="relationship-selector-label"
                            class="form-label d-block clinic-text-sm fw-semibold mb-2"
                        >
                            Parentesco respecto a ti
                            <span class="text-danger">*</span>
                        </span>

                        <div
                            class="row g-2"
                            role="radiogroup"
                            aria-labelledby="relationship-selector-label"
                        >
                            <div
                                v-for="option in availableRelationships"
                                :key="option.value"
                                class="col-4"
                            >
                                <button
                                    :id="`relationship-option-${option.value}`"
                                    type="button"
                                    role="radio"
                                    :aria-checked="
                                        form.relationship_type === option.value
                                    "
                                    :disabled="isRelationshipTaken(option.value)"
                                    class="btn w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-2 px-2 rounded-3 relative-role-pill"
                                    :class="{
                                        'is-selected':
                                            form.relationship_type ===
                                            option.value,
                                    }"
                                    @click="selectRelationship(option.value)"
                                >
                                    <UserCheck
                                        v-if="option.value !== 'hijo'"
                                        :size="16"
                                        aria-hidden="true"
                                    />
                                    <Baby
                                        v-else
                                        :size="16"
                                        aria-hidden="true"
                                    />
                                    <span class="clinic-text-sm fw-semibold">
                                        {{ option.label }}
                                    </span>
                                    <span
                                        v-if="isRelationshipTaken(option.value)"
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        Registrado
                                    </span>
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="form.errors.relationship_type"
                            class="text-danger clinic-text-xs mt-2 d-flex align-items-center gap-1"
                            role="alert"
                        >
                            <AlertCircle :size="14" aria-hidden="true" />
                            <span>{{ form.errors.relationship_type }}</span>
                        </div>
                    </section>

                    <!-- Datos personales -->
                    <section
                        id="tour-relative-identity"
                        class="d-flex flex-column gap-3"
                    >
                        <h3
                            class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0 border-bottom border-secondary-subtle pb-2"
                        >
                            Datos de identificación
                        </h3>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-first-name"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Nombres <span class="text-danger">*</span>
                                </label>
                                <input
                                    id="relative-first-name"
                                    v-model="form.first_name"
                                    type="text"
                                    maxlength="100"
                                    required
                                    autocomplete="given-name"
                                    placeholder="Ej. María Fernanda"
                                    class="form-control"
                                    :class="{
                                        'is-invalid': form.errors.first_name,
                                    }"
                                />
                                <div
                                    v-if="form.errors.first_name"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.first_name }}
                                </div>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-last-name"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Apellidos <span class="text-danger">*</span>
                                </label>
                                <input
                                    id="relative-last-name"
                                    v-model="form.last_name"
                                    type="text"
                                    maxlength="100"
                                    required
                                    autocomplete="family-name"
                                    placeholder="Ej. González Pérez"
                                    class="form-control"
                                    :class="{
                                        'is-invalid': form.errors.last_name,
                                    }"
                                />
                                <div
                                    v-if="form.errors.last_name"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.last_name }}
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-4 col-sm-3">
                                <label
                                    for="relative-nacionality"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Nac. <span class="text-danger">*</span>
                                </label>
                                <select
                                    id="relative-nacionality"
                                    v-model="form.nacionality"
                                    class="form-select"
                                    :class="{
                                        'is-invalid': form.errors.nacionality,
                                    }"
                                >
                                    <option
                                        v-for="item in availableNacionalities"
                                        :key="item.value"
                                        :value="item.value"
                                    >
                                        {{ item.value }} — {{ item.label }}
                                    </option>
                                </select>
                                <div
                                    v-if="form.errors.nacionality"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.nacionality }}
                                </div>
                            </div>

                            <div class="col-8 col-sm-9">
                                <label
                                    for="relative-dni"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Cédula / Documento
                                    <span
                                        v-if="!isMinorChild"
                                        class="text-danger"
                                    >*</span>
                                    <span
                                        v-else
                                        class="clinic-text-xs fw-normal text-body-secondary"
                                    >
                                        (Opcional en menores de 18 años)
                                    </span>
                                </label>
                                <input
                                    id="relative-dni"
                                    :value="form.dni"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="20"
                                    :required="!isMinorChild"
                                    :placeholder="
                                        isMinorChild
                                            ? 'Opcional si aún no posee cédula'
                                            : 'Solo dígitos (ej. 18452310)'
                                    "
                                    class="form-control clinic-tabular"
                                    :class="{ 'is-invalid': form.errors.dni }"
                                    @input="sanitizeDniInput"
                                />
                                <div
                                    v-if="form.errors.dni"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.dni }}
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-birth-date"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Fecha de nacimiento
                                    <span class="text-danger">*</span>
                                </label>
                                <input
                                    id="relative-birth-date"
                                    v-model="form.birth_date"
                                    type="date"
                                    min="1900-01-01"
                                    :max="today"
                                    required
                                    class="form-control clinic-tabular"
                                    :class="{
                                        'is-invalid': form.errors.birth_date,
                                    }"
                                />
                                <div
                                    v-if="form.errors.birth_date"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.birth_date }}
                                </div>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-gender"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Género <span class="text-danger">*</span>
                                </label>
                                <select
                                    id="relative-gender"
                                    v-model="form.gender"
                                    class="form-select"
                                    :class="{
                                        'is-invalid': form.errors.gender,
                                    }"
                                >
                                    <option
                                        v-for="item in availableGenders"
                                        :key="item.value"
                                        :value="item.value"
                                    >
                                        {{ item.label }}
                                    </option>
                                </select>
                                <div
                                    v-if="form.errors.gender"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.gender }}
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Aviso automático para hijos menores (< 18 años) -->
                    <div
                        v-if="isMinorChild"
                        id="tour-relative-minor-notice"
                        class="alert bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-0 d-flex align-items-start gap-2 clinic-text-xs"
                    >
                        <Baby
                            :size="16"
                            class="flex-shrink-0 mt-1"
                            aria-hidden="true"
                        />
                        <div>
                            <strong class="d-block mb-1">
                                Hijo menor de edad ({{ calculatedAge }} años · Cuenta tutelada)
                            </strong>
                            <span>
                                Al ser menor de 18 años en Venezuela, la cédula y el correo electrónico son opcionales y el teléfono puede heredarse del representante. Sus citas se gestionarán directamente desde tu cuenta sin acceso de sesión independiente hasta su mayoría de edad.
                            </span>
                        </div>
                    </div>

                    <!-- Contacto -->
                    <section
                        id="tour-relative-contact"
                        class="d-flex flex-column gap-3"
                    >
                        <h3
                            class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0 border-bottom border-secondary-subtle pb-2 d-flex align-items-center gap-1"
                        >
                            <Phone :size="13" aria-hidden="true" />
                            <span>Acceso y contacto</span>
                        </h3>

                        <div>
                            <label
                                for="relative-email"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Correo electrónico
                                <span
                                    v-if="!isMinorChild"
                                    class="text-danger"
                                >*</span>
                                <span
                                    v-else
                                    class="clinic-text-xs fw-normal text-body-secondary"
                                >
                                    (Opcional en menores de 18 años)
                                </span>
                            </label>
                            <input
                                id="relative-email"
                                v-model="form.email"
                                type="email"
                                maxlength="255"
                                :required="!isMinorChild"
                                autocomplete="email"
                                placeholder="familiar@correo.com"
                                class="form-control"
                                :class="{ 'is-invalid': form.errors.email }"
                            />
                            <div
                                v-if="form.errors.email"
                                class="invalid-feedback"
                            >
                                {{ form.errors.email }}
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-phone-mobile"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Teléfono móvil
                                    <span
                                        v-if="!isMinorChild"
                                        class="text-danger"
                                    >*</span>
                                    <span
                                        v-else
                                        class="clinic-text-xs fw-normal text-body-secondary"
                                    >
                                        (Heredable)
                                    </span>
                                </label>
                                <input
                                    id="relative-phone-mobile"
                                    v-model="form.phone_mobile"
                                    type="tel"
                                    maxlength="30"
                                    :required="!isMinorChild"
                                    :placeholder="
                                        isMinorChild && titularPhone
                                            ? `Si se omite: ${titularPhone}`
                                            : '0414-0000000'
                                    "
                                    class="form-control clinic-tabular"
                                    :class="{
                                        'is-invalid': form.errors.phone_mobile,
                                    }"
                                />
                                <div
                                    v-if="form.errors.phone_mobile"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.phone_mobile }}
                                </div>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-phone-landline"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Teléfono fijo
                                </label>
                                <input
                                    id="relative-phone-landline"
                                    v-model="form.phone_landline"
                                    type="tel"
                                    maxlength="30"
                                    placeholder="Opcional"
                                    class="form-control clinic-tabular"
                                    :class="{
                                        'is-invalid':
                                            form.errors.phone_landline,
                                    }"
                                />
                                <div
                                    v-if="form.errors.phone_landline"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.phone_landline }}
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Ubicación -->
                    <section
                        id="tour-relative-address"
                        class="d-flex flex-column gap-3"
                    >
                        <h3
                            class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0 border-bottom border-secondary-subtle pb-2 d-flex align-items-center gap-1"
                        >
                            <MapPin :size="13" aria-hidden="true" />
                            <span>Dirección residencial (opcional)</span>
                        </h3>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-state"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Estado
                                </label>
                                <select
                                    id="relative-state"
                                    v-model="form.state_id"
                                    class="form-select"
                                    :class="{
                                        'is-invalid': form.errors.state_id,
                                    }"
                                >
                                    <option value="">Selecciona un estado</option>
                                    <option
                                        v-for="state in availableStates"
                                        :key="state.id"
                                        :value="String(state.id)"
                                    >
                                        {{ state.name }}
                                    </option>
                                </select>
                                <div
                                    v-if="form.errors.state_id"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.state_id }}
                                </div>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="relative-municipality"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Municipio
                                </label>
                                <select
                                    id="relative-municipality"
                                    v-model="form.municipality_id"
                                    :disabled="!form.state_id"
                                    class="form-select"
                                    :class="{
                                        'is-invalid':
                                            form.errors.municipality_id,
                                    }"
                                >
                                    <option value="">
                                        {{
                                            form.state_id
                                                ? 'Selecciona un municipio'
                                                : 'Elige primero un estado'
                                        }}
                                    </option>
                                    <option
                                        v-for="municipality in filteredMunicipalities"
                                        :key="municipality.id"
                                        :value="String(municipality.id)"
                                    >
                                        {{ municipality.name }}
                                    </option>
                                </select>
                                <div
                                    v-if="form.errors.municipality_id"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.municipality_id }}
                                </div>
                            </div>
                        </div>

                        <div>
                            <label
                                for="relative-address"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Dirección detallada
                            </label>
                            <textarea
                                id="relative-address"
                                v-model="form.address"
                                rows="2"
                                maxlength="500"
                                placeholder="Urbanización, calle, edificio o referencia"
                                class="form-control"
                                :class="{ 'is-invalid': form.errors.address }"
                            />
                            <div
                                v-if="form.errors.address"
                                class="invalid-feedback"
                            >
                                {{ form.errors.address }}
                            </div>
                        </div>
                    </section>

                    <!-- Gestión delegada para familiares adultos con incapacidad o limitación -->
                    <section
                        v-if="!isMinorChild"
                        id="tour-relative-delegation"
                        class="d-flex flex-column gap-3 rounded-3 border border-secondary-subtle clinic-glass-subtle p-3"
                    >
                        <div
                            class="d-flex align-items-start justify-content-between gap-2"
                        >
                            <div class="d-flex align-items-start gap-2">
                                <ShieldCheck
                                    :size="18"
                                    class="text-primary flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <div>
                                    <label
                                        for="relative-enable-delegation"
                                        class="form-label clinic-text-sm fw-semibold mb-0"
                                    >
                                        Solicitar citas en nombre de este
                                        familiar
                                    </label>
                                    <p
                                        class="clinic-text-xs text-body-secondary mb-0"
                                    >
                                        Actívalo si presenta incapacidad, es
                                        adulto mayor o tiene limitación para
                                        autogestionar sus citas.
                                    </p>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0 pt-1">
                                <input
                                    id="relative-enable-delegation"
                                    v-model="form.enable_delegation"
                                    type="checkbox"
                                    role="switch"
                                    class="form-check-input"
                                />
                            </div>
                        </div>

                        <div
                            v-if="form.enable_delegation"
                            id="tour-relative-delegation-fields"
                            class="d-flex flex-column gap-3 pt-2 border-top border-secondary-subtle"
                        >
                            <div>
                                <label
                                    for="relative-delegation-reason"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Motivo de la limitación / delegación
                                    <span class="text-danger">*</span>
                                </label>
                                <select
                                    id="relative-delegation-reason"
                                    v-model="form.delegation_reason"
                                    class="form-select"
                                    :class="{
                                        'is-invalid':
                                            form.errors.delegation_reason,
                                    }"
                                >
                                    <option value="">
                                        Selecciona el motivo
                                    </option>
                                    <option
                                        v-for="reason in availableDelegationReasons"
                                        :key="reason.value"
                                        :value="reason.value"
                                    >
                                        {{ reason.label }}
                                    </option>
                                </select>
                                <div
                                    v-if="form.errors.delegation_reason"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.delegation_reason }}
                                </div>
                            </div>

                            <div>
                                <label
                                    for="relative-delegation-notes"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Observación adicional (opcional)
                                </label>
                                <textarea
                                    id="relative-delegation-notes"
                                    v-model="form.delegation_notes"
                                    rows="2"
                                    maxlength="500"
                                    placeholder="Breve detalle de la asistencia requerida"
                                    class="form-control"
                                />
                            </div>

                            <div>
                                <label
                                    for="relative-support-document"
                                    class="form-label clinic-text-sm fw-semibold d-flex align-items-center gap-1"
                                >
                                    <FileUp :size="14" aria-hidden="true" />
                                    <span>
                                        Documento de respaldo (opcional · PDF,
                                        JPG o PNG · máx. 5 MB)
                                    </span>
                                </label>
                                <input
                                    id="relative-support-document"
                                    ref="supportFileInputRef"
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                    class="form-control form-control-sm"
                                    :class="{
                                        'is-invalid':
                                            form.errors.support_document,
                                    }"
                                    @change="handleSupportFileChange"
                                />
                                <div
                                    v-if="form.errors.support_document"
                                    class="invalid-feedback"
                                >
                                    {{ form.errors.support_document }}
                                </div>
                            </div>

                            <label
                                for="relative-sworn-declaration"
                                class="d-flex align-items-start gap-2 clinic-text-xs text-body mb-0 cursor-pointer"
                            >
                                <Checkbox
                                    id="relative-sworn-declaration"
                                    v-model:model-value="
                                        form.sworn_declaration_accepted
                                    "
                                    class="mt-1 flex-shrink-0"
                                />
                                <span>
                                    <strong>Declaración jurada:</strong>
                                    Confirmo estar autorizado como familiar o
                                    cuidador responsable para solicitar citas
                                    médicas en nombre de este paciente debido a
                                    su dificultad de autogestión.
                                </span>
                            </label>
                            <div
                                v-if="form.errors.sworn_declaration_accepted"
                                class="text-danger clinic-text-xs"
                                role="alert"
                            >
                                {{ form.errors.sworn_declaration_accepted }}
                            </div>
                        </div>
                    </section>

                    <div
                        class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3 d-flex align-items-start gap-2 clinic-text-xs text-body-secondary"
                    >
                        <CheckCircle2
                            :size="16"
                            class="text-primary flex-shrink-0 mt-1"
                            aria-hidden="true"
                        />
                        <span>
                            {{
                                isMinorChild
                                    ? 'El menor quedará registrado con cuenta tutelada de Paciente (sin credenciales de ingreso directo) vinculado a tu grupo familiar.'
                                    : 'El familiar se creará con rol de Paciente y una contraseña temporal segura para su acceso al sistema.'
                            }}
                        </span>
                    </div>
                </div>

                <SheetFooter
                    id="tour-relative-form-footer"
                    class="p-4 border-top border-secondary-subtle d-flex flex-row justify-content-end gap-2"
                >
                    <SheetClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                        >
                            Cancelar
                        </Button>
                    </SheetClose>

                    <Button
                        id="submit-relative-btn"
                        type="submit"
                        :disabled="!canSubmit"
                    >
                        {{
                            form.processing
                                ? 'Registrando...'
                                : 'Guardar familiar'
                        }}
                    </Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.relative-sheet-panel {
    width: min(100vw, 36rem);
    max-width: 100vw;
}

.relative-sheet-title-row {
    padding-inline-end: 2.25rem;
}

.relative-sheet-description-row {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
    min-width: 0;
}

.relative-sheet-description {
    flex: 1 1 auto;
    min-width: 0;
}

.relative-form-tour-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    min-width: 2.75rem;
    min-height: 2.75rem;
    flex-shrink: 0;
    padding: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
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

.relative-form-tour-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.relative-form-tour-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.relative-form-tour-btn:active {
    transform: scale(0.98);
}

.relative-form-tour-icon {
    flex-shrink: 0;
}

.relative-sheet-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.relative-role-pill {
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.relative-role-pill:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.relative-role-pill:active:not(:disabled) {
    transform: scale(0.98);
}

.relative-role-pill:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.relative-role-pill.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    box-shadow: inset 0 0 0 1px var(--bs-primary);
}

.relative-role-pill:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    opacity: 0.72;
}

@media (prefers-reduced-motion: reduce) {
    .relative-role-pill,
    .relative-form-tour-btn {
        transition: none;
    }

    .relative-role-pill:active:not(:disabled),
    .relative-form-tour-btn:active {
        transform: none;
    }
}
</style>
