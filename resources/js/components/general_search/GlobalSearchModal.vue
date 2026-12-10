<script setup lang="ts">
import { Search, SlidersHorizontal, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { GENERAL_SEARCH_AREAS } from '@/data/generalSearchMock';
import type { GeneralSearchRecord } from '@/types/general_search';

const props = defineProps<{
    open: boolean;
    records: GeneralSearchRecord[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    'apply-query': [payload: { query: string; area: string }];
    'select-record': [record: GeneralSearchRecord];
}>();

const modalTab = ref<'simple' | 'advanced'>('simple');
const query = ref('');
const selectedArea = ref('all');

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            modalTab.value = 'simple';
        }
    },
);

const previewResults = computed(() => {
    const q = query.value.trim().toLowerCase();
    return props.records
        .filter((record) => {
            if (
                modalTab.value === 'advanced' &&
                selectedArea.value !== 'all' &&
                record.area !== selectedArea.value
            ) {
                return false;
            }
            if (!q) {
                return true;
            }
            return (
                record.title.toLowerCase().includes(q) ||
                record.subtitle.toLowerCase().includes(q) ||
                record.document.toLowerCase().includes(q) ||
                record.area.toLowerCase().includes(q) ||
                record.metaValue.toLowerCase().includes(q)
            );
        })
        .slice(0, 4);
});

function handleApply(): void {
    emit('apply-query', {
        query: query.value.trim(),
        area: modalTab.value === 'advanced' ? selectedArea.value : 'all',
    });
    emit('update:open', false);
}

function handlePickRecord(record: GeneralSearchRecord): void {
    emit('select-record', record);
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[600px]">
            <DialogHeader class="border-b border-border pb-4">
                <DialogTitle class="text-base font-bold text-foreground">
                    Búsqueda Global
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    Localiza pacientes, exámenes, doctores o citas en todo el
                    sistema médico.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4 py-1">
                <!-- Pestañas Simple / Avanzada dentro del Modal -->
                <div class="flex border-b border-border">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 border-b-2 px-4 py-2.5 text-xs font-semibold transition-colors"
                        :class="
                            modalTab === 'simple'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        "
                        @click="modalTab = 'simple'"
                    >
                        <Search class="h-3.5 w-3.5" />
                        Simple
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 border-b-2 px-4 py-2.5 text-xs font-semibold transition-colors"
                        :class="
                            modalTab === 'advanced'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        "
                        @click="modalTab = 'advanced'"
                    >
                        <SlidersHorizontal class="h-3.5 w-3.5" />
                        Avanzada
                    </button>
                </div>

                <!-- Input principal -->
                <div class="space-y-3">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 z-10 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="global-search-modal-input"
                            name="global_search_query"
                            v-model="query"
                            type="text"
                            placeholder="Escribe el nombre del paciente, cédula o estudio..."
                            aria-label="Término de búsqueda global"
                            class="h-10 pr-9 pl-9 text-sm"
                            @keydown.enter.prevent="handleApply"
                        />
                        <button
                            v-if="query"
                            type="button"
                            class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                            aria-label="Limpiar búsqueda"
                            @click="query = ''"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div v-if="modalTab === 'advanced'" class="space-y-1.5">
                        <label
                            for="modal-area"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Área / Servicio
                        </label>
                        <Select v-model="selectedArea">
                            <SelectTrigger id="modal-area" class="w-full text-xs">
                                <SelectValue placeholder="Todas las áreas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todas las áreas
                                </SelectItem>
                                <SelectItem
                                    v-for="area in GENERAL_SEARCH_AREAS"
                                    :key="area"
                                    :value="area"
                                >
                                    {{ area }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <!-- Coincidencias rápidas -->
                <div class="space-y-2">
                    <div
                        class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Coincidencias rápidas ({{ previewResults.length }})
                    </div>

                    <div
                        v-if="previewResults.length === 0"
                        class="rounded-xl border border-dashed border-border py-6 text-center text-xs text-muted-foreground"
                    >
                        Sin coincidencias instantáneas para tu búsqueda.
                    </div>

                    <div v-else class="space-y-1.5">
                        <button
                            v-for="item in previewResults"
                            :key="item.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-3 rounded-xl border border-border bg-background/70 px-3.5 py-2.5 text-left transition-colors hover:border-primary/40 hover:bg-primary/5"
                            @click="handlePickRecord(item)"
                        >
                            <div class="min-w-0">
                                <div class="truncate text-xs font-bold text-foreground">
                                    {{ item.title }}
                                </div>
                                <div
                                    class="truncate text-[11px] text-muted-foreground"
                                >
                                    {{ item.subtitle }}
                                </div>
                            </div>
                            <span
                                class="shrink-0 rounded-full bg-primary/12 px-2.5 py-0.5 text-[10px] font-semibold text-primary"
                            >
                                {{ item.metaValue }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <DialogFooter class="border-t border-border pt-4">
                <DialogClose as-child>
                    <Button type="button" variant="outline" size="sm">
                        Cancelar
                    </Button>
                </DialogClose>
                <Button
                    type="button"
                    size="sm"
                    class="gap-1.5"
                    @click="handleApply"
                >
                    <Search class="h-3.5 w-3.5" />
                    Realizar Búsqueda
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
