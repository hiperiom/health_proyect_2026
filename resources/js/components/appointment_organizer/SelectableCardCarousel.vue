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
    'carousel-tint-0',
    'carousel-tint-1',
    'carousel-tint-2',
    'carousel-tint-3',
    'carousel-tint-4',
    'carousel-tint-5',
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
        return 'carousel-tint-neutral';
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
    <div class="d-flex flex-column gap-2">
        <!-- Header & Search Bar -->
        <div class="carousel-header">
            <div class="d-flex align-items-center gap-2">
                <Label :for="inputId" class="clinic-text-sm fw-semibold mb-0">
                    {{ label }}
                    <span v-if="required" class="text-danger">*</span>
                </Label>
                <span class="badge rounded-pill carousel-count-badge clinic-tabular">
                    <template v-if="searchQuery.trim() !== ''">
                        {{ filteredItems.length }} de {{ items.length }}
                    </template>
                    <template v-else>
                        {{ badgeText || `${items.length} disponibles` }}
                    </template>
                </span>
            </div>

            <div class="carousel-search-wrap">
                <Search
                    :size="14"
                    class="carousel-search-icon"
                    aria-hidden="true"
                />
                <Input
                    :id="inputId"
                    v-model="searchQuery"
                    type="text"
                    :placeholder="searchPlaceholder"
                    class="carousel-search-input"
                    :aria-label="searchPlaceholder"
                />
                <button
                    v-if="searchQuery !== ''"
                    type="button"
                    aria-label="Limpiar búsqueda"
                    class="carousel-clear-btn"
                    @click="clearSearch"
                >
                    <X :size="14" aria-hidden="true" />
                </button>
            </div>
        </div>

        <!-- Empty Search State -->
        <div v-if="filteredItems.length === 0" class="carousel-empty">
            <p class="clinic-text-xs text-body-secondary mb-0">
                {{ emptyMessage }}
            </p>
            <button
                v-if="searchQuery !== ''"
                type="button"
                class="carousel-empty-reset"
                @click="clearSearch"
            >
                Limpiar búsqueda
            </button>
        </div>

        <!-- Horizontal Carousel -->
        <div v-else class="position-relative">
            <!-- Left Arrow -->
            <button
                type="button"
                aria-label="Desplazar a la izquierda"
                :disabled="!canScrollLeft"
                class="carousel-nav-btn carousel-nav-prev"
                :class="{ 'is-visible': canScrollLeft }"
                @click="scrollByPage(-1)"
            >
                <ChevronLeft :size="16" aria-hidden="true" />
            </button>

            <!-- Scroll Track -->
            <div
                ref="trackRef"
                class="carousel-track"
                @scroll.passive="updateScrollMetrics"
            >
                <button
                    v-for="(item, idx) in filteredItems"
                    :key="item.value"
                    type="button"
                    role="radio"
                    :aria-checked="modelValue === item.value"
                    class="carousel-card"
                    :class="{ 'is-selected': modelValue === item.value }"
                    @click="selectItem(item.value)"
                >
                    <!-- Selected Check Badge -->
                    <span
                        v-if="modelValue === item.value"
                        class="carousel-check-badge"
                        aria-hidden="true"
                    >
                        <Check :size="12" />
                    </span>

                    <!-- Top Visual Header -->
                    <div
                        class="carousel-card-media"
                        :class="resolveTintClass(item, idx)"
                    >
                        <template v-if="item.isAvatar">
                            <img
                                v-if="item.imageUrl"
                                :src="item.imageUrl"
                                :alt="item.title"
                                class="carousel-avatar-img"
                            />
                            <span
                                v-else-if="item.initials"
                                class="carousel-avatar-initials"
                            >
                                {{ item.initials }}
                            </span>
                            <component
                                :is="item.icon"
                                v-else-if="item.icon"
                                :size="28"
                                aria-hidden="true"
                            />
                        </template>
                        <template v-else>
                            <img
                                v-if="item.imageUrl"
                                :src="item.imageUrl"
                                :alt="item.title"
                                class="carousel-thumb-img"
                            />
                            <component
                                :is="item.icon"
                                v-else-if="item.icon"
                                :size="28"
                                class="carousel-icon"
                                aria-hidden="true"
                            />
                        </template>
                    </div>

                    <!-- Bottom Title & Subtitle -->
                    <div class="carousel-card-body">
                        <p
                            class="carousel-card-title text-truncate mb-0"
                            :title="item.title"
                        >
                            {{ item.title }}
                        </p>
                        <p
                            class="carousel-card-subtitle text-truncate mb-0"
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
                class="carousel-nav-btn carousel-nav-next"
                :class="{ 'is-visible': canScrollRight }"
                @click="scrollByPage(1)"
            >
                <ChevronRight :size="16" aria-hidden="true" />
            </button>
        </div>

        <!-- Bottom Pagination Pills -->
        <div
            v-if="filteredItems.length > 0 && pageCount > 1"
            class="d-flex align-items-center justify-content-center gap-1 pt-1"
        >
            <button
                v-for="p in pageCount"
                :key="p"
                type="button"
                :aria-label="`Página ${p} de ${pageCount}`"
                class="carousel-dot-btn"
                :class="{ 'is-active': activePage === p - 1 }"
                @click="goToPage(p - 1)"
            />
        </div>
    </div>
</template>

<style scoped>
.carousel-header {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

@media (min-width: 576px) {
    .carousel-header {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.carousel-count-badge {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
    font-size: 0.7rem;
    font-weight: 500;
}

.carousel-search-wrap {
    position: relative;
    width: 100%;
}

@media (min-width: 576px) {
    .carousel-search-wrap {
        width: 16rem;
    }
}

.carousel-search-icon {
    position: absolute;
    top: 50%;
    left: 0.65rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
    z-index: 1;
}

:deep(.carousel-search-input) {
    height: 2.15rem;
    padding-left: 2rem;
    padding-right: 2rem;
    font-size: var(--clinic-text-xs);
}

.carousel-clear-btn {
    position: absolute;
    top: 50%;
    right: 0.45rem;
    transform: translateY(-50%);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.15rem;
    border: 0;
    border-radius: 0.25rem;
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition: color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.carousel-clear-btn:hover {
    color: var(--bs-body-color);
}

.carousel-clear-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 2px var(--bs-focus-ring-color);
}

.carousel-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 1.5rem 1rem;
    border: 1px dashed var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-tertiary-bg);
    text-align: center;
}

.carousel-empty-reset {
    border: 0;
    background-color: transparent;
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    padding: 0.15rem 0.4rem;
    border-radius: 0.25rem;
}

.carousel-empty-reset:hover {
    text-decoration: underline;
}

.carousel-empty-reset:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 2px var(--bs-focus-ring-color);
}

.carousel-track {
    display: flex;
    gap: 0.75rem;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scroll-behavior: smooth;
    padding: 0.35rem 0.25rem;
    scrollbar-width: none;
}

.carousel-track::-webkit-scrollbar {
    display: none;
}

.carousel-card {
    position: relative;
    display: flex;
    flex-direction: column;
    flex: 0 0 8.5rem;
    scroll-snap-align: start;
    overflow: hidden;
    padding: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    text-align: center;
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

@media (min-width: 576px) {
    .carousel-card {
        flex-basis: 8.875rem;
    }
}

.carousel-card:hover {
    border-color: var(--bs-primary-border-subtle);
}

.carousel-card:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.carousel-card:active {
    transform: scale(0.985);
}

.carousel-card.is-selected {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 2px rgba(var(--bs-primary-rgb), 0.22);
}

.carousel-check-badge {
    position: absolute;
    top: 0.35rem;
    right: 0.35rem;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.25rem;
    height: 1.25rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.carousel-card-media {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 4.25rem;
    padding: 0 0.75rem;
}

.carousel-tint-0 {
    background-color: rgba(var(--bs-danger-rgb), 0.12);
    color: var(--bs-danger-text-emphasis);
}

.carousel-tint-1 {
    background-color: rgba(var(--bs-warning-rgb), 0.15);
    color: var(--bs-warning-text-emphasis);
}

.carousel-tint-2 {
    background-color: rgba(var(--bs-info-rgb), 0.14);
    color: var(--bs-info-text-emphasis);
}

.carousel-tint-3 {
    background-color: rgba(var(--bs-primary-rgb), 0.13);
    color: var(--bs-primary-text-emphasis);
}

.carousel-tint-4 {
    background-color: rgba(var(--bs-success-rgb), 0.14);
    color: var(--bs-success-text-emphasis);
}

.carousel-tint-5 {
    background-color: rgba(var(--bs-secondary-rgb), 0.14);
    color: var(--bs-body-color);
}

.carousel-tint-neutral {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
}

.carousel-avatar-img,
.carousel-avatar-initials {
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    object-fit: cover;
    background-color: var(--clinic-surface, var(--bs-body-bg));
    border: 2px solid var(--clinic-surface, var(--bs-body-bg));
}

.carousel-avatar-initials {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    color: var(--bs-primary-text-emphasis);
}

.carousel-thumb-img {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: var(--bs-border-radius);
    object-fit: cover;
}

.carousel-icon {
    transition: transform var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.carousel-card:hover .carousel-icon {
    transform: scale(1.06);
}

.carousel-card-body {
    display: flex;
    flex-direction: column;
    justify-content: center;
    flex: 1 1 auto;
    padding: 0.55rem 0.6rem;
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.carousel-card-title {
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--bs-body-color);
}

.carousel-card-subtitle {
    margin-top: 0.12rem;
    font-size: 0.7rem;
    color: var(--bs-secondary-color);
}

.carousel-nav-btn {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 3;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    padding: 0;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-overlay-bg, var(--bs-body-bg));
    color: var(--bs-body-color);
    box-shadow: var(--clinic-shadow-overlay, 0 4px 12px rgba(var(--bs-dark-rgb), 0.12));
    opacity: 0;
    pointer-events: none;
    cursor: pointer;
    transition:
        opacity var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.carousel-nav-btn.is-visible {
    opacity: 1;
    pointer-events: auto;
}

.carousel-nav-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.carousel-nav-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.carousel-nav-prev {
    left: -0.5rem;
}

.carousel-nav-next {
    right: -0.5rem;
}

.carousel-dot-btn {
    width: 0.45rem;
    height: 0.375rem;
    padding: 0;
    border: 0;
    border-radius: 9999px;
    background-color: rgba(var(--bs-secondary-rgb), 0.35);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        width var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.carousel-dot-btn:hover {
    background-color: rgba(var(--bs-secondary-rgb), 0.6);
}

.carousel-dot-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 2px var(--bs-focus-ring-color);
}

.carousel-dot-btn.is-active {
    width: 1.25rem;
    background-color: var(--bs-primary);
}

@media (prefers-reduced-motion: reduce) {
    .carousel-track {
        scroll-behavior: auto;
    }

    .carousel-clear-btn,
    .carousel-card,
    .carousel-icon,
    .carousel-nav-btn,
    .carousel-dot-btn {
        transition: none;
    }

    .carousel-card:active,
    .carousel-card:hover .carousel-icon {
        transform: none;
    }
}
</style>
