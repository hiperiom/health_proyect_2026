<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    BranchNode,
    FloorNode,
    HealthCenterNode,
    OperationalStatusOption,
    SelectOption,
    SpaceNode,
    SpaceTypeOption,
    SpaceTypeValue,
} from '@/types/health_centers';

const props = defineProps<{
    open: boolean;
    center: HealthCenterNode | null;
    branch: BranchNode | null;
    floor: FloorNode | null;
    editing: SpaceNode | null;
    presetType?: SpaceTypeValue;
    spaceTypes: SpaceTypeOption[];
    operationalStatuses: OperationalStatusOption[];
    roomTypes: SelectOption[];
    genderPolicies: SelectOption[];
    isolationTypes: SelectOption[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm<{
    space_type: SpaceTypeValue;
    code: string;
    name: string;
    wing: string;
    operational_status: string;
    capacity: number;
    is_bookable: boolean;
    notes: string;
    is_active: boolean;
    attributes: Record<string, unknown>;
}>({
    space_type: 'office',
    code: '',
    name: '',
    wing: '',
    operational_status: 'available',
    capacity: 1,
    is_bookable: true,
    notes: '',
    is_active: true,
    attributes: {},
});

const isSchedulable = computed<boolean>(() =>
    ['office', 'cubicle', 'laboratory'].includes(form.space_type),
);

const allowedOperationalStatuses = computed<OperationalStatusOption[]>(() => {
    if (
        form.space_type === 'operating_room' ||
        form.space_type === 'laboratory'
    ) {
        return props.operationalStatuses;
    }

    return props.operationalStatuses.filter(
        (status) => status.value !== 'sterilizing',
    );
});

function defaultAttributesForType(
    type: SpaceTypeValue,
): Record<string, unknown> {
    switch (type) {
        case 'room':
            return {
                room_type: 'individual',
                bed_capacity: 1,
                gender_policy: 'any',
                isolation_type: 'none',
                has_oxygen: true,
                has_suction: false,
                has_monitor: false,
                has_private_bathroom: true,
                has_companion_bed: true,
                has_nurse_call: true,
                has_air_conditioning: true,
                daily_rate: '',
            };
        case 'office':
            return {
                specialty_focus: '',
                workstation_count: 1,
                has_exam_table: true,
                has_sink: true,
                has_computer: true,
                has_printer: false,
                has_telemedicine_kit: false,
            };
        case 'operating_room':
            return {
                surgery_complexity: 'general',
                sterilization_status: 'sterile',
                has_anesthesia_machine: true,
                has_laminar_flow: false,
                has_c_arm: false,
                has_defibrillator: true,
                has_laparoscopy_tower: false,
                has_oxygen: true,
                has_suction: true,
            };
        case 'cubicle':
            return {
                cubicle_purpose: 'observation',
                cleaning_status: 'clean',
                has_curtain_or_partition: true,
                has_oxygen: false,
                has_monitor: false,
                has_stretcher_or_chair: true,
            };
        case 'laboratory':
            return {
                lab_category: 'clinical',
                biosafety_level: 'bsl2',
                sterilization_status: 'sterile',
                workstation_count: 2,
                has_centrifuge: true,
                has_biosafety_cabinet: false,
                has_cold_storage: true,
                has_sample_reception: true,
                has_sink: true,
            };
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        form.clearErrors();
        if (props.editing) {
            form.space_type = props.editing.space_type;
            form.code = props.editing.code;
            form.name = props.editing.name;
            form.wing = props.editing.wing ?? '';
            form.operational_status = props.editing.operational_status;
            form.capacity = props.editing.capacity;
            form.is_bookable = Boolean(props.editing.is_bookable);
            form.notes = props.editing.notes ?? '';
            form.is_active = Boolean(props.editing.is_active);
            form.attributes = {
                ...defaultAttributesForType(props.editing.space_type),
                ...(props.editing.attributes ?? {}),
            };
        } else {
            const initialType: SpaceTypeValue = props.presetType ?? 'office';
            const meta = props.spaceTypes.find((t) => t.value === initialType);
            form.space_type = initialType;
            form.code = '';
            form.name = '';
            form.wing = '';
            form.operational_status = 'available';
            form.capacity = meta?.defaultCapacity ?? 1;
            form.is_bookable = meta?.defaultBookable ?? true;
            form.notes = '';
            form.is_active = true;
            form.attributes = defaultAttributesForType(initialType);
        }
    },
);

function onSpaceTypeChange(): void {
    if (props.editing) {
        return;
    }
    const meta = props.spaceTypes.find((t) => t.value === form.space_type);
    form.capacity = meta?.defaultCapacity ?? 1;
    form.is_bookable = meta?.defaultBookable ?? false;
    form.attributes = defaultAttributesForType(form.space_type);
    if (
        !allowedOperationalStatuses.value.some(
            (s) => s.value === form.operational_status,
        )
    ) {
        form.operational_status = 'available';
    }
}

function submit(): void {
    if (!props.center || !props.branch || !props.floor) {
        return;
    }

    const url = props.editing
        ? `/health-centers/${props.center.id}/branches/${props.branch.id}/floors/${props.floor.id}/spaces/${props.editing.id}`
        : `/health-centers/${props.center.id}/branches/${props.branch.id}/floors/${props.floor.id}/spaces`;

    if (props.editing) {
        form.patch(url, {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
        });
    } else {
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
        });
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="hc-sheet-content">
            <SheetHeader class="p-3 p-md-4 border-bottom border-secondary-subtle">
                <SheetTitle class="clinic-text-title fw-semibold mb-1">
                    {{
                        editing
                            ? `Editar ${editing.spaceTypeShortLabel}`
                            : 'Nuevo espacio operativo'
                    }}
                </SheetTitle>
                <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                    {{ branch?.name }} · {{ floor?.code }} · {{ floor?.name }}
                </SheetDescription>
            </SheetHeader>

            <form
                id="hc-space-form"
                class="hc-sheet-body"
                @submit.prevent="submit"
            >
                <div class="row g-3">
                    <div class="col-12 col-sm-6">
                        <label for="sp-type" class="form-label fw-medium">
                            Tipo de espacio *
                        </label>
                        <select
                            id="sp-type"
                            v-model="form.space_type"
                            class="form-select"
                            :disabled="Boolean(editing)"
                            @change="onSpaceTypeChange"
                        >
                            <option
                                v-for="t in spaceTypes"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.space_type" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="sp-code" class="form-label fw-medium">
                            Código único en el piso *
                        </label>
                        <input
                            id="sp-code"
                            v-model="form.code"
                            type="text"
                            class="form-control font-monospace text-uppercase"
                            required
                            placeholder="Ej. CON-101, LAB-01"
                        />
                        <InputError :message="form.errors.code" />
                    </div>

                    <div class="col-12 col-sm-8">
                        <label for="sp-name" class="form-label fw-medium">
                            Nombre *
                        </label>
                        <input
                            id="sp-name"
                            v-model="form.name"
                            type="text"
                            class="form-control"
                            required
                            placeholder="Ej. Consultorio de Cardiología"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="col-12 col-sm-4">
                        <label for="sp-capacity" class="form-label fw-medium">
                            Capacidad *
                        </label>
                        <input
                            id="sp-capacity"
                            v-model.number="form.capacity"
                            type="number"
                            min="1"
                            max="100"
                            class="form-control clinic-tabular"
                            required
                        />
                        <InputError :message="form.errors.capacity" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="sp-wing" class="form-label fw-medium">
                            Ala / sector
                        </label>
                        <input
                            id="sp-wing"
                            v-model="form.wing"
                            type="text"
                            class="form-control"
                            placeholder="Ej. Ala Norte"
                        />
                        <InputError :message="form.errors.wing" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="sp-op-status" class="form-label fw-medium">
                            Estado operativo
                        </label>
                        <select
                            id="sp-op-status"
                            v-model="form.operational_status"
                            class="form-select"
                        >
                            <option
                                v-for="op in allowedOperationalStatuses"
                                :key="op.value"
                                :value="op.value"
                            >
                                {{ op.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.operational_status" />
                    </div>

                    <!-- Dynamic Type-Specific Attributes -->
                    <div class="col-12">
                        <Transition name="hc-panel" mode="out-in">
                            <!-- ROOM -->
                            <div
                                v-if="form.space_type === 'room'"
                                key="attr-room"
                                class="hc-subcard d-flex flex-column gap-3"
                            >
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0">
                                    Atributos de Habitación
                                </h3>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label for="rm-type" class="form-label clinic-text-xs">Tipo</label>
                                        <select id="rm-type" v-model="form.attributes.room_type" class="form-select form-select-sm">
                                            <option v-for="rt in roomTypes" :key="rt.value" :value="rt.value">{{ rt.label }}</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="rm-beds" class="form-label clinic-text-xs">Camas</label>
                                        <input id="rm-beds" v-model.number="form.attributes.bed_capacity" type="number" min="1" max="20" class="form-control form-control-sm clinic-tabular" />
                                    </div>
                                    <div class="col-6">
                                        <label for="rm-gender" class="form-label clinic-text-xs">Política género</label>
                                        <select id="rm-gender" v-model="form.attributes.gender_policy" class="form-select form-select-sm">
                                            <option v-for="g in genderPolicies" :key="g.value" :value="g.value">{{ g.label }}</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="rm-iso" class="form-label clinic-text-xs">Aislamiento</label>
                                        <select id="rm-iso" v-model="form.attributes.isolation_type" class="form-select form-select-sm">
                                            <option v-for="i in isolationTypes" :key="i.value" :value="i.value">{{ i.label }}</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="rm-rate" class="form-label clinic-text-xs">Tarifa diaria</label>
                                        <input id="rm-rate" v-model="form.attributes.daily_rate" type="number" step="0.01" min="0" class="form-control form-control-sm clinic-tabular" />
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 clinic-text-xs">
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_oxygen" type="checkbox" class="form-check-input mt-0" /> Oxígeno</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_suction" type="checkbox" class="form-check-input mt-0" /> Succión</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_monitor" type="checkbox" class="form-check-input mt-0" /> Monitor</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_private_bathroom" type="checkbox" class="form-check-input mt-0" /> Baño privado</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_companion_bed" type="checkbox" class="form-check-input mt-0" /> Cama acomp.</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_nurse_call" type="checkbox" class="form-check-input mt-0" /> Timbre enf.</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_air_conditioning" type="checkbox" class="form-check-input mt-0" /> Aire acond.</label>
                                </div>
                            </div>

                            <!-- OFFICE -->
                            <div
                                v-else-if="form.space_type === 'office'"
                                key="attr-office"
                                class="hc-subcard d-flex flex-column gap-3"
                            >
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0">
                                    Atributos de Oficina / Consultorio
                                </h3>
                                <div class="row g-2">
                                    <div class="col-8">
                                        <label for="of-spec" class="form-label clinic-text-xs">Especialidad / enfoque</label>
                                        <input id="of-spec" v-model="form.attributes.specialty_focus" type="text" class="form-control form-control-sm" placeholder="Ej. Pediatría" />
                                    </div>
                                    <div class="col-4">
                                        <label for="of-ws" class="form-label clinic-text-xs">Estaciones</label>
                                        <input id="of-ws" v-model.number="form.attributes.workstation_count" type="number" min="1" max="20" class="form-control form-control-sm clinic-tabular" />
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 clinic-text-xs">
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_exam_table" type="checkbox" class="form-check-input mt-0" /> Camilla</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_sink" type="checkbox" class="form-check-input mt-0" /> Lavamanos</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_computer" type="checkbox" class="form-check-input mt-0" /> Computador</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_printer" type="checkbox" class="form-check-input mt-0" /> Impresora</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_telemedicine_kit" type="checkbox" class="form-check-input mt-0" /> Kit telemedicina</label>
                                </div>
                            </div>

                            <!-- OPERATING ROOM -->
                            <div
                                v-else-if="form.space_type === 'operating_room'"
                                key="attr-or"
                                class="hc-subcard d-flex flex-column gap-3"
                            >
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0">
                                    Atributos de Quirófano
                                </h3>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label for="or-comp" class="form-label clinic-text-xs">Complejidad</label>
                                        <select id="or-comp" v-model="form.attributes.surgery_complexity" class="form-select form-select-sm">
                                            <option value="ambulatory">Ambulatoria</option>
                                            <option value="general">General</option>
                                            <option value="high_complexity">Alta complejidad</option>
                                            <option value="hybrid">Híbrido</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="or-sterile" class="form-label clinic-text-xs">Esterilización</label>
                                        <select id="or-sterile" v-model="form.attributes.sterilization_status" class="form-select form-select-sm">
                                            <option value="sterile">Estéril</option>
                                            <option value="in_sterilization">En proceso</option>
                                            <option value="pending_sterilization">Pendiente</option>
                                            <option value="contaminated">Contaminado</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 clinic-text-xs">
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_anesthesia_machine" type="checkbox" class="form-check-input mt-0" /> Máquina anestesia</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_laminar_flow" type="checkbox" class="form-check-input mt-0" /> Flujo laminar</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_c_arm" type="checkbox" class="form-check-input mt-0" /> Arco en C</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_defibrillator" type="checkbox" class="form-check-input mt-0" /> Desfibrilador</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_laparoscopy_tower" type="checkbox" class="form-check-input mt-0" /> Torre laparoscopía</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_oxygen" type="checkbox" class="form-check-input mt-0" /> Oxígeno</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_suction" type="checkbox" class="form-check-input mt-0" /> Succión</label>
                                </div>
                            </div>

                            <!-- CUBICLE -->
                            <div
                                v-else-if="form.space_type === 'cubicle'"
                                key="attr-cubicle"
                                class="hc-subcard d-flex flex-column gap-3"
                            >
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0">
                                    Atributos de Cubículo
                                </h3>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label for="cb-purp" class="form-label clinic-text-xs">Propósito</label>
                                        <select id="cb-purp" v-model="form.attributes.cubicle_purpose" class="form-select form-select-sm">
                                            <option value="triage">Triaje</option>
                                            <option value="sampling">Toma de muestras</option>
                                            <option value="observation">Observación</option>
                                            <option value="infusion">Infusión / Tratamiento</option>
                                            <option value="vaccination">Vacunación</option>
                                            <option value="emergency">Emergencia</option>
                                            <option value="recovery">Recuperación</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="cb-clean" class="form-label clinic-text-xs">Limpieza</label>
                                        <select id="cb-clean" v-model="form.attributes.cleaning_status" class="form-select form-select-sm">
                                            <option value="clean">Limpio</option>
                                            <option value="in_cleaning">En limpieza</option>
                                            <option value="pending_cleaning">Pendiente</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 clinic-text-xs">
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_curtain_or_partition" type="checkbox" class="form-check-input mt-0" /> Mampara/cortina</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_oxygen" type="checkbox" class="form-check-input mt-0" /> Oxígeno</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_monitor" type="checkbox" class="form-check-input mt-0" /> Monitor</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_stretcher_or_chair" type="checkbox" class="form-check-input mt-0" /> Camilla/silla</label>
                                </div>
                            </div>

                            <!-- LABORATORY -->
                            <div
                                v-else
                                key="attr-lab"
                                class="hc-subcard d-flex flex-column gap-3"
                            >
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-0">
                                    Atributos de Laboratorio
                                </h3>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label for="lb-cat" class="form-label clinic-text-xs">Categoría</label>
                                        <select id="lb-cat" v-model="form.attributes.lab_category" class="form-select form-select-sm">
                                            <option value="clinical">Clínico</option>
                                            <option value="microbiology">Microbiología</option>
                                            <option value="hematology">Hematología</option>
                                            <option value="imaging">Imagenología</option>
                                            <option value="pathology">Patología</option>
                                            <option value="molecular">Biología molecular</option>
                                            <option value="sampling">Toma de muestras</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="lb-bio" class="form-label clinic-text-xs">Bioseguridad</label>
                                        <select id="lb-bio" v-model="form.attributes.biosafety_level" class="form-select form-select-sm">
                                            <option value="bsl1">BSL-1</option>
                                            <option value="bsl2">BSL-2</option>
                                            <option value="bsl3">BSL-3</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="lb-sterile" class="form-label clinic-text-xs">Esterilización</label>
                                        <select id="lb-sterile" v-model="form.attributes.sterilization_status" class="form-select form-select-sm">
                                            <option value="sterile">Estéril</option>
                                            <option value="in_sterilization">En proceso</option>
                                            <option value="pending_sterilization">Pendiente</option>
                                            <option value="contaminated">Contaminado</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="lb-ws" class="form-label clinic-text-xs">Puestos</label>
                                        <input id="lb-ws" v-model.number="form.attributes.workstation_count" type="number" min="1" max="50" class="form-control form-control-sm clinic-tabular" />
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 clinic-text-xs">
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_centrifuge" type="checkbox" class="form-check-input mt-0" /> Centrífuga</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_biosafety_cabinet" type="checkbox" class="form-check-input mt-0" /> Cabina bioseguridad</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_cold_storage" type="checkbox" class="form-check-input mt-0" /> Cadena de frío</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_sample_reception" type="checkbox" class="form-check-input mt-0" /> Recepción muestras</label>
                                    <label class="form-check-label d-inline-flex align-items-center gap-1"><input v-model="form.attributes.has_sink" type="checkbox" class="form-check-input mt-0" /> Lavamanos</label>
                                </div>
                            </div>
                        </Transition>
                    </div>

                    <div v-if="isSchedulable" class="col-12">
                        <div class="form-check form-switch">
                            <input
                                id="sp-bookable"
                                v-model="form.is_bookable"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                            />
                            <label class="form-check-label fw-medium" for="sp-bookable">
                                Agendable en Organizador de Citas (anti-choque entre médicos)
                            </label>
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="sp-notes" class="form-label fw-medium">
                            Observaciones
                        </label>
                        <textarea
                            id="sp-notes"
                            v-model="form.notes"
                            class="form-control"
                            rows="2"
                            placeholder="Notas operativas o equipamiento adicional..."
                        />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input
                                id="sp-active"
                                v-model="form.is_active"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                            />
                            <label class="form-check-label fw-medium" for="sp-active">
                                Espacio activo operativamente
                            </label>
                        </div>
                    </div>
                </div>
            </form>

            <SheetFooter class="hc-sheet-footer">
                <SheetClose as-child>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :disabled="form.processing"
                    >
                        Cancelar
                    </button>
                </SheetClose>
                <button
                    type="submit"
                    form="hc-space-form"
                    class="btn btn-primary"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : editing
                              ? 'Guardar cambios'
                              : 'Crear espacio'
                    }}
                </button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
