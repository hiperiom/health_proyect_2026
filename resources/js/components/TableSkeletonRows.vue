<script setup lang="ts">
import { computed } from 'vue';
import { Skeleton } from '@/components/ui/skeleton';

export type TableSkeletonVariant =
    | 'text'
    | 'two-line'
    | 'avatar'
    | 'icon-text'
    | 'media'
    | 'badge'
    | 'badges'
    | 'progress'
    | 'switch'
    | 'switch-label'
    | 'actions';

export type TableSkeletonColumn = {
    variant?: TableSkeletonVariant;
    widthClass?: string;
    align?: 'left' | 'right';
};

const props = withDefaults(
    defineProps<{
        columns: TableSkeletonColumn[];
        rows?: number;
        label?: string;
    }>(),
    {
        rows: 6,
        label: 'Cargando registros...',
    },
);

const TEXT_WIDTHS = ['w-3/4', 'w-2/3', 'w-4/5', 'w-3/5', 'w-5/6'];
const SUBTEXT_WIDTHS = ['w-1/2', 'w-2/5', 'w-3/5', 'w-1/2', 'w-2/5'];

const normalizedRows = computed<number>(() => {
    const requested = props.rows ?? 6;

    if (requested <= 0) {
        return 6;
    }

    return Math.min(Math.max(requested, 4), 10);
});

function primaryWidth(
    col: TableSkeletonColumn,
    rowIndex: number,
    colIndex: number,
): string {
    if (col.widthClass) {
        return col.widthClass;
    }

    return TEXT_WIDTHS[(rowIndex - 1 + colIndex) % TEXT_WIDTHS.length];
}

function secondaryWidth(rowIndex: number, colIndex: number): string {
    return SUBTEXT_WIDTHS[(rowIndex - 1 + colIndex) % SUBTEXT_WIDTHS.length];
}
</script>

<template>
    <tbody
        class="crud-table-body"
        role="status"
        aria-live="polite"
        :aria-label="label"
    >
        <tr class="sr-only">
            <td :colspan="columns.length">{{ label }}</td>
        </tr>
        <tr
            v-for="rowIndex in normalizedRows"
            :key="rowIndex"
            aria-hidden="true"
        >
            <td
                v-for="(col, colIndex) in columns"
                :key="colIndex"
                class="crud-table-cell"
                :class="{ 'text-right': col.align === 'right' }"
            >
                <Skeleton
                    v-if="col.variant === 'avatar'"
                    class="size-9 rounded-full"
                />

                <div
                    v-else-if="col.variant === 'icon-text'"
                    class="flex items-center gap-2.5"
                >
                    <Skeleton class="size-8 shrink-0 rounded-lg" />
                    <Skeleton
                        class="h-4"
                        :class="primaryWidth(col, rowIndex, colIndex)"
                    />
                </div>

                <div
                    v-else-if="col.variant === 'media'"
                    class="flex items-center gap-3"
                >
                    <Skeleton class="size-10 shrink-0 rounded-lg" />
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <Skeleton
                            class="h-4"
                            :class="primaryWidth(col, rowIndex, colIndex)"
                        />
                        <Skeleton
                            class="h-3"
                            :class="secondaryWidth(rowIndex, colIndex)"
                        />
                    </div>
                </div>

                <div
                    v-else-if="col.variant === 'two-line'"
                    class="space-y-1.5"
                >
                    <Skeleton
                        class="h-4"
                        :class="primaryWidth(col, rowIndex, colIndex)"
                    />
                    <Skeleton
                        class="h-3"
                        :class="secondaryWidth(rowIndex, colIndex)"
                    />
                </div>

                <Skeleton
                    v-else-if="col.variant === 'badge'"
                    class="h-5 rounded-full"
                    :class="col.widthClass ?? 'w-20'"
                />

                <div
                    v-else-if="col.variant === 'badges'"
                    class="flex flex-wrap items-center gap-1.5"
                >
                    <Skeleton class="h-5 w-20 rounded-full" />
                    <Skeleton
                        v-if="rowIndex % 2 === 1"
                        class="h-5 w-16 rounded-full"
                    />
                </div>

                <div
                    v-else-if="col.variant === 'progress'"
                    class="flex items-center gap-2"
                >
                    <Skeleton class="h-2 w-24 rounded-full" />
                    <Skeleton class="h-3 w-8" />
                </div>

                <Skeleton
                    v-else-if="col.variant === 'switch'"
                    class="h-5 w-9 rounded-full"
                />

                <div
                    v-else-if="col.variant === 'switch-label'"
                    class="flex items-center gap-2"
                >
                    <Skeleton class="h-5 w-9 rounded-full" />
                    <Skeleton class="h-3.5 w-12" />
                </div>

                <div
                    v-else-if="col.variant === 'actions'"
                    class="flex items-center justify-end"
                >
                    <Skeleton class="size-8 rounded-md" />
                </div>

                <Skeleton
                    v-else
                    class="h-4"
                    :class="[
                        primaryWidth(col, rowIndex, colIndex),
                        col.align === 'right' ? 'ml-auto' : '',
                    ]"
                />
            </td>
        </tr>
    </tbody>
</template>
