<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    Baby,
    CheckCircle2,
    MapPin,
    Phone,
    UserCheck,
    UserPlus,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { store as storeRelativeRoute } from '@/routes/patient-dashboard/relatives';
import type {
    FamilyRelationshipOption,
    FamilyRelationshipValue,
    GeoMunicipalityOption,
    GeoStateOption,
    PatientRelativesSummary,
    SelectOption,
} from '@/types/patient_relatives';

const props = defineProps<{
    open: boolean;
    defaultRelationship?: FamilyRelationshipValue | null;
    summary: PatientRelativesSummary;
    availableRelationships: FamilyRelationshipOption[];
    availableNacionalities: SelectOption[];
    availableGenders: SelectOption[];
    availableStates: GeoStateOption[];
    availableMunicipalities: GeoMunicipalityOption[];
    today: string;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [];
}>();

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
            return;
        }

        form.reset();
        form.clearErrors();
        form.relationship_type = resolveInitialRelationship();
        form.nacionality = props.availableNacionalities[0]?.value ?? 'V';
        form.gender = props.availableGenders[0]?.value ?? 'M';
    },
);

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

const canSubmit = computed(
    () =>
        !form.processing &&
        !isRelationshipTaken(form.relationship_type) &&
        form.first_name.trim() !== '' &&
        form.last_name.trim() !== '' &&
        form.dni.trim() !== '' &&
        form.birth_date !== '' &&
        form.email.trim() !== '' &&
        form.phone_mobile.trim() !== '',
);

function submitForm(): void {
    if (isRelationshipTaken(form.relationship_type)) {
        return;
    }

    form.post(storeRelativeRoute().url, {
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
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="p-0 relative-sheet-panel d-flex flex-column"
        >
            <SheetHeader class="p-4 border-bottom border-secondary-subtle">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="relative-sheet-icon" aria-hidden="true">
                        <UserPlus :size="18" />
                    </span>
                    <SheetTitle class="clinic-text-title fw-semibold mb-0">
                        Registrar familiar
                    </SheetTitle>
                </div>
                <SheetDescription
                    class="clinic-text-sm text-body-secondary mb-0"
                >
                    Crea la ficha de usuario de tu familiar y vincúlalo a tu
                    árbol genealógico según su parentesco.
                </SheetDescription>
            </SheetHeader>

            <form
                id="register-relative-form"
                class="d-flex flex-column flex-grow-1 overflow-hidden"
                novalidate
                @submit.prevent="submitForm"
            >
                <div class="p-4 flex-grow-1 overflow-y-auto d-flex flex-column gap-4">
                    <!-- Selección de parentesco -->
                    <section aria-labelledby="relationship-selector-label">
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
                    <section class="d-flex flex-column gap-3">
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
                                    <span class="text-danger">*</span>
                                </label>
                                <input
                                    id="relative-dni"
                                    :value="form.dni"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="20"
                                    required
                                    placeholder="Solo dígitos (ej. 18452310)"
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

                    <!-- Contacto -->
                    <section class="d-flex flex-column gap-3">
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
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                id="relative-email"
                                v-model="form.email"
                                type="email"
                                maxlength="255"
                                required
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
                                    <span class="text-danger">*</span>
                                </label>
                                <input
                                    id="relative-phone-mobile"
                                    v-model="form.phone_mobile"
                                    type="tel"
                                    maxlength="30"
                                    required
                                    placeholder="0414-0000000"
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
                    <section class="d-flex flex-column gap-3">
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

                    <div
                        class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3 d-flex align-items-start gap-2 clinic-text-xs text-body-secondary"
                    >
                        <CheckCircle2
                            :size="16"
                            class="text-primary flex-shrink-0 mt-1"
                            aria-hidden="true"
                        />
                        <span>
                            El familiar se creará con rol de
                            <strong>Paciente</strong> y una contraseña temporal
                            segura para su acceso al sistema.
                        </span>
                    </div>
                </div>

                <SheetFooter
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
    .relative-role-pill {
        transition: none;
    }

    .relative-role-pill:active:not(:disabled) {
        transform: none;
    }
}
</style>
