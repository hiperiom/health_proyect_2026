<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    Award,
    CheckCircle2,
    Plus,
    Trash,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import type { DoctorTitleItem } from '@/types/doctors';

const props = defineProps<{
    modelValue: DoctorTitleItem[];
    error?: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: DoctorTitleItem[]];
}>();

const draftTitle = ref('');
const draftInstitution = ref('');
const draftYear = ref<string | number>('');
const draftError = ref<string | null>(null);

const currentYear = new Date().getFullYear();

const verifiedCount = computed<number>(
    () => props.modelValue.filter((item) => item.is_verified).length,
);

function addTitle(): void {
    const title = draftTitle.value.trim();

    if (title === '') {
        draftError.value = 'Escribe el nombre del título profesional.';

        return;
    }

    let parsedYear: number | null = null;
    const rawYear = String(draftYear.value ?? '').trim();
    if (rawYear !== '') {
        const numericYear = Number(rawYear);
        if (
            !Number.isInteger(numericYear) ||
            numericYear < 1950 ||
            numericYear > currentYear + 1
        ) {
            draftError.value = `El año debe estar entre 1950 y ${currentYear + 1}.`;

            return;
        }
        parsedYear = numericYear;
    }

    draftError.value = null;

    const next: DoctorTitleItem[] = [
        ...props.modelValue,
        {
            title,
            institution: draftInstitution.value.trim() || null,
            year: parsedYear,
            is_verified: false,
            sort_order: props.modelValue.length,
        },
    ];

    emit('update:modelValue', next);
    draftTitle.value = '';
    draftInstitution.value = '';
    draftYear.value = '';
}

function toggleVerified(index: number, checked: boolean | 'indeterminate'): void {
    const next = props.modelValue.map((item, idx) =>
        idx === index ? { ...item, is_verified: Boolean(checked) } : item,
    );
    emit('update:modelValue', next);
}

function moveItem(index: number, direction: -1 | 1): void {
    const targetIndex = index + direction;
    if (targetIndex < 0 || targetIndex >= props.modelValue.length) {
        return;
    }

    const next = [...props.modelValue];
    const [moved] = next.splice(index, 1);
    next.splice(targetIndex, 0, moved);

    emit(
        'update:modelValue',
        next.map((item, idx) => ({ ...item, sort_order: idx })),
    );
}

function removeItem(index: number): void {
    const next = props.modelValue
        .filter((_, idx) => idx !== index)
        .map((item, idx) => ({ ...item, sort_order: idx }));

    emit('update:modelValue', next);
}
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <!-- Barra para agregar un título -->
        <div class="titles-composer rounded-3 p-3 d-flex flex-column gap-2">
            <div class="row g-2">
                <div class="col-12 col-sm-6">
                    <Input
                        id="doctor-title-draft"
                        name="doctor_title_draft"
                        v-model="draftTitle"
                        placeholder="Ej. Médico Cirujano / Especialista"
                        class="titles-input"
                        @keydown.enter.prevent="addTitle"
                    />
                </div>
                <div class="col-12 col-sm-4">
                    <Input
                        id="doctor-institution-draft"
                        name="doctor_institution_draft"
                        v-model="draftInstitution"
                        placeholder="Institución (ej. UCV)"
                        class="titles-input"
                        @keydown.enter.prevent="addTitle"
                    />
                </div>
                <div class="col-12 col-sm-2">
                    <Input
                        id="doctor-year-draft"
                        name="doctor_year_draft"
                        v-model="draftYear"
                        type="number"
                        min="1950"
                        :max="currentYear + 1"
                        placeholder="Año"
                        class="titles-input clinic-tabular"
                        @keydown.enter.prevent="addTitle"
                    />
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <p class="clinic-text-xs text-body-secondary clinic-tabular mb-0">
                    <template v-if="modelValue.length > 0">
                        {{ verifiedCount }} de {{ modelValue.length }}
                        título(s) verificado(s)
                    </template>
                    <template v-else>
                        Agrega los títulos académicos y marca los verificados.
                    </template>
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="titles-btn"
                    @click="addTitle"
                >
                    <Plus :size="14" aria-hidden="true" />
                    Agregar título
                </Button>
            </div>

            <InputError :message="draftError ?? undefined" />
        </div>

        <!-- Lista de títulos agregados -->
        <ul
            v-if="modelValue.length > 0"
            class="list-unstyled d-flex flex-column gap-2 mb-0"
        >
            <li
                v-for="(item, index) in modelValue"
                :key="`${item.id ?? 'new'}-${index}`"
                class="titles-item rounded-3 px-3 py-2 d-flex align-items-start justify-content-between gap-3"
            >
                <label class="titles-check-label d-flex align-items-start gap-2 flex-grow-1 min-w-0 mb-0">
                    <Checkbox
                        class="mt-1"
                        :model-value="item.is_verified"
                        :aria-label="`Marcar título ${item.title} como verificado`"
                        @update:model-value="
                            (checked) => toggleVerified(index, checked)
                        "
                    />
                    <div class="min-w-0 flex-grow-1">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="clinic-text-sm fw-medium text-body">
                                {{ item.title }}
                            </span>
                            <span
                                v-if="item.is_verified"
                                class="titles-verified-badge"
                            >
                                <CheckCircle2 :size="12" aria-hidden="true" />
                                Verificado
                            </span>
                        </div>
                        <p
                            v-if="item.institution || item.year"
                            class="clinic-text-xs text-body-secondary clinic-tabular mb-0"
                        >
                            {{ item.institution ?? 'Institución no indicada' }}
                            <template v-if="item.year">
                                · {{ item.year }}
                            </template>
                        </p>
                    </div>
                </label>

                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="titles-icon-btn"
                        :disabled="index === 0"
                        aria-label="Subir título"
                        @click="moveItem(index, -1)"
                    >
                        <ArrowUp :size="14" aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="titles-icon-btn"
                        :disabled="index === modelValue.length - 1"
                        aria-label="Bajar título"
                        @click="moveItem(index, 1)"
                    >
                        <ArrowDown :size="14" aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="titles-icon-btn is-danger"
                        aria-label="Eliminar título"
                        @click="removeItem(index)"
                    >
                        <Trash :size="14" aria-hidden="true" />
                    </Button>
                </div>
            </li>
        </ul>

        <div
            v-else
            class="titles-empty rounded-3 py-4 px-3 d-flex align-items-center justify-content-center gap-2 clinic-text-xs text-body-secondary"
        >
            <Award :size="16" aria-hidden="true" />
            <span>Aún no se han agregado títulos profesionales.</span>
        </div>

        <InputError :message="error" />
    </div>
</template>

<style scoped>
.titles-composer {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

:deep(.titles-input),
.titles-btn {
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.titles-item {
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.titles-check-label {
    cursor: pointer;
}

.titles-verified-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.14rem 0.5rem;
    border-radius: 9999px;
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    font-size: 0.7rem;
    font-weight: 600;
}

.titles-icon-btn {
    width: 1.75rem;
    height: 1.75rem;
}

.titles-icon-btn.is-danger {
    color: var(--bs-danger-text-emphasis);
}

.titles-icon-btn.is-danger:hover {
    background-color: var(--bs-danger-bg-subtle);
}

.titles-empty {
    border: 1px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}
</style>
