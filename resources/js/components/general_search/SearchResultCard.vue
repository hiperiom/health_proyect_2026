<script setup lang="ts">
import {
    Calendar,
    FlaskConical,
    Stethoscope,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import type {
    GeneralSearchBadgeVariant,
    GeneralSearchRecord,
} from '@/types/general_search';

defineProps<{
    record: GeneralSearchRecord;
}>();

const emit = defineEmits<{
    select: [record: GeneralSearchRecord];
}>();

const CATEGORY_ICON: Record<GeneralSearchRecord['category'], Component> = {
    patient: Users,
    exam: FlaskConical,
    doctor: Stethoscope,
    appointment: Calendar,
};

function iconContainerClass(category: GeneralSearchRecord['category']): string {
    switch (category) {
        case 'patient':
            return 'bg-primary/10 text-primary';
        case 'exam':
            return 'bg-violet-500/12 text-violet-700 dark:text-violet-300';
        case 'doctor':
            return 'bg-sky-500/12 text-sky-700 dark:text-sky-300';
        case 'appointment':
            return 'bg-amber-500/12 text-amber-700 dark:text-amber-300';
    }
}

function badgeVariantClass(
    variant: GeneralSearchBadgeVariant,
    category: GeneralSearchRecord['category'],
): string {
    if (variant === 'primary') {
        return 'bg-primary/10 text-primary';
    }
    if (variant === 'purple') {
        return iconContainerClass(category);
    }
    return 'bg-muted text-muted-foreground';
}
</script>

<template>
    <button
        type="button"
        class="app-surface-card group flex w-full flex-col gap-3 px-5 py-4 text-left transition-colors hover:border-primary/40 hover:bg-primary/[0.02] active:scale-[0.995] sm:flex-row sm:items-center sm:gap-4"
        @click="emit('select', record)"
    >
        <div
            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg"
            :class="iconContainerClass(record.category)"
        >
            <component :is="CATEGORY_ICON[record.category]" class="h-5 w-5" />
        </div>

        <div class="min-w-0 flex-1">
            <div class="truncate text-sm font-semibold text-foreground">
                {{ record.title }}
            </div>
            <div class="mt-0.5 truncate text-xs text-muted-foreground">
                {{ record.subtitle }}
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <span
                    v-for="(tag, idx) in record.tags"
                    :key="`${record.id}-tag-${idx}`"
                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-medium"
                    :class="badgeVariantClass(tag.variant, record.category)"
                >
                    {{ tag.label }}
                </span>
            </div>
        </div>

        <div
            class="flex shrink-0 items-baseline justify-between border-t border-border/60 pt-2 sm:block sm:min-w-[116px] sm:border-t-0 sm:pt-0 sm:text-right"
        >
            <div class="text-xs font-bold text-foreground tabular-nums">
                {{ record.metaValue }}
            </div>
            <div class="mt-0.5 text-[10px] font-medium text-muted-foreground">
                {{ record.metaLabel }}
            </div>
        </div>
    </button>
</template>
