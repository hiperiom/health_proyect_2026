<script setup lang="ts">
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useRoleRouting } from '@/composables/useRoleRouting';
import type { TimelineCatalogs, TimelineEpisodeSummary } from '@/types/clinical_timeline';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episodes: TimelineEpisodeSummary[];
    catalogs: TimelineCatalogs;
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    note_type: 'soap_evolution',
    clinical_episode_id: '' as string | number,
    medical_specialty_id: '' as string | number,
    title: '',
    subjective: '',
    objective: '',
    assessment: '',
    plan: '',
    coding_system: 'ICD-11',
    diagnosis_code: '',
    diagnosis_name: '',
    visibility: 'patient_visible',
    sign_now: true,
});

const icdQuery = ref('');
const icdResults = ref<Array<{ code: string; title: string }>>([]);
let timer: ReturnType<typeof setTimeout> | null = null;

function searchIcd(): void {
    if (timer) {
        clearTimeout(timer);
    }
    const q = icdQuery.value.trim();
    if (q.length < 2) {
        icdResults.value = [];
        return;
    }
    timer = setTimeout(async () => {
        try {
            const res = await fetch(moduleUrl(`/icd11/suggest?q=${encodeURIComponent(q)}`), {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                const json = await res.json();
                icdResults.value = Array.isArray(json) ? json : (json.data || []);
            }
        } catch {
            icdResults.value = [];
        }
    }, 250);
}

function pickIcd(item: { code: string; title: string }): void {
    form.diagnosis_code = item.code;
    form.diagnosis_name = item.title;
    form.coding_system = 'ICD-11';
    icdQuery.value = `${item.code} · ${item.title}`;
    icdResults.value = [];
}

const isValid = computed(() => form.title.trim().length >= 3);

function submit(signNow: boolean): void {
    form.sign_now = signNow;
    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/notes`), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            icdQuery.value = '';
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 580px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Nueva Evolución / Nota Médica (SOAP)</SheetTitle>
                <SheetDescription>
                    Registra un borrador editable o firma directamente la evolución para sellarla de forma inmutable.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit(true)">
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="soap-type">Tipo de nota</label>
                        <select id="soap-type" v-model="form.note_type" class="form-select form-select-sm">
                            <option value="soap_evolution">Evolución SOAP</option>
                            <option value="emergency_note">Nota de Emergencia</option>
                            <option value="interconsultation">Interconsulta</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="soap-visibility">Visibilidad</label>
                        <select id="soap-visibility" v-model="form.visibility" class="form-select form-select-sm">
                            <option value="patient_visible">Visible al paciente (al firmar)</option>
                            <option value="clinical_internal">Solo equipo clínico (Interna)</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="soap-episode">Encuentro / Episodio</label>
                        <select id="soap-episode" v-model="form.clinical_episode_id" class="form-select form-select-sm">
                            <option value="">Sin episodio vinculado</option>
                            <option v-for="ep in episodes" :key="ep.id" :value="ep.id">
                                {{ ep.episode_code }} · {{ ep.episode_type_label }}
                            </option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="soap-spec">Especialidad</label>
                        <select id="soap-spec" v-model="form.medical_specialty_id" class="form-select form-select-sm">
                            <option value="">General / N/D</option>
                            <option v-for="sp in catalogs.specialties" :key="sp.id" :value="sp.id">
                                {{ sp.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="soap-title">Título / Motivo *</label>
                    <input
                        id="soap-title"
                        v-model="form.title"
                        type="text"
                        class="form-control form-control-sm"
                        placeholder="Ej. Control cardiológico de hipertensión"
                        required
                    />
                    <div v-if="form.errors.title" class="text-danger clinic-text-xs mt-1">{{ form.errors.title }}</div>
                </div>

                <div class="position-relative">
                    <label class="form-label clinic-text-xs fw-semibold" for="soap-icd">Buscar diagnóstico (CIE-11)</label>
                    <input
                        id="soap-icd"
                        v-model="icdQuery"
                        type="search"
                        class="form-control form-control-sm"
                        placeholder="Escribe al menos 2 letras para buscar CIE-11…"
                        @input="searchIcd"
                    />
                    <div
                        v-if="icdResults.length > 0"
                        class="list-group position-absolute w-100 mt-1 shadow"
                        style="z-index: 60; max-height: 180px; overflow-y: auto"
                    >
                        <button
                            v-for="item in icdResults"
                            :key="item.code"
                            type="button"
                            class="list-group-item list-group-item-action py-1 clinic-text-xs"
                            @click="pickIcd(item)"
                        >
                            <strong>{{ item.code }}</strong> — {{ item.title }}
                        </button>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="soap-sys">Sistema</label>
                        <select id="soap-sys" v-model="form.coding_system" class="form-select form-select-sm">
                            <option value="ICD-11">CIE-11</option>
                            <option value="ICD-10">CIE-10</option>
                        </select>
                    </div>
                    <div class="col-3">
                        <label class="form-label clinic-text-xs" for="soap-dx-code">Código</label>
                        <input id="soap-dx-code" v-model="form.diagnosis_code" type="text" class="form-control form-control-sm font-monospace" />
                    </div>
                    <div class="col-5">
                        <label class="form-label clinic-text-xs" for="soap-dx-name">Diagnóstico</label>
                        <input id="soap-dx-name" v-model="form.diagnosis_name" type="text" class="form-control form-control-sm" />
                    </div>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="soap-s">Subjetivo (S)</label>
                    <textarea id="soap-s" v-model="form.subjective" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="soap-o">Objetivo / Examen Físico (O)</label>
                    <textarea id="soap-o" v-model="form.objective" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="soap-a">Evaluación / Análisis (A)</label>
                    <textarea id="soap-a" v-model="form.assessment" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="soap-p">Plan / Conducta (P)</label>
                    <textarea id="soap-p" v-model="form.plan" rows="2" class="form-control form-control-sm"></textarea>
                </div>

                <SheetFooter class="d-flex flex-wrap gap-2 justify-content-end pt-3 border-top">
                    <button
                        type="button"
                        class="btn btn-outline-secondary btn-sm ct-touch-btn"
                        :disabled="form.processing || !isValid"
                        @click="submit(false)"
                    >
                        Guardar Borrador
                    </button>
                    <button
                        type="submit"
                        class="btn btn-primary btn-sm ct-touch-btn"
                        :disabled="form.processing || !isValid"
                    >
                        Firmar y Cerrar
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
