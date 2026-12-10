<script setup lang="ts">
import { BookOpenText, Check, Loader2, Search, X } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Icd11CodeItem, Icd11SuggestResponse } from '@/types/icd11';

const props = withDefaults(
    defineProps<{
        code: string;
        name: string;
        codeInputId: string;
        nameInputId: string;
        codeInputName?: string;
        nameInputName?: string;
        codeLabel?: string;
        nameLabel?: string;
        searchLabel?: string;
        searchPlaceholder?: string;
    }>(),
    {
        codeInputName: 'diagnosis_code',
        nameInputName: 'diagnosis_name',
        codeLabel: 'Código CIE-11',
        nameLabel: 'Diagnóstico',
        searchLabel: 'Buscar en catálogo CIE-11',
        searchPlaceholder:
            'Escribe código o diagnóstico (ej. BA00, hipertensión, neumonía, caries)...',
    },
);

const emit = defineEmits<{
    'update:code': [value: string];
    'update:name': [value: string];
}>();

const containerRef = ref<HTMLElement | null>(null);
const query = ref('');
const isOpen = ref(false);
const isLoading = ref(false);
const activeIndex = ref(-1);
const suggestions = ref<Icd11CodeItem[]>([]);
const sourceLabel = ref('Catálogo Local');

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
let abortController: AbortController | null = null;

async function fetchSuggestions(searchTerm: string): Promise<void> {
    if (abortController) {
        abortController.abort();
    }

    abortController = new AbortController();
    isLoading.value = true;

    try {
        const params = new URLSearchParams();
        if (searchTerm.trim() !== '') {
            params.set('q', searchTerm.trim());
        }
        params.set('limit', '12');

        const response = await fetch(`/icd11/suggest?${params.toString()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: abortController.signal,
        });

        if (!response.ok) {
            suggestions.value = [];
            return;
        }

        const payload = (await response.json()) as Icd11SuggestResponse;
        suggestions.value = payload.items ?? [];
        sourceLabel.value = payload.source_label ?? 'Catálogo Local';
        activeIndex.value = suggestions.value.length > 0 ? 0 : -1;
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            suggestions.value = [];
        }
    } finally {
        isLoading.value = false;
    }
}

watch(query, (value) => {
    if (!isOpen.value) {
        return;
    }

    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }

    debounceTimer = setTimeout(() => {
        void fetchSuggestions(value);
    }, 220);
});

function handleFocus(): void {
    isOpen.value = true;
    void fetchSuggestions(query.value);
}

function selectItem(item: Icd11CodeItem): void {
    emit('update:code', item.code);
    emit('update:name', item.title);
    query.value = '';
    isOpen.value = false;
    activeIndex.value = -1;
}

function clearSelection(): void {
    emit('update:code', '');
    emit('update:name', '');
    query.value = '';
}

function handleKeydown(event: KeyboardEvent): void {
    if (!isOpen.value) {
        if (event.key === 'ArrowDown') {
            handleFocus();
        }
        return;
    }

    if (event.key === 'Escape') {
        isOpen.value = false;
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (suggestions.value.length > 0) {
            activeIndex.value =
                (activeIndex.value + 1) % suggestions.value.length;
        }
        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();
        if (suggestions.value.length > 0) {
            activeIndex.value =
                (activeIndex.value - 1 + suggestions.value.length) %
                suggestions.value.length;
        }
        return;
    }

    if (event.key === 'Enter' && activeIndex.value >= 0) {
        event.preventDefault();
        const item = suggestions.value[activeIndex.value];
        if (item) {
            selectItem(item);
        }
    }
}

function handleClickOutside(event: MouseEvent): void {
    if (
        containerRef.value &&
        !containerRef.value.contains(event.target as Node)
    ) {
        isOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    if (abortController) {
        abortController.abort();
    }
});
</script>

<template>
    <div ref="containerRef" class="space-y-2.5">
        <!-- Buscador inteligente CIE-11 -->
        <div class="relative space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <Label
                    :for="`${codeInputId}_lookup`"
                    class="flex items-center gap-1.5 text-xs font-medium text-foreground"
                >
                    <BookOpenText class="size-3.5 text-primary" />
                    {{ searchLabel }}
                </Label>
                <button
                    v-if="code || name"
                    type="button"
                    class="inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground transition-colors hover:text-foreground"
                    @click="clearSelection"
                >
                    <X class="size-3" />
                    Limpiar
                </button>
            </div>

            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    :id="`${codeInputId}_lookup`"
                    v-model="query"
                    :name="`${codeInputId}_lookup`"
                    type="search"
                    autocomplete="off"
                    :placeholder="searchPlaceholder"
                    class="h-9 pr-8 pl-8 text-xs"
                    @focus="handleFocus"
                    @keydown="handleKeydown"
                />
                <Loader2
                    v-if="isLoading"
                    class="pointer-events-none absolute top-1/2 right-2.5 size-3.5 -translate-y-1/2 animate-spin text-muted-foreground"
                />
            </div>

            <!-- Lista desplegable de sugerencias -->
            <div
                v-if="isOpen"
                role="listbox"
                class="absolute top-full right-0 left-0 z-50 mt-1 overflow-hidden rounded-lg border border-border bg-popover text-popover-foreground shadow-lg"
            >
                <div
                    class="flex items-center justify-between border-b border-border bg-muted/40 px-3 py-1.5 text-[11px] text-muted-foreground"
                >
                    <span>
                        {{
                            query.trim() === ''
                                ? 'Diagnósticos frecuentes'
                                : 'Coincidencias CIE-11'
                        }}
                    </span>
                    <span
                        class="rounded bg-primary/10 px-1.5 py-0.5 font-medium whitespace-nowrap text-primary"
                    >
                        {{ sourceLabel }}
                    </span>
                </div>

                <div class="max-h-60 divide-y divide-border overflow-y-auto">
                    <button
                        v-for="(item, index) in suggestions"
                        :key="item.code"
                        type="button"
                        role="option"
                        :aria-selected="code === item.code"
                        class="flex w-full items-start gap-2.5 px-3 py-2 text-left transition-colors"
                        :class="
                            index === activeIndex
                                ? 'bg-muted/70'
                                : 'hover:bg-muted/40'
                        "
                        @mousedown.prevent="selectItem(item)"
                    >
                        <span
                            class="mt-0.5 shrink-0 rounded bg-primary/10 px-1.5 py-0.5 font-mono text-[11px] font-semibold whitespace-nowrap text-primary tabular-nums"
                        >
                            {{ item.code }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-xs font-medium text-foreground"
                            >
                                {{ item.title }}
                            </p>
                            <p
                                class="truncate text-[11px] text-muted-foreground"
                            >
                                Cap. {{ item.chapter_code }} ·
                                {{ item.chapter_title }}
                            </p>
                        </div>
                        <Check
                            v-if="code === item.code"
                            class="mt-0.5 size-3.5 shrink-0 text-primary"
                        />
                    </button>

                    <div
                        v-if="!isLoading && suggestions.length === 0"
                        class="px-3 py-4 text-center text-xs text-muted-foreground"
                    >
                        Sin coincidencias en CIE-11. Puedes escribir el código y
                        diagnóstico manualmente abajo.
                    </div>
                </div>
            </div>
        </div>

        <!-- Campos sincronizados (permiten revisión y edición manual) -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="space-y-1">
                <Label :for="codeInputId" class="text-[11px]">
                    {{ codeLabel }}
                </Label>
                <Input
                    :id="codeInputId"
                    :model-value="code"
                    :name="codeInputName"
                    placeholder="Ej. BA00"
                    class="h-8 font-mono text-xs tabular-nums"
                    @update:model-value="emit('update:code', String($event))"
                />
            </div>
            <div class="space-y-1 sm:col-span-2">
                <Label :for="nameInputId" class="text-[11px]">
                    {{ nameLabel }}
                </Label>
                <Input
                    :id="nameInputId"
                    :model-value="name"
                    :name="nameInputName"
                    placeholder="Ej. Hipertensión esencial"
                    class="h-8 text-xs"
                    @update:model-value="emit('update:name', String($event))"
                />
            </div>
        </div>
    </div>
</template>
