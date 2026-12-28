<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    Check,
    Link2,
    Search,
    Siren,
    Stethoscope,
    UserPlus,
    UserRoundX,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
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
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    lookupPatients as lookupPatientsRoute,
    store as storeEmergencyRoute,
    update as updateEmergencyRoute,
} from '@/routes/emergency-care';
import type {
    EmergencyCareCatalogs,
    EmergencyCareDoctorRef,
    EmergencyCareItem,
    EmergencyCareLookupPatient,
    EmergencyCareNurseRef,
    EmergencyPatientMode,
} from '@/types/emergency_care';

const props = defineProps<{
    open: boolean;
    editingItem: EmergencyCareItem | null;
    catalogs: EmergencyCareCatalogs;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'saved'): void;
}>();

const { roleSlug } = useRoleRouting();

const isEditing = computed(() => props.editingItem !== null);

const patientSearchQuery = ref('');
const patientSearchResults = ref<EmergencyCareLookupPatient[]>([]);
const isSearchingPatient = ref(false);
const selectedPatient = ref<EmergencyCareLookupPatient | null>(null);
let searchTimer: ReturnType<typeof setTimeout> | null = null;
let searchAbort: AbortController | null = null;

const doctorFilter = ref('');
const nurseFilter = ref('');

function localDateTimeNow(): string {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

const form = useForm<{
    patient_mode: EmergencyPatientMode;
    patient_user_id: number | null;
    quick_first_name: string;
    quick_last_name: string;
    quick_nacionality: string;
    quick_dni: string;
    quick_email: string;
    quick_birth_date: string;
    quick_gender: string;
    quick_phone_mobile: string;
    unidentified_alias: string;
    unidentified_notes: string;
    event_type: string;
    triage_level: string;
    status: string;
    arrived_at: string;
    ambulatory_id: string;
    incident_location: string;
    chief_complaint: string;
    initial_vitals: {
        blood_pressure: string;
        heart_rate: string;
        respiratory_rate: string;
        temperature: string;
        spo2: string;
        glucose: string;
    };
    procedures_applied: string;
    clinical_notes: string;
    outcome_notes: string;
    doctor_ids: number[];
    nurse_ids: number[];
}>({
    patient_mode: 'existing',
    patient_user_id: null,
    quick_first_name: '',
    quick_last_name: '',
    quick_nacionality: 'V',
    quick_dni: '',
    quick_email: '',
    quick_birth_date: '',
    quick_gender: '',
    quick_phone_mobile: '',
    unidentified_alias: '',
    unidentified_notes: '',
    event_type: 'traffic_accident',
    triage_level: 'II',
    status: 'in_attention',
    arrived_at: localDateTimeNow(),
    ambulatory_id: '',
    incident_location: '',
    chief_complaint: '',
    initial_vitals: {
        blood_pressure: '',
        heart_rate: '',
        respiratory_rate: '',
        temperature: '',
        spo2: '',
        glucose: '',
    },
    procedures_applied: '',
    clinical_notes: '',
    outcome_notes: '',
    doctor_ids: [],
    nurse_ids: [],
});

const selectedAmbulatoryModel = computed<string | undefined>({
    get: () => (form.ambulatory_id !== '' ? form.ambulatory_id : undefined),
    set: (value) => {
        form.ambulatory_id = value ?? '';
    },
});

const filteredDoctors = computed<EmergencyCareDoctorRef[]>(() => {
    const q = doctorFilter.value.trim().toLowerCase();

    if (!q) {
        return props.catalogs.doctors;
    }

    return props.catalogs.doctors.filter(
        (doc) =>
            doc.name.toLowerCase().includes(q) ||
            doc.specialties.some((s) => s.toLowerCase().includes(q)),
    );
});

const filteredNurses = computed<EmergencyCareNurseRef[]>(() => {
    const q = nurseFilter.value.trim().toLowerCase();

    if (!q) {
        return props.catalogs.nurses;
    }

    return props.catalogs.nurses.filter(
        (nurse) =>
            nurse.name.toLowerCase().includes(q) ||
            (nurse.serviceArea ?? '').toLowerCase().includes(q),
    );
});

const hasClinicalTeam = computed(
    () => form.doctor_ids.length > 0 || form.nurse_ids.length > 0,
);

const selectedDoctorObjects = computed(() =>
    props.catalogs.doctors.filter((d) => form.doctor_ids.includes(d.id)),
);

const selectedNurseObjects = computed(() =>
    props.catalogs.nurses.filter((n) => form.nurse_ids.includes(n.id)),
);

function resetFormState(): void {
    form.clearErrors();
    patientSearchQuery.value = '';
    patientSearchResults.value = [];
    selectedPatient.value = null;
    doctorFilter.value = '';
    nurseFilter.value = '';

    const item = props.editingItem;

    if (item) {
        form.patient_mode = item.isUnidentified ? 'unidentified' : 'existing';
        form.patient_user_id = item.patient?.id ?? null;
        form.quick_first_name = '';
        form.quick_last_name = '';
        form.quick_nacionality = 'V';
        form.quick_dni = '';
        form.quick_email = '';
        form.quick_birth_date = '';
        form.quick_gender = '';
        form.quick_phone_mobile = '';
        form.unidentified_alias = item.unidentifiedAlias ?? '';
        form.unidentified_notes = item.unidentifiedNotes ?? '';
        form.event_type = item.eventType;
        form.triage_level = item.triageLevel;
        form.status = item.status;
        form.arrived_at = item.arrivedAtInput || localDateTimeNow();
        form.ambulatory_id = item.ambulatoryId ? String(item.ambulatoryId) : '';
        form.incident_location = item.incidentLocation ?? '';
        form.chief_complaint = item.chiefComplaint;
        form.initial_vitals = {
            blood_pressure: String(item.initialVitals?.blood_pressure ?? ''),
            heart_rate:
                item.initialVitals?.heart_rate != null
                    ? String(item.initialVitals.heart_rate)
                    : '',
            respiratory_rate:
                item.initialVitals?.respiratory_rate != null
                    ? String(item.initialVitals.respiratory_rate)
                    : '',
            temperature:
                item.initialVitals?.temperature != null
                    ? String(item.initialVitals.temperature)
                    : '',
            spo2:
                item.initialVitals?.spo2 != null
                    ? String(item.initialVitals.spo2)
                    : '',
            glucose:
                item.initialVitals?.glucose != null
                    ? String(item.initialVitals.glucose)
                    : '',
        };
        form.procedures_applied = item.proceduresApplied ?? '';
        form.clinical_notes = item.clinicalNotes ?? '';
        form.outcome_notes = item.outcomeNotes ?? '';
        form.doctor_ids = item.doctors.map((d) => d.id);
        form.nurse_ids = item.nurses.map((n) => n.id);

        return;
    }

    form.patient_mode = 'existing';
    form.patient_user_id = null;
    form.quick_first_name = '';
    form.quick_last_name = '';
    form.quick_nacionality = 'V';
    form.quick_dni = '';
    form.quick_email = '';
    form.quick_birth_date = '';
    form.quick_gender = '';
    form.quick_phone_mobile = '';
    form.unidentified_alias = '';
    form.unidentified_notes = '';
    form.event_type = 'traffic_accident';
    form.triage_level = 'II';
    form.status = 'in_attention';
    form.arrived_at = localDateTimeNow();
    form.ambulatory_id = props.catalogs.defaultAmbulatoryId
        ? String(props.catalogs.defaultAmbulatoryId)
        : '';
    form.incident_location = '';
    form.chief_complaint = '';
    form.initial_vitals = {
        blood_pressure: '',
        heart_rate: '',
        respiratory_rate: '',
        temperature: '',
        spo2: '',
        glucose: '',
    };
    form.procedures_applied = '';
    form.clinical_notes = '';
    form.outcome_notes = '';
    form.doctor_ids = [];
    form.nurse_ids = [];
}

watch(
    () => [props.open, props.editingItem] as const,
    ([isOpen]) => {
        if (isOpen) {
            resetFormState();
        }
    },
    { immediate: true },
);

watch(patientSearchQuery, (query) => {
    if (searchTimer) {
        clearTimeout(searchTimer);
        searchTimer = null;
    }

    if (searchAbort) {
        searchAbort.abort();
        searchAbort = null;
    }

    const trimmed = query.trim();

    if (trimmed.length < 2) {
        patientSearchResults.value = [];
        isSearchingPatient.value = false;

        return;
    }

    searchTimer = setTimeout(() => {
        void runPatientSearch(trimmed);
    }, 320);
});

async function runPatientSearch(term: string): Promise<void> {
    const controller = new AbortController();
    searchAbort = controller;
    isSearchingPatient.value = true;

    try {
        const url = lookupPatientsRoute.url(
            { role: roleSlug.value },
            { query: { q: term } },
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

        if (!response.ok) {
            patientSearchResults.value = [];

            return;
        }

        const payload = (await response.json()) as {
            patients: EmergencyCareLookupPatient[];
        };
        patientSearchResults.value = payload.patients ?? [];
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        patientSearchResults.value = [];
    } finally {
        isSearchingPatient.value = false;
    }
}

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    if (searchAbort) {
        searchAbort.abort();
    }
});

function selectExistingPatient(patient: EmergencyCareLookupPatient): void {
    selectedPatient.value = patient;
    form.patient_user_id = patient.id;
    patientSearchQuery.value = '';
    patientSearchResults.value = [];
    form.clearErrors('patient_user_id');
}

function clearSelectedPatient(): void {
    selectedPatient.value = null;
    form.patient_user_id = null;
}

function toggleDoctor(id: number): void {
    if (form.doctor_ids.includes(id)) {
        form.doctor_ids = form.doctor_ids.filter((item) => item !== id);
    } else {
        form.doctor_ids = [...form.doctor_ids, id];
    }

    form.clearErrors('doctor_ids');
}

function toggleNurse(id: number): void {
    if (form.nurse_ids.includes(id)) {
        form.nurse_ids = form.nurse_ids.filter((item) => item !== id);
    } else {
        form.nurse_ids = [...form.nurse_ids, id];
    }

    form.clearErrors('doctor_ids');
}

function submit(): void {
    if (form.processing) {
        return;
    }

    if (isEditing.value && props.editingItem) {
        const url = updateEmergencyRoute.url({
            role: roleSlug.value,
            emergencyCare: props.editingItem.id,
        });

        form.patch(url, {
            preserveScroll: true,
            onSuccess: () => {
                emit('saved');
                emit('update:open', false);
            },
        });

        return;
    }

    const url = storeEmergencyRoute.url({
        role: roleSlug.value,
    });

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            emit('saved');
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="emg-sheet-content p-0 d-flex flex-column"
        >
            <SheetHeader class="emg-sheet-header">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="emg-sheet-badge clinic-text-xs">
                        <Siren :size="14" aria-hidden="true" />
                        <span>{{
                            isEditing
                                ? editingItem?.eventCode
                                : 'Nuevo evento de emergencia'
                        }}</span>
                    </span>
                </div>
                <SheetTitle class="clinic-text-section fw-semibold mb-0">
                    {{
                        isEditing
                            ? 'Actualizar atención de emergencia'
                            : 'Registrar atención de emergencia'
                    }}
                </SheetTitle>
                <SheetDescription
                    class="clinic-text-sm text-body-secondary mb-0"
                >
                    Documenta el evento, triaje, primeros auxilios y asigna el
                    equipo médico y de enfermería interviniente.
                </SheetDescription>
            </SheetHeader>

            <form
                id="emergency-care-form"
                class="emg-sheet-body"
                novalidate
                @submit.prevent="submit"
            >
                <!-- 1. Identificación del paciente (solo en creación) -->
                <section v-if="!isEditing" class="emg-section">
                    <h3 class="emg-section-title mb-2">
                        1. Identificación del paciente
                    </h3>

                    <div
                        class="emg-mode-grid"
                        role="radiogroup"
                        aria-label="Modalidad de identificación del paciente"
                    >
                        <button
                            type="button"
                            class="emg-mode-btn"
                            :class="{
                                'is-active': form.patient_mode === 'existing',
                            }"
                            @click="form.patient_mode = 'existing'"
                        >
                            <Link2 :size="16" aria-hidden="true" />
                            <span>Paciente registrado</span>
                        </button>

                        <button
                            type="button"
                            class="emg-mode-btn"
                            :class="{
                                'is-active':
                                    form.patient_mode === 'quick_register',
                            }"
                            @click="form.patient_mode = 'quick_register'"
                        >
                            <UserPlus :size="16" aria-hidden="true" />
                            <span>Registro rápido</span>
                        </button>

                        <button
                            type="button"
                            class="emg-mode-btn"
                            :class="{
                                'is-active':
                                    form.patient_mode === 'unidentified',
                            }"
                            @click="form.patient_mode = 'unidentified'"
                        >
                            <UserRoundX :size="16" aria-hidden="true" />
                            <span>No identificado (NN)</span>
                        </button>
                    </div>

                    <!-- Modo: existente -->
                    <div
                        v-if="form.patient_mode === 'existing'"
                        class="emg-mode-panel"
                    >
                        <div
                            v-if="selectedPatient"
                            class="emg-selected-patient"
                        >
                            <div class="min-width-0">
                                <div class="fw-semibold clinic-text-sm">
                                    {{ selectedPatient.name }}
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{
                                        selectedPatient.dniFormatted ||
                                        'Sin DNI'
                                    }}
                                    · {{ selectedPatient.email }}
                                    <span v-if="selectedPatient.mrn">
                                        · MRN {{ selectedPatient.mrn }}
                                    </span>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="emg-chip-remove"
                                aria-label="Quitar paciente seleccionado"
                                @click="clearSelectedPatient"
                            >
                                <X :size="15" />
                            </button>
                        </div>

                        <template v-else>
                            <Label
                                for="emg_patient_search"
                                class="emg-label mb-1"
                            >
                                Buscar por cédula, nombre o correo
                                <span class="text-danger">*</span>
                            </Label>
                            <div class="emg-search-wrap">
                                <Search
                                    :size="15"
                                    class="emg-search-icon"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="emg_patient_search"
                                    v-model="patientSearchQuery"
                                    type="search"
                                    placeholder="Ej. 12345678 o María Pérez"
                                    class="emg-control emg-control--with-icon"
                                />
                            </div>
                            <p
                                v-if="isSearchingPatient"
                                class="clinic-text-xs text-body-secondary mt-1 mb-0"
                            >
                                Buscando pacientes...
                            </p>
                            <ul
                                v-else-if="patientSearchResults.length > 0"
                                class="emg-lookup-list mt-2 mb-0"
                            >
                                <li
                                    v-for="patient in patientSearchResults"
                                    :key="patient.id"
                                >
                                    <button
                                        type="button"
                                        class="emg-lookup-item"
                                        @click="selectExistingPatient(patient)"
                                    >
                                        <span class="fw-semibold clinic-text-sm">
                                            {{ patient.name }}
                                        </span>
                                        <span
                                            class="clinic-text-xs text-body-secondary clinic-tabular"
                                        >
                                            {{
                                                patient.dniFormatted ||
                                                'Sin DNI'
                                            }}
                                            · {{ patient.email }}
                                        </span>
                                    </button>
                                </li>
                            </ul>
                        </template>
                        <InputError :message="form.errors.patient_user_id" />
                    </div>

                    <!-- Modo: registro rápido -->
                    <div
                        v-else-if="form.patient_mode === 'quick_register'"
                        class="emg-mode-panel"
                    >
                        <p class="clinic-text-xs text-body-secondary mb-2">
                            Se creará la ficha de paciente en el acto y se le
                            enviará el correo para establecer su contraseña.
                        </p>
                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <Label for="quick_first_name" class="emg-label">
                                    Nombres <span class="text-danger">*</span>
                                </Label>
                                <Input
                                    id="quick_first_name"
                                    v-model="form.quick_first_name"
                                    type="text"
                                    class="emg-control"
                                />
                                <InputError
                                    :message="form.errors.quick_first_name"
                                />
                            </div>
                            <div class="col-12 col-sm-6">
                                <Label for="quick_last_name" class="emg-label">
                                    Apellidos <span class="text-danger">*</span>
                                </Label>
                                <Input
                                    id="quick_last_name"
                                    v-model="form.quick_last_name"
                                    type="text"
                                    class="emg-control"
                                />
                                <InputError
                                    :message="form.errors.quick_last_name"
                                />
                            </div>
                            <div class="col-4">
                                <Label
                                    for="quick_nacionality"
                                    class="emg-label"
                                >
                                    Nac. <span class="text-danger">*</span>
                                </Label>
                                <Select v-model="form.quick_nacionality">
                                    <SelectTrigger
                                        id="quick_nacionality"
                                        class="emg-control w-100"
                                    >
                                        <SelectValue placeholder="Nac." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="opt in catalogs.availableNacionalities"
                                            :key="opt.value"
                                            :value="opt.value"
                                        >
                                            {{ opt.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="col-8">
                                <Label for="quick_dni" class="emg-label">
                                    Documento <span class="text-danger">*</span>
                                </Label>
                                <Input
                                    id="quick_dni"
                                    v-model="form.quick_dni"
                                    inputmode="numeric"
                                    placeholder="12345678"
                                    class="emg-control clinic-tabular"
                                />
                                <InputError :message="form.errors.quick_dni" />
                            </div>
                            <div class="col-12">
                                <Label for="quick_email" class="emg-label">
                                    Correo electrónico
                                    <span class="text-danger">*</span>
                                </Label>
                                <Input
                                    id="quick_email"
                                    v-model="form.quick_email"
                                    type="email"
                                    placeholder="paciente@correo.com"
                                    class="emg-control"
                                />
                                <InputError
                                    :message="form.errors.quick_email"
                                />
                            </div>
                            <div class="col-12 col-sm-4">
                                <Label for="quick_birth_date" class="emg-label">
                                    Nacimiento
                                    <span class="text-danger">*</span>
                                </Label>
                                <Input
                                    id="quick_birth_date"
                                    v-model="form.quick_birth_date"
                                    type="date"
                                    class="emg-control clinic-tabular"
                                />
                                <InputError
                                    :message="form.errors.quick_birth_date"
                                />
                            </div>
                            <div class="col-12 col-sm-4">
                                <Label for="quick_gender" class="emg-label">
                                    Género <span class="text-danger">*</span>
                                </Label>
                                <Select v-model="form.quick_gender">
                                    <SelectTrigger
                                        id="quick_gender"
                                        class="emg-control w-100"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="opt in catalogs.availableGenders"
                                            :key="opt.value"
                                            :value="opt.value"
                                        >
                                            {{ opt.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.quick_gender"
                                />
                            </div>
                            <div class="col-12 col-sm-4">
                                <Label
                                    for="quick_phone_mobile"
                                    class="emg-label"
                                >
                                    Móvil <span class="text-danger">*</span>
                                </Label>
                                <Input
                                    id="quick_phone_mobile"
                                    v-model="form.quick_phone_mobile"
                                    type="tel"
                                    placeholder="04141234567"
                                    class="emg-control clinic-tabular"
                                />
                                <InputError
                                    :message="form.errors.quick_phone_mobile"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Modo: NN -->
                    <div v-else class="emg-mode-panel emg-mode-panel--warning">
                        <p class="clinic-text-xs mb-2">
                            Usa esta opción cuando la persona ingrese sin
                            documentos o inconsciente. Podrás vincularla a una
                            ficha real más adelante.
                        </p>
                        <div class="mb-2">
                            <Label for="unidentified_alias" class="emg-label">
                                Alias o referencia temporal
                                <span class="text-danger">*</span>
                            </Label>
                            <Input
                                id="unidentified_alias"
                                v-model="form.unidentified_alias"
                                type="text"
                                placeholder="Ej. NN Masculino aprox. 30 años - accidente vial"
                                class="emg-control"
                            />
                            <InputError
                                :message="form.errors.unidentified_alias"
                            />
                        </div>
                        <div>
                            <Label for="unidentified_notes" class="emg-label">
                                Señas particulares / vestimenta
                            </Label>
                            <textarea
                                id="unidentified_notes"
                                v-model="form.unidentified_notes"
                                rows="2"
                                class="form-control emg-control"
                                placeholder="Describe características físicas o prendas para facilitar su identificación posterior..."
                            />
                            <InputError
                                :message="form.errors.unidentified_notes"
                            />
                        </div>
                    </div>
                </section>

                <!-- 2. Datos del evento y triaje -->
                <section class="emg-section">
                    <h3 class="emg-section-title mb-2">
                        {{
                            isEditing
                                ? '1. Datos del evento y triaje'
                                : '2. Datos del evento y triaje'
                        }}
                    </h3>

                    <div class="row g-2">
                        <div class="col-12 col-sm-6">
                            <Label for="event_type" class="emg-label">
                                Tipo de emergencia
                                <span class="text-danger">*</span>
                            </Label>
                            <Select v-model="form.event_type">
                                <SelectTrigger
                                    id="event_type"
                                    class="emg-control w-100"
                                >
                                    <SelectValue
                                        placeholder="Seleccione tipo"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="opt in catalogs.eventTypes"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.event_type" />
                        </div>

                        <div class="col-12 col-sm-6">
                            <Label for="triage_level" class="emg-label">
                                Nivel de triaje
                                <span class="text-danger">*</span>
                            </Label>
                            <Select v-model="form.triage_level">
                                <SelectTrigger
                                    id="triage_level"
                                    class="emg-control w-100"
                                >
                                    <SelectValue
                                        placeholder="Seleccione nivel"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="opt in catalogs.triageLevels"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.triage_level" />
                        </div>

                        <div class="col-12 col-sm-6">
                            <Label for="status" class="emg-label">
                                Estado / Desenlace
                                <span class="text-danger">*</span>
                            </Label>
                            <Select v-model="form.status">
                                <SelectTrigger
                                    id="status"
                                    class="emg-control w-100"
                                >
                                    <SelectValue
                                        placeholder="Seleccione estado"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="opt in catalogs.statuses"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.status" />
                        </div>

                        <div class="col-12 col-sm-6">
                            <Label for="arrived_at" class="emg-label">
                                Fecha y hora de ingreso
                            </Label>
                            <Input
                                id="arrived_at"
                                v-model="form.arrived_at"
                                type="datetime-local"
                                class="emg-control clinic-tabular"
                            />
                            <InputError :message="form.errors.arrived_at" />
                        </div>

                        <div class="col-12 col-sm-6">
                            <Label for="ambulatory_id" class="emg-label">
                                Sucursal
                            </Label>
                            <Select v-model="selectedAmbulatoryModel">
                                <SelectTrigger
                                    id="ambulatory_id"
                                    class="emg-control w-100"
                                >
                                    <SelectValue
                                        placeholder="Seleccione sucursal"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="amb in catalogs.ambulatories"
                                        :key="amb.id"
                                        :value="String(amb.id)"
                                    >
                                        {{ amb.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.ambulatory_id" />
                        </div>

                        <div class="col-12 col-sm-6">
                            <Label for="incident_location" class="emg-label">
                                Lugar del incidente
                            </Label>
                            <Input
                                id="incident_location"
                                v-model="form.incident_location"
                                type="text"
                                placeholder="Ej. Av. frente a la sucursal"
                                class="emg-control"
                            />
                            <InputError
                                :message="form.errors.incident_location"
                            />
                        </div>

                        <div class="col-12">
                            <Label for="chief_complaint" class="emg-label">
                                Motivo / Descripción inicial
                                <span class="text-danger">*</span>
                            </Label>
                            <textarea
                                id="chief_complaint"
                                v-model="form.chief_complaint"
                                rows="2"
                                class="form-control emg-control"
                                placeholder="Describe el motivo de ingreso, lesiones visibles o síntomas..."
                            />
                            <InputError
                                :message="form.errors.chief_complaint"
                            />
                        </div>
                    </div>
                </section>

                <!-- 3. Equipo médico y enfermería -->
                <section class="emg-section">
                    <div
                        class="d-flex align-items-center justify-content-between gap-2 mb-2"
                    >
                        <h3 class="emg-section-title mb-0">
                            {{
                                isEditing
                                    ? '2. Equipo que atendió'
                                    : '3. Equipo que atendió'
                            }}
                            <span class="text-danger">*</span>
                        </h3>
                        <span
                            class="badge rounded-pill clinic-tabular"
                            :class="
                                hasClinicalTeam
                                    ? 'text-bg-success'
                                    : 'text-bg-warning'
                            "
                        >
                            {{ form.doctor_ids.length }} méd. ·
                            {{ form.nurse_ids.length }} enf.
                        </span>
                    </div>

                    <div
                        v-if="!hasClinicalTeam"
                        class="emg-team-warning clinic-text-xs mb-2"
                    >
                        <AlertCircle :size="14" aria-hidden="true" />
                        <span>
                            Asigna al menos un médico especialista o personal de
                            enfermería.
                        </span>
                    </div>
                    <InputError :message="form.errors.doctor_ids" />

                    <!-- Médicos -->
                    <div class="emg-team-box mb-3">
                        <div class="emg-team-head">
                            <span class="d-inline-flex align-items-center gap-1">
                                <Stethoscope :size="15" aria-hidden="true" />
                                <span>Médicos especialistas</span>
                            </span>
                            <Input
                                v-model="doctorFilter"
                                type="search"
                                placeholder="Filtrar..."
                                class="emg-team-filter"
                            />
                        </div>

                        <div
                            v-if="selectedDoctorObjects.length > 0"
                            class="emg-chip-row mb-2"
                        >
                            <button
                                v-for="doc in selectedDoctorObjects"
                                :key="doc.id"
                                type="button"
                                class="emg-selected-chip"
                                @click="toggleDoctor(doc.id)"
                            >
                                <span>{{ doc.name }}</span>
                                <X :size="12" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="emg-option-list">
                            <button
                                v-for="doc in filteredDoctors"
                                :key="doc.id"
                                type="button"
                                class="emg-option-item"
                                :class="{
                                    'is-selected': form.doctor_ids.includes(
                                        doc.id,
                                    ),
                                }"
                                @click="toggleDoctor(doc.id)"
                            >
                                <span class="min-width-0 text-start">
                                    <span
                                        class="d-block clinic-text-sm fw-medium"
                                        >{{ doc.name }}</span
                                    >
                                    <span
                                        v-if="doc.specialties.length > 0"
                                        class="d-block clinic-text-xs text-body-secondary"
                                    >
                                        {{ doc.specialties.join(', ') }}
                                    </span>
                                </span>
                                <Check
                                    v-if="form.doctor_ids.includes(doc.id)"
                                    :size="16"
                                    class="flex-shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                            </button>
                            <p
                                v-if="filteredDoctors.length === 0"
                                class="clinic-text-xs text-body-secondary mb-0 p-2 text-center"
                            >
                                No hay médicos disponibles con ese criterio.
                            </p>
                        </div>
                    </div>

                    <!-- Enfermería -->
                    <div class="emg-team-box">
                        <div class="emg-team-head">
                            <span class="d-inline-flex align-items-center gap-1">
                                <Activity :size="15" aria-hidden="true" />
                                <span>Personal de enfermería</span>
                            </span>
                            <Input
                                v-model="nurseFilter"
                                type="search"
                                placeholder="Filtrar..."
                                class="emg-team-filter"
                            />
                        </div>

                        <div
                            v-if="selectedNurseObjects.length > 0"
                            class="emg-chip-row mb-2"
                        >
                            <button
                                v-for="nurse in selectedNurseObjects"
                                :key="nurse.id"
                                type="button"
                                class="emg-selected-chip emg-selected-chip--info"
                                @click="toggleNurse(nurse.id)"
                            >
                                <span>{{ nurse.name }}</span>
                                <X :size="12" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="emg-option-list">
                            <button
                                v-for="nurse in filteredNurses"
                                :key="nurse.id"
                                type="button"
                                class="emg-option-item"
                                :class="{
                                    'is-selected': form.nurse_ids.includes(
                                        nurse.id,
                                    ),
                                }"
                                @click="toggleNurse(nurse.id)"
                            >
                                <span class="min-width-0 text-start">
                                    <span
                                        class="d-block clinic-text-sm fw-medium"
                                        >{{ nurse.name }}</span
                                    >
                                    <span
                                        v-if="
                                            nurse.serviceArea ||
                                            nurse.nursingLevel
                                        "
                                        class="d-block clinic-text-xs text-body-secondary"
                                    >
                                        {{
                                            [
                                                nurse.nursingLevel,
                                                nurse.serviceArea,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </span>
                                </span>
                                <Check
                                    v-if="form.nurse_ids.includes(nurse.id)"
                                    :size="16"
                                    class="flex-shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                            </button>
                            <p
                                v-if="filteredNurses.length === 0"
                                class="clinic-text-xs text-body-secondary mb-0 p-2 text-center"
                            >
                                No hay personal de enfermería disponible con ese
                                criterio.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- 4. Signos vitales iniciales y procedimientos -->
                <section class="emg-section">
                    <h3 class="emg-section-title mb-2">
                        {{
                            isEditing
                                ? '3. Signos vitales y atención aplicada'
                                : '4. Signos vitales y atención aplicada'
                        }}
                    </h3>

                    <div class="row g-2 mb-3">
                        <div class="col-6 col-sm-4">
                            <Label for="vital_bp" class="emg-label">
                                Tensión (mmHg)
                            </Label>
                            <Input
                                id="vital_bp"
                                v-model="form.initial_vitals.blood_pressure"
                                type="text"
                                placeholder="120/80"
                                class="emg-control clinic-tabular"
                            />
                        </div>
                        <div class="col-6 col-sm-4">
                            <Label for="vital_hr" class="emg-label">
                                FC (lpm)
                            </Label>
                            <Input
                                id="vital_hr"
                                v-model="form.initial_vitals.heart_rate"
                                type="number"
                                min="0"
                                max="350"
                                placeholder="80"
                                class="emg-control clinic-tabular"
                            />
                        </div>
                        <div class="col-6 col-sm-4">
                            <Label for="vital_rr" class="emg-label">
                                FR (rpm)
                            </Label>
                            <Input
                                id="vital_rr"
                                v-model="form.initial_vitals.respiratory_rate"
                                type="number"
                                min="0"
                                max="120"
                                placeholder="18"
                                class="emg-control clinic-tabular"
                            />
                        </div>
                        <div class="col-6 col-sm-4">
                            <Label for="vital_temp" class="emg-label">
                                Temp. (°C)
                            </Label>
                            <Input
                                id="vital_temp"
                                v-model="form.initial_vitals.temperature"
                                type="number"
                                step="0.1"
                                min="25"
                                max="45"
                                placeholder="36.5"
                                class="emg-control clinic-tabular"
                            />
                        </div>
                        <div class="col-6 col-sm-4">
                            <Label for="vital_spo2" class="emg-label">
                                SpO2 (%)
                            </Label>
                            <Input
                                id="vital_spo2"
                                v-model="form.initial_vitals.spo2"
                                type="number"
                                min="0"
                                max="100"
                                placeholder="98"
                                class="emg-control clinic-tabular"
                            />
                        </div>
                        <div class="col-6 col-sm-4">
                            <Label for="vital_glucose" class="emg-label">
                                Glucosa (mg/dL)
                            </Label>
                            <Input
                                id="vital_glucose"
                                v-model="form.initial_vitals.glucose"
                                type="number"
                                min="0"
                                max="1000"
                                placeholder="95"
                                class="emg-control clinic-tabular"
                            />
                        </div>
                    </div>

                    <div class="mb-2">
                        <Label for="procedures_applied" class="emg-label">
                            Primeros auxilios / Procedimientos aplicados
                        </Label>
                        <textarea
                            id="procedures_applied"
                            v-model="form.procedures_applied"
                            rows="2"
                            class="form-control emg-control"
                            placeholder="Ej. Inmovilización cervical, curación de herida, vía venosa periférica..."
                        />
                    </div>

                    <div class="mb-2">
                        <Label for="clinical_notes" class="emg-label">
                            Notas clínicas / Evolución
                        </Label>
                        <textarea
                            id="clinical_notes"
                            v-model="form.clinical_notes"
                            rows="2"
                            class="form-control emg-control"
                            placeholder="Observaciones relevantes durante la atención..."
                        />
                    </div>

                    <div>
                        <Label for="outcome_notes" class="emg-label">
                            Resumen de desenlace / Indicaciones
                        </Label>
                        <textarea
                            id="outcome_notes"
                            v-model="form.outcome_notes"
                            rows="2"
                            class="form-control emg-control"
                            placeholder="Indicación de alta, motivo de traslado o referencia..."
                        />
                    </div>
                </section>
            </form>

            <SheetFooter class="emg-sheet-footer">
                <Button
                    type="button"
                    variant="outline"
                    class="emg-footer-btn"
                    :disabled="form.processing"
                    @click="emit('update:open', false)"
                >
                    Cancelar
                </Button>

                <Button
                    type="submit"
                    form="emergency-care-form"
                    class="emg-footer-btn emg-submit-btn"
                    :disabled="form.processing || !hasClinicalTeam"
                >
                    <Spinner v-if="form.processing" />
                    <Siren v-else :size="16" aria-hidden="true" />
                    <span>{{
                        isEditing ? 'Guardar cambios' : 'Registrar Emergencia'
                    }}</span>
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.emg-sheet-content {
    width: 100%;
    max-width: min(44rem, 100vw);
    height: 100dvh;
    background: var(--clinic-glass-overlay-bg);
    border-inline-start: 1px solid var(--bs-border-color);
}

.emg-sheet-header {
    padding: 1.1rem 1.35rem;
    border-bottom: 1px solid var(--bs-border-color);
    flex-shrink: 0;
}

.emg-sheet-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.2rem 0.6rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
}

.emg-sheet-body {
    flex: 1 1 auto;
    overflow-y: auto;
    padding: 1.25rem 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.emg-sheet-footer {
    padding: 0.9rem 1.35rem;
    border-top: 1px solid var(--bs-border-color);
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    flex-shrink: 0;
    background-color: var(--clinic-surface);
}

.emg-section {
    padding: 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.emg-section-title {
    font-size: var(--clinic-text-base);
    font-weight: 600;
    color: var(--bs-body-color);
}

.emg-mode-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr));
    gap: 0.5rem;
    margin-bottom: 0.85rem;
}

.emg-mode-btn {
    min-height: 2.75rem;
    padding: 0.5rem 0.7rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    cursor: pointer;
    transition:
        border-color 160ms var(--clinic-ease-smooth),
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

.emg-mode-btn.is-active {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.emg-mode-panel {
    padding: 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
}

.emg-mode-panel--warning {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.emg-label {
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--bs-body-color);
    margin-bottom: 0.3rem;
    display: inline-block;
}

.emg-control {
    min-height: 2.65rem;
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
}

.emg-control--with-icon {
    padding-inline-start: 2.3rem;
}

.emg-search-wrap {
    position: relative;
}

.emg-search-icon {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0.75rem;
    margin-block: auto;
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.emg-lookup-list {
    list-style: none;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    max-height: 11rem;
    overflow-y: auto;
}

.emg-lookup-item {
    width: 100%;
    text-align: left;
    padding: 0.55rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    cursor: pointer;
}

.emg-lookup-item:hover {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.emg-selected-patient {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.65rem 0.85rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.emg-chip-remove {
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-success-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
}

.emg-team-warning {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.55rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px dashed var(--bs-warning);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.emg-team-box {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    padding: 0.7rem;
    background-color: var(--clinic-surface);
}

.emg-team-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
}

.emg-team-filter {
    max-width: 12rem;
    min-height: 2.25rem;
    font-size: var(--clinic-text-xs);
}

.emg-chip-row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.emg-selected-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
}

.emg-selected-chip--info {
    border-color: var(--bs-info-border-subtle);
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.emg-option-list {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    max-height: 10rem;
    overflow-y: auto;
}

.emg-option-item {
    width: 100%;
    min-height: 2.5rem;
    padding: 0.45rem 0.65rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    cursor: pointer;
}

.emg-option-item.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.emg-footer-btn {
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-weight: 600;
}

.emg-submit-btn:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}
</style>
