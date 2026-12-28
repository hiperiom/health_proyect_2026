<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Link2, Search, UserPlus, X } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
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
    linkPatient as linkPatientRoute,
    lookupPatients as lookupPatientsRoute,
} from '@/routes/emergency-care';
import type {
    EmergencyCareCatalogs,
    EmergencyCareItem,
    EmergencyCareLookupPatient,
} from '@/types/emergency_care';

const props = defineProps<{
    open: boolean;
    item: EmergencyCareItem | null;
    catalogs: EmergencyCareCatalogs;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'linked'): void;
}>();

const { roleSlug } = useRoleRouting();

const searchQuery = ref('');
const results = ref<EmergencyCareLookupPatient[]>([]);
const isSearching = ref(false);
const selectedPatient = ref<EmergencyCareLookupPatient | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;
let abort: AbortController | null = null;

const form = useForm<{
    patient_mode: 'existing' | 'quick_register';
    patient_user_id: number | null;
    quick_first_name: string;
    quick_last_name: string;
    quick_nacionality: string;
    quick_dni: string;
    quick_email: string;
    quick_birth_date: string;
    quick_gender: string;
    quick_phone_mobile: string;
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
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.reset();
            form.clearErrors();
            searchQuery.value = '';
            results.value = [];
            selectedPatient.value = null;
        }
    },
);

watch(searchQuery, (value) => {
    if (timer) {
        clearTimeout(timer);
        timer = null;
    }

    if (abort) {
        abort.abort();
        abort = null;
    }

    const trimmed = value.trim();

    if (trimmed.length < 2) {
        results.value = [];
        isSearching.value = false;

        return;
    }

    timer = setTimeout(() => {
        void runLookup(trimmed);
    }, 320);
});

async function runLookup(term: string): Promise<void> {
    const controller = new AbortController();
    abort = controller;
    isSearching.value = true;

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
            results.value = [];

            return;
        }

        const payload = (await response.json()) as {
            patients: EmergencyCareLookupPatient[];
        };
        results.value = payload.patients ?? [];
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        results.value = [];
    } finally {
        isSearching.value = false;
    }
}

onBeforeUnmount(() => {
    if (timer) {
        clearTimeout(timer);
    }

    if (abort) {
        abort.abort();
    }
});

function pickPatient(patient: EmergencyCareLookupPatient): void {
    selectedPatient.value = patient;
    form.patient_user_id = patient.id;
    searchQuery.value = '';
    results.value = [];
    form.clearErrors('patient_user_id');
}

function submit(): void {
    if (!props.item || form.processing) {
        return;
    }

    const url = linkPatientRoute.url({
        role: roleSlug.value,
        emergencyCare: props.item.id,
    });

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            emit('linked');
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="link-sheet-content p-0 d-flex flex-column"
        >
            <SheetHeader class="link-sheet-header">
                <SheetTitle class="clinic-text-section fw-semibold mb-0">
                    Vincular paciente identificado
                </SheetTitle>
                <SheetDescription
                    class="clinic-text-sm text-body-secondary mb-0"
                >
                    <template v-if="item">
                        Vincula el evento <strong>{{ item.eventCode }}</strong>
                        ({{ item.patientDisplayName }}) a una ficha real. Se
                        creará automáticamente el episodio de emergencia en su
                        Historia Clínica.
                    </template>
                </SheetDescription>
            </SheetHeader>

            <form
                id="link-emergency-patient-form"
                class="link-sheet-body"
                novalidate
                @submit.prevent="submit"
            >
                <div class="link-mode-row">
                    <button
                        type="button"
                        class="link-mode-btn"
                        :class="{
                            'is-active': form.patient_mode === 'existing',
                        }"
                        @click="form.patient_mode = 'existing'"
                    >
                        <Link2 :size="15" aria-hidden="true" />
                        <span>Paciente registrado</span>
                    </button>
                    <button
                        type="button"
                        class="link-mode-btn"
                        :class="{
                            'is-active': form.patient_mode === 'quick_register',
                        }"
                        @click="form.patient_mode = 'quick_register'"
                    >
                        <UserPlus :size="15" aria-hidden="true" />
                        <span>Registro rápido</span>
                    </button>
                </div>

                <div
                    v-if="form.patient_mode === 'existing'"
                    class="link-panel"
                >
                    <div
                        v-if="selectedPatient"
                        class="link-selected-box"
                    >
                        <div>
                            <div class="fw-semibold clinic-text-sm">
                                {{ selectedPatient.name }}
                            </div>
                            <div
                                class="clinic-text-xs text-body-secondary clinic-tabular"
                            >
                                {{ selectedPatient.dniFormatted || 'Sin DNI' }}
                                · {{ selectedPatient.email }}
                            </div>
                        </div>
                        <button
                            type="button"
                            class="link-clear-btn"
                            aria-label="Cambiar paciente"
                            @click="
                                selectedPatient = null;
                                form.patient_user_id = null;
                            "
                        >
                            <X :size="14" />
                        </button>
                    </div>

                    <template v-else>
                        <Label for="link_search" class="link-label">
                            Buscar paciente por DNI, nombre o correo
                        </Label>
                        <div class="link-search-wrap">
                            <Search
                                :size="15"
                                class="link-search-icon"
                                aria-hidden="true"
                            />
                            <Input
                                id="link_search"
                                v-model="searchQuery"
                                type="search"
                                placeholder="Ej. 12345678"
                                class="link-control link-control--icon"
                            />
                        </div>
                        <p
                            v-if="isSearching"
                            class="clinic-text-xs text-body-secondary mt-1 mb-0"
                        >
                            Buscando...
                        </p>
                        <ul
                            v-else-if="results.length > 0"
                            class="link-results mt-2 mb-0"
                        >
                            <li v-for="patient in results" :key="patient.id">
                                <button
                                    type="button"
                                    class="link-result-btn"
                                    @click="pickPatient(patient)"
                                >
                                    <span class="fw-semibold clinic-text-sm">
                                        {{ patient.name }}
                                    </span>
                                    <span
                                        class="clinic-text-xs text-body-secondary clinic-tabular"
                                    >
                                        {{
                                            patient.dniFormatted || 'Sin DNI'
                                        }}
                                        · {{ patient.email }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </template>
                    <InputError :message="form.errors.patient_user_id" />
                </div>

                <div v-else class="link-panel">
                    <div class="row g-2">
                        <div class="col-12 col-sm-6">
                            <Label for="lp_first_name" class="link-label">
                                Nombres *
                            </Label>
                            <Input
                                id="lp_first_name"
                                v-model="form.quick_first_name"
                                type="text"
                                class="link-control"
                            />
                            <InputError
                                :message="form.errors.quick_first_name"
                            />
                        </div>
                        <div class="col-12 col-sm-6">
                            <Label for="lp_last_name" class="link-label">
                                Apellidos *
                            </Label>
                            <Input
                                id="lp_last_name"
                                v-model="form.quick_last_name"
                                type="text"
                                class="link-control"
                            />
                            <InputError
                                :message="form.errors.quick_last_name"
                            />
                        </div>
                        <div class="col-4">
                            <Label for="lp_nac" class="link-label">Nac. *</Label>
                            <Select v-model="form.quick_nacionality">
                                <SelectTrigger
                                    id="lp_nac"
                                    class="link-control w-100"
                                >
                                    <SelectValue />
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
                            <Label for="lp_dni" class="link-label"
                                >Documento *</Label
                            >
                            <Input
                                id="lp_dni"
                                v-model="form.quick_dni"
                                inputmode="numeric"
                                class="link-control clinic-tabular"
                            />
                            <InputError :message="form.errors.quick_dni" />
                        </div>
                        <div class="col-12">
                            <Label for="lp_email" class="link-label"
                                >Correo *</Label
                            >
                            <Input
                                id="lp_email"
                                v-model="form.quick_email"
                                type="email"
                                class="link-control"
                            />
                            <InputError :message="form.errors.quick_email" />
                        </div>
                        <div class="col-12 col-sm-4">
                            <Label for="lp_birth" class="link-label"
                                >Nacimiento *</Label
                            >
                            <Input
                                id="lp_birth"
                                v-model="form.quick_birth_date"
                                type="date"
                                class="link-control clinic-tabular"
                            />
                            <InputError
                                :message="form.errors.quick_birth_date"
                            />
                        </div>
                        <div class="col-12 col-sm-4">
                            <Label for="lp_gender" class="link-label"
                                >Género *</Label
                            >
                            <Select v-model="form.quick_gender">
                                <SelectTrigger
                                    id="lp_gender"
                                    class="link-control w-100"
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
                            <InputError :message="form.errors.quick_gender" />
                        </div>
                        <div class="col-12 col-sm-4">
                            <Label for="lp_phone" class="link-label"
                                >Móvil *</Label
                            >
                            <Input
                                id="lp_phone"
                                v-model="form.quick_phone_mobile"
                                type="tel"
                                class="link-control clinic-tabular"
                            />
                            <InputError
                                :message="form.errors.quick_phone_mobile"
                            />
                        </div>
                    </div>
                </div>
            </form>

            <SheetFooter class="link-sheet-footer">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    @click="emit('update:open', false)"
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    form="link-emergency-patient-form"
                    :disabled="
                        form.processing ||
                        (form.patient_mode === 'existing' &&
                            form.patient_user_id === null)
                    "
                >
                    <Spinner v-if="form.processing" />
                    <Link2 v-else :size="15" aria-hidden="true" />
                    <span>Vincular paciente</span>
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.link-sheet-content {
    width: 100%;
    max-width: min(34rem, 100vw);
    height: 100dvh;
    background: var(--clinic-glass-overlay-bg);
    border-inline-start: 1px solid var(--bs-border-color);
}

.link-sheet-header {
    padding: 1.1rem 1.35rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.link-sheet-body {
    flex: 1 1 auto;
    overflow-y: auto;
    padding: 1.25rem 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.link-sheet-footer {
    padding: 0.9rem 1.35rem;
    border-top: 1px solid var(--bs-border-color);
    display: flex;
    justify-content: flex-end;
    gap: 0.65rem;
    background-color: var(--clinic-surface);
}

.link-mode-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
}

.link-mode-btn {
    min-height: 2.75rem;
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
}

.link-mode-btn.is-active {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.link-panel {
    padding: 0.95rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.link-label {
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    margin-bottom: 0.3rem;
    display: inline-block;
}

.link-control {
    min-height: 2.65rem;
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
}

.link-control--icon {
    padding-inline-start: 2.3rem;
}

.link-search-wrap {
    position: relative;
}

.link-search-icon {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0.75rem;
    margin-block: auto;
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.link-results {
    list-style: none;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    max-height: 12rem;
    overflow-y: auto;
}

.link-result-btn {
    width: 100%;
    text-align: left;
    padding: 0.55rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    display: flex;
    flex-direction: column;
    cursor: pointer;
}

.link-result-btn:hover {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.link-selected-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.65rem 0.85rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.link-clear-btn {
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-success-border-subtle);
    background-color: var(--clinic-surface);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}
</style>
