<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps<{
    label: string;
}>();

const scrollContainerRef = ref<HTMLDivElement | null>(null);
const canScrollLeft = ref(false);
const canScrollRight = ref(false);
const totalPages = ref(1);
const currentPage = ref(0);
const isDragging = ref(false);

let dragStartX = 0;
let dragStartScrollLeft = 0;
let resizeObserver: ResizeObserver | null = null;
let mutationObserver: MutationObserver | null = null;

function updateScrollMetrics(): void {
    const el = scrollContainerRef.value;
    if (!el) {
        return;
    }

    const { scrollLeft, scrollWidth, clientWidth } = el;
    canScrollLeft.value = scrollLeft > 4;
    canScrollRight.value = scrollLeft + clientWidth < scrollWidth - 4;

    const maxScroll = Math.max(scrollWidth - clientWidth, 0);
    if (maxScroll <= 4 || clientWidth <= 0) {
        totalPages.value = 1;
        currentPage.value = 0;
        return;
    }

    const pages = Math.max(1, Math.ceil(scrollWidth / Math.max(clientWidth * 0.85, 1)));
    totalPages.value = Math.min(pages, 6);
    const progress = scrollLeft / maxScroll;
    currentPage.value = Math.min(
        totalPages.value - 1,
        Math.round(progress * (totalPages.value - 1)),
    );
}

function scrollByDirection(direction: -1 | 1): void {
    const el = scrollContainerRef.value;
    if (!el) {
        return;
    }

    el.scrollBy({
        left: direction * Math.max(el.clientWidth * 0.72, 220),
        behavior: 'smooth',
    });
}

function scrollToPage(pageIndex: number): void {
    const el = scrollContainerRef.value;
    if (!el || totalPages.value <= 1) {
        return;
    }

    const maxScroll = Math.max(el.scrollWidth - el.clientWidth, 0);
    const targetLeft = (pageIndex / (totalPages.value - 1)) * maxScroll;
    el.scrollTo({ left: targetLeft, behavior: 'smooth' });
}

function onMouseDown(event: MouseEvent): void {
    const el = scrollContainerRef.value;
    if (!el) {
        return;
    }

    isDragging.value = true;
    dragStartX = event.pageX - el.offsetLeft;
    dragStartScrollLeft = el.scrollLeft;
}

function onMouseMove(event: MouseEvent): void {
    if (!isDragging.value || !scrollContainerRef.value) {
        return;
    }

    const el = scrollContainerRef.value;
    const x = event.pageX - el.offsetLeft;
    el.scrollLeft = dragStartScrollLeft - (x - dragStartX) * 1.4;
}

function stopDragging(): void {
    isDragging.value = false;
}

onMounted(() => {
    updateScrollMetrics();

    if (scrollContainerRef.value && typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(() => {
            updateScrollMetrics();
        });
        resizeObserver.observe(scrollContainerRef.value);
    }

    if (scrollContainerRef.value && typeof MutationObserver !== 'undefined') {
        mutationObserver = new MutationObserver(() => {
            updateScrollMetrics();
        });
        mutationObserver.observe(scrollContainerRef.value, { childList: true });
    }
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    mutationObserver?.disconnect();
});
</script>

<template>
    <div class="space-y-2">
        <div class="group relative flex items-center">
            <!-- Borde degradado izquierdo cuando hay scroll disponible -->
            <div
                v-show="canScrollLeft"
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 left-0 z-10 w-9 bg-gradient-to-r from-card to-transparent"
            />

            <!-- Flecha izquierda -->
            <button
                type="button"
                aria-label="Desplazar a la izquierda"
                class="absolute left-1 z-20 flex size-8 items-center justify-center rounded-full border border-border bg-card text-foreground shadow-sm transition-opacity duration-200 hover:border-primary hover:bg-primary hover:text-primary-foreground focus-visible:opacity-100"
                :class="
                    canScrollLeft
                        ? 'opacity-90 sm:opacity-0 sm:group-hover:opacity-100'
                        : 'pointer-events-none opacity-0'
                "
                @click="scrollByDirection(-1)"
            >
                <ChevronLeft class="size-4" />
            </button>

            <!-- Fila desplazable -->
            <div
                ref="scrollContainerRef"
                role="listbox"
                :aria-label="label"
                class="carousel-scroll-row flex flex-1 gap-3 overflow-x-auto px-1 pt-1 pb-2 select-none"
                :class="
                    isDragging
                        ? 'cursor-grabbing'
                        : 'cursor-grab scroll-smooth'
                "
                @scroll.passive="updateScrollMetrics"
                @mousedown="onMouseDown"
                @mousemove="onMouseMove"
                @mouseup="stopDragging"
                @mouseleave="stopDragging"
            >
                <slot />
            </div>

            <!-- Flecha derecha -->
            <button
                type="button"
                aria-label="Desplazar a la derecha"
                class="absolute right-1 z-20 flex size-8 items-center justify-center rounded-full border border-border bg-card text-foreground shadow-sm transition-opacity duration-200 hover:border-primary hover:bg-primary hover:text-primary-foreground focus-visible:opacity-100"
                :class="
                    canScrollRight
                        ? 'opacity-90 sm:opacity-0 sm:group-hover:opacity-100'
                        : 'pointer-events-none opacity-0'
                "
                @click="scrollByDirection(1)"
            >
                <ChevronRight class="size-4" />
            </button>

            <!-- Borde degradado derecho cuando hay scroll disponible -->
            <div
                v-show="canScrollRight"
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 right-0 z-10 w-9 bg-gradient-to-l from-card to-transparent"
            />
        </div>

        <!-- Indicadores (dots) -->
        <div
            v-if="totalPages > 1"
            class="flex items-center justify-center gap-1.5"
            aria-hidden="true"
        >
            <button
                v-for="pageIdx in totalPages"
                :key="pageIdx"
                type="button"
                tabindex="-1"
                class="h-1.5 rounded-full transition-[width,background-color] duration-200"
                :class="
                    pageIdx - 1 === currentPage
                        ? 'w-5 bg-primary'
                        : 'w-1.5 bg-border hover:bg-muted-foreground/40'
                "
                @click="scrollToPage(pageIdx - 1)"
            />
        </div>
    </div>
</template>

<style scoped>
.carousel-scroll-row {
    scrollbar-width: none;
    scroll-snap-type: x proximity;
}

.carousel-scroll-row::-webkit-scrollbar {
    display: none;
}
</style>
