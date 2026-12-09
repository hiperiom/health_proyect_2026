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
    <div class="space-y-3">
        <!-- Barra para agregar un título al todolist -->
        <div class="space-y-2 rounded-lg border border-border bg-muted/25 p-3">
            <div class="grid gap-2 sm:grid-cols-12">
                <div class="sm:col-span-6">
                    <Input
                        id="doctor-title-draft"
                        name="doctor_title_draft"
                        v-model="draftTitle"
                        placeholder="Ej. Médico Cirujano / Especialista en Cardiología"
                        class="bg-card"
                        @keydown.enter.prevent="addTitle"
                    />
                </div>
                <div class="sm:col-span-4">
                    <Input
                        id="doctor-institution-draft"
                        name="doctor_institution_draft"
                        v-model="draftInstitution"
                        placeholder="Institución (ej. UCV)"
                        class="bg-card"
                        @keydown.enter.prevent="addTitle"
                    />
                </div>
                <div class="sm:col-span-2">
                    <Input
                        id="doctor-year-draft"
                        name="doctor_year_draft"
                        v-model="draftYear"
                        type="number"
                        min="1950"
                        :max="currentYear + 1"
                        placeholder="Año"
                        class="bg-card tabular-nums"
                        @keydown.enter.prevent="addTitle"
                    />
                </div>
            </div>

            <div class="flex items-center justify-between gap-2">
                <p class="text-xs text-muted-foreground tabular-nums">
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
                    class="bg-card"
                    @click="addTitle"
                >
                    <Plus class="size-3.5" />
                    Agregar título
                </Button>
            </div>

            <InputError :message="draftError ?? undefined" />
        </div>

        <!-- Lista de títulos agregados -->
        <ul v-if="modelValue.length > 0" class="space-y-2">
            <li
                v-for="(item, index) in modelValue"
                :key="`${item.id ?? 'new'}-${index}`"
                class="flex items-start justify-between gap-3 rounded-lg border border-border bg-card px-3 py-2.5"
            >
                <label class="flex min-w-0 flex-1 cursor-pointer items-start gap-2.5">
                    <Checkbox
                        class="mt-0.5"
                        :model-value="item.is_verified"
                        :aria-label="`Marcar título ${item.title} como verificado`"
                        @update:model-value="
                            (checked) => toggleVerified(index, checked)
                        "
                    />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-sm font-medium text-foreground">
                                {{ item.title }}
                            </span>
                            <span
                                v-if="item.is_verified"
                                class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                            >
                                <CheckCircle2 class="size-3" />
                                Verificado
                            </span>
                        </div>
                        <p
                            v-if="item.institution || item.year"
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            {{ item.institution ?? 'Institución no indicada' }}
                            <template v-if="item.year">
                                · {{ item.year }}
                            </template>
                        </p>
                    </div>
                </label>

                <div class="flex shrink-0 items-center gap-0.5">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :disabled="index === 0"
                        aria-label="Subir título"
                        @click="moveItem(index, -1)"
                    >
                        <ArrowUp class="size-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :disabled="index === modelValue.length - 1"
                        aria-label="Bajar título"
                        @click="moveItem(index, 1)"
                    >
                        <ArrowDown class="size-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7 text-destructive hover:text-destructive"
                        aria-label="Eliminar título"
                        @click="removeItem(index)"
                    >
                        <Trash class="size-3.5" />
                    </Button>
                </div>
            </li>
        </ul>

        <div
            v-else
            class="flex items-center justify-center gap-2 rounded-lg border border-dashed border-border py-5 text-xs text-muted-foreground"
        >
            <Award class="size-4" />
            <span>Aún no se han agregado títulos profesionales.</span>
        </div>

        <InputError :message="error" />
    </div>
</template>
