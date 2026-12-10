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
            return 'bg-primary/12 text-primary';
        case 'exam':
            return 'bg-violet-500/15 text-violet-600 dark:text-violet-400';
        case 'doctor':
            return 'bg-sky-500/15 text-sky-600 dark:text-sky-400';
        case 'appointment':
            return 'bg-amber-500/15 text-amber-600 dark:text-amber-400';
    }
}

function badgeVariantClass(variant: GeneralSearchBadgeVariant): string {
    switch (variant) {
        case 'primary':
            return 'bg-primary/12 text-primary';
        case 'purple':
            return 'bg-violet-500/15 text-violet-700 dark:text-violet-300';
        case 'neutral':
            return 'bg-muted text-muted-foreground';
    }
}
</script>

<template>
    <button
        type="button"
        class="group flex w-full flex-col gap-3 rounded-2xl border border-border bg-card px-5 py-4 text-left shadow-xs transition-colors hover:border-primary/40 hover:bg-primary/[0.02] hover:shadow-md sm:flex-row sm:items-center sm:gap-4"
        @click="emit('select', record)"
    >
        <div
            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl transition-transform group-hover:scale-105"
            :class="iconContainerClass(record.category)"
        >
            <component :is="CATEGORY_ICON[record.category]" class="h-6 w-6" />
        </div>

        <div class="min-w-0 flex-1">
            <div class="truncate text-sm font-bold text-foreground">
                {{ record.title }}
            </div>
            <div class="mt-0.5 truncate text-xs text-muted-foreground">
                {{ record.subtitle }}
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <span
                    v-for="(tag, idx) in record.tags"
                    :key="`${record.id}-tag-${idx}`"
                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                    :class="badgeVariantClass(tag.variant)"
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
