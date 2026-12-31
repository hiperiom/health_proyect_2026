<script setup lang="ts">
import { SlidersHorizontal } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        activeCount?: number;
        triggerLabel?: string;
        showReset?: boolean;
    }>(),
    {
        title: 'Filtros',
        description: 'Ajusta los criterios para refinar el listado.',
        activeCount: 0,
        triggerLabel: 'Filtros',
        showReset: true,
    },
);

const emit = defineEmits<{
    reset: [];
}>();

const open = ref(false);

function handleReset(): void {
    emit('reset');
}
</script>

<template>
    <div class="d-inline-flex d-md-none">
        <button
            type="button"
            class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 clinic-mobile-filter-trigger"
            :class="{ 'border-primary text-primary': activeCount > 0 }"
            :aria-label="
                activeCount > 0
                    ? `${triggerLabel} (${activeCount} activos)`
                    : triggerLabel
            "
            @click="open = true"
        >
            <SlidersHorizontal :size="15" aria-hidden="true" />
            <span>{{ triggerLabel }}</span>
            <span
                v-if="activeCount > 0"
                class="clinic-mobile-filter-badge clinic-tabular"
            >
                {{ activeCount }}
            </span>
        </button>

        <Sheet v-model:open="open">
            <SheetContent
                side="right"
                class="d-flex flex-column p-0 overflow-hidden"
            >
                <SheetHeader class="px-3 pt-2 pb-3 border-bottom">
                    <SheetTitle>{{ title }}</SheetTitle>
                    <SheetDescription>{{ description }}</SheetDescription>
                </SheetHeader>

                <div
                    class="clinic-mobile-filter-sheet-body flex-grow-1 px-3 py-3 d-flex flex-column gap-3"
                >
                    <slot />
                </div>

                <SheetFooter class="crud-sheet-footer px-3 py-3">
                    <Button
                        v-if="showReset && activeCount > 0"
                        type="button"
                        variant="outline"
                        @click="handleReset"
                    >
                        Limpiar
                    </Button>
                    <Button type="button" @click="open = false">
                        Aplicar
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    </div>
</template>
