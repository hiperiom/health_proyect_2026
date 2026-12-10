<script setup lang="ts">
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Search,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type CarouselCardItem = {
    value: string;
    title: string;
    subtitle: string;
    searchText?: string;
    imageUrl?: string | null;
    initials?: string;
    icon?: Component;
    tintIndex?: number;
    isAvatar?: boolean;
    isNeutral?: boolean;
};

const props = withDefaults(
    defineProps<{
        modelValue: string;
        items: CarouselCardItem[];
        label: string;
        required?: boolean;
        searchPlaceholder?: string;
        emptyMessage?: string;
        inputId: string;
        badgeText?: string;
    }>(),
    {
        required: false,
        searchPlaceholder: 'Buscar...',
        emptyMessage: 'No se encontraron resultados con ese filtro.',
        badgeText: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const TINT_CLASSES = [
    'bg-rose-500/10 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
    'bg-amber-500/12 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    'bg-sky-500/10 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    'bg-purple-500/10 text-purple-700 dark:bg-purple-500/15 dark:text-purple-300',
    'bg-emerald-500/10 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    'bg-indigo-500/10 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300',
];

const searchQuery = ref('');
const trackRef = ref<HTMLElement | null>(null);
const canScrollLeft = ref(false);
const canScrollRight = ref(false);
const pageCount = ref(1);
const activePage = ref(0);

let resizeObserver: ResizeObserver | null = null;

function normalizeText(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

const filteredItems = computed<CarouselCardItem[]>(() => {
    const q = normalizeText(searchQuery.value);
    if (q === '') {
        return props.items;
    }

    return props.items.filter((item) => {
        const haystack = normalizeText(
            `${item.title} ${item.subtitle} ${item.searchText ?? ''}`,
        );

        return haystack.includes(q);
    });
});

function resolveTintClass(item: CarouselCardItem, idx: number): string {
    if (item.isNeutral) {
        return 'bg-muted/60 text-muted-foreground';
    }

    const colorIdx = (item.tintIndex ?? idx) % TINT_CLASSES.length;

    return TINT_CLASSES[colorIdx];
}

function updateScrollMetrics(): void {
    const el = trackRef.value;
    if (!el) {
        canScrollLeft.value = false;
        canScrollRight.value = false;
        pageCount.value = 1;
        activePage.value = 0;

        return;
    }

    const maxScroll = Math.max(0, el.scrollWidth - el.clientWidth);
    canScrollLeft.value = el.scrollLeft > 4;
    canScrollRight.value = maxScroll - el.scrollLeft > 4;

    if (el.clientWidth <= 0 || maxScroll <= 4) {
        pageCount.value = 1;
        activePage.value = 0;

        return;
    }

    const pages = Math.max(1, Math.ceil(el.scrollWidth / el.clientWidth));
    pageCount.value = pages;

    const progress = el.scrollLeft / maxScroll;
    activePage.value = Math.min(
        pages - 1,
        Math.max(0, Math.round(progress * (pages - 1))),
    );
}

function scrollByPage(direction: -1 | 1): void {
    const el = trackRef.value;
    if (!el) {
        return;
    }

    const distance = Math.max(220, el.clientWidth * 0.82);
    el.scrollBy({
        left: direction * distance,
        behavior: 'smooth',
    });
}

function goToPage(pageIdx: number): void {
    const el = trackRef.value;
    if (!el || pageCount.value <= 1) {
        return;
    }

    const maxScroll = Math.max(0, el.scrollWidth - el.clientWidth);
    const targetLeft = (pageIdx / (pageCount.value - 1)) * maxScroll;
    el.scrollTo({
        left: targetLeft,
        behavior: 'smooth',
    });
}

function selectItem(value: string): void {
    emit('update:modelValue', value);
}

function clearSearch(): void {
    searchQuery.value = '';
}

watch(
    () => [filteredItems.value.length, props.items.length],
    async () => {
        await nextTick();
        if (trackRef.value) {
            trackRef.value.scrollTo({ left: 0 });
        }
        updateScrollMetrics();
    },
);

onMounted(() => {
    updateScrollMetrics();
    if (trackRef.value && typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(() => {
            updateScrollMetrics();
        });
        resizeObserver.observe(trackRef.value);
    }
});

onBeforeUnmount(() => {
    if (resizeObserver) {
        resizeObserver.disconnect();
        resizeObserver = null;
    }
});
</script>

<template>
    <div class="space-y-2.5">
        <!-- Header & Search Bar -->
        <div
            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-2">
                <Label :for="inputId" class="text-sm font-semibold">
                    {{ label }}
                    <span v-if="required" class="text-destructive">*</span>
                </Label>
                <span
                    class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground tabular-nums"
                >
                    <template v-if="searchQuery.trim() !== ''">
                        {{ filteredItems.length }} de {{ items.length }}
                    </template>
                    <template v-else>
                        {{ badgeText || `${items.length} disponibles` }}
                    </template>
                </span>
            </div>

            <div class="relative w-full sm:w-64">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    :id="inputId"
                    v-model="searchQuery"
                    type="text"
                    :placeholder="searchPlaceholder"
                    class="h-8 pr-8 pl-8 text-xs"
                    :aria-label="searchPlaceholder"
                />
                <button
                    v-if="searchQuery !== ''"
                    type="button"
                    aria-label="Limpiar búsqueda"
                    class="absolute top-1/2 right-2 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                    @click="clearSearch"
                >
                    <X class="size-3.5" />
                </button>
            </div>
        </div>

        <!-- Empty Search State -->
        <div
            v-if="filteredItems.length === 0"
            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border bg-muted/20 px-4 py-6 text-center"
        >
            <p class="text-xs text-muted-foreground">{{ emptyMessage }}</p>
            <button
                v-if="searchQuery !== ''"
                type="button"
                class="text-xs font-medium text-primary hover:underline"
                @click="clearSearch"
            >
                Limpiar búsqueda
            </button>
        </div>

        <!-- Horizontal Carousel -->
        <div v-else class="relative">
            <!-- Left Arrow -->
            <button
                type="button"
                aria-label="Desplazar a la izquierda"
                :disabled="!canScrollLeft"
                class="absolute top-1/2 -left-2 z-10 flex size-8 -translate-y-1/2 items-center justify-center rounded-full border border-border bg-card text-foreground shadow-md transition-opacity"
                :class="
                    canScrollLeft
                        ? 'opacity-100 hover:border-primary/50 hover:text-primary'
                        : 'pointer-events-none opacity-0'
                "
                @click="scrollByPage(-1)"
            >
                <ChevronLeft class="size-4" />
            </button>

            <!-- Scroll Track -->
            <div
                ref="trackRef"
                class="flex snap-x snap-mandatory gap-3 overflow-x-auto px-1 py-1.5 scroll-smooth [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                @scroll.passive="updateScrollMetrics"
            >
                <button
                    v-for="(item, idx) in filteredItems"
                    :key="item.value"
                    type="button"
                    role="radio"
                    :aria-checked="modelValue === item.value"
                    class="group relative flex w-[134px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border bg-card text-center transition-colors focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none sm:w-[142px]"
                    :class="
                        modelValue === item.value
                            ? 'border-primary shadow-sm ring-2 ring-primary/20'
                            : 'border-border hover:border-primary/45'
                    "
                    @click="selectItem(item.value)"
                >
                    <!-- Selected Check Badge -->
                    <span
                        v-if="modelValue === item.value"
                        class="absolute top-1.5 right-1.5 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs"
                    >
                        <Check class="size-3 stroke-[2.5]" />
                    </span>

                    <!-- Top Pastel Visual Header -->
                    <div
                        class="flex h-[68px] w-full items-center justify-center px-3"
                        :class="resolveTintClass(item, idx)"
                    >
                        <template v-if="item.isAvatar">
                            <img
                                v-if="item.imageUrl"
                                :src="item.imageUrl"
                                :alt="item.title"
                                class="size-12 rounded-full bg-card object-cover shadow-xs ring-2 ring-card"
                            />
                            <span
                                v-else-if="item.initials"
                                class="flex size-12 items-center justify-center rounded-full bg-card text-xs font-bold text-primary shadow-xs ring-2 ring-card"
                            >
                                {{ item.initials }}
                            </span>
                            <component
                                :is="item.icon"
                                v-else-if="item.icon"
                                class="size-7 stroke-[1.75]"
                            />
                        </template>
                        <template v-else>
                            <img
                                v-if="item.imageUrl"
                                :src="item.imageUrl"
                                :alt="item.title"
                                class="size-11 rounded-lg object-cover shadow-xs"
                            />
                            <component
                                :is="item.icon"
                                v-else-if="item.icon"
                                class="size-7 stroke-[1.6] transition-transform group-hover:scale-105"
                            />
                        </template>
                    </div>

                    <!-- Bottom Title & Subtitle -->
                    <div
                        class="flex flex-1 flex-col justify-center bg-card px-2.5 py-2.5"
                    >
                        <p
                            class="truncate text-xs font-semibold text-foreground"
                            :title="item.title"
                        >
                            {{ item.title }}
                        </p>
                        <p
                            class="mt-0.5 truncate text-[11px] text-muted-foreground"
                            :title="item.subtitle"
                        >
                            {{ item.subtitle }}
                        </p>
                    </div>
                </button>
            </div>

            <!-- Right Arrow -->
            <button
                type="button"
                aria-label="Desplazar a la derecha"
                :disabled="!canScrollRight"
                class="absolute top-1/2 -right-2 z-10 flex size-8 -translate-y-1/2 items-center justify-center rounded-full border border-border bg-card text-foreground shadow-md transition-opacity"
                :class="
                    canScrollRight
                        ? 'opacity-100 hover:border-primary/50 hover:text-primary'
                        : 'pointer-events-none opacity-0'
                "
                @click="scrollByPage(1)"
            >
                <ChevronRight class="size-4" />
            </button>
        </div>

        <!-- Bottom Pagination Pills -->
        <div
            v-if="filteredItems.length > 0 && pageCount > 1"
            class="flex items-center justify-center gap-1.5 pt-0.5"
        >
            <button
                v-for="p in pageCount"
                :key="p"
                type="button"
                :aria-label="`Página ${p} de ${pageCount}`"
                class="h-1.5 rounded-full transition-colors"
                :class="
                    activePage === p - 1
                        ? 'w-5 bg-primary'
                        : 'w-1.5 bg-muted-foreground/30 hover:bg-muted-foreground/50'
                "
                @click="goToPage(p - 1)"
            />
        </div>
    </div>
</template>
