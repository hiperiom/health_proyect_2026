<script setup lang="ts">
import { BookOpenText, Check, Loader2, Search, X } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Icd11CodeItem, Icd11SuggestResponse } from '@/types/icd11';

withDefaults(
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
        compact?: boolean;
    }>(),
    {
        codeInputName: 'diagnosis_code',
        nameInputName: 'diagnosis_name',
        codeLabel: 'Código CIE-11',
        nameLabel: 'Diagnóstico',
        searchLabel: 'Buscar en catálogo CIE-11',
        searchPlaceholder:
            'Escribe código o diagnóstico (ej. BA00, hipertensión, neumonía)...',
        compact: false,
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
    <div
        ref="containerRef"
        class="icd-combobox"
        :class="{ 'is-compact': compact }"
    >
        <div class="icd-lookup-wrap">
            <div class="icd-label-row">
                <Label
                    :for="`${codeInputId}_lookup`"
                    class="icd-search-label clinic-text-xs mb-0"
                >
                    <BookOpenText :size="14" class="icd-primary-icon" aria-hidden="true" />
                    <span>{{ searchLabel }}</span>
                </Label>

                <button
                    v-if="code || name"
                    type="button"
                    class="icd-clear-btn clinic-text-xs"
                    @click="clearSelection"
                >
                    <X :size="13" aria-hidden="true" />
                    <span>Limpiar</span>
                </button>
            </div>

            <div class="icd-input-shell">
                <Search
                    :size="15"
                    class="icd-search-icon"
                    aria-hidden="true"
                />
                <Input
                    :id="`${codeInputId}_lookup`"
                    v-model="query"
                    :name="`${codeInputId}_lookup`"
                    type="search"
                    autocomplete="off"
                    :placeholder="searchPlaceholder"
                    class="icd-lookup-input clinic-text-sm"
                    @focus="handleFocus"
                    @keydown="handleKeydown"
                />
                <Loader2
                    v-if="isLoading"
                    :size="15"
                    class="icd-spinner-icon"
                    aria-hidden="true"
                />
            </div>

            <Transition name="icd-drop">
                <div
                    v-if="isOpen"
                    role="listbox"
                    class="icd-dropdown"
                >
                    <div class="icd-dropdown-head clinic-text-xs">
                        <span>
                            {{
                                query.trim() === ''
                                    ? 'Diagnósticos frecuentes'
                                    : 'Coincidencias CIE-11'
                            }}
                        </span>
                        <span class="icd-source-pill">
                            {{ sourceLabel }}
                        </span>
                    </div>

                    <div class="icd-dropdown-list">
                        <button
                            v-for="(item, index) in suggestions"
                            :key="item.code"
                            type="button"
                            role="option"
                            :aria-selected="code === item.code"
                            class="icd-option"
                            :class="{ 'is-active': index === activeIndex }"
                            @mousedown.prevent="selectItem(item)"
                        >
                            <span class="icd-code-badge clinic-text-xs clinic-tabular">
                                {{ item.code }}
                            </span>
                            <span class="icd-option-text min-w-0 flex-grow-1">
                                <span class="icd-option-title clinic-text-sm">
                                    {{ item.title }}
                                </span>
                                <span class="icd-option-meta clinic-text-xs">
                                    Cap. {{ item.chapter_code }} ·
                                    {{ item.chapter_title }}
                                </span>
                            </span>
                            <Check
                                v-if="code === item.code"
                                :size="15"
                                class="icd-primary-icon flex-shrink-0"
                                aria-hidden="true"
                            />
                        </button>

                        <div
                            v-if="!isLoading && suggestions.length === 0"
                            class="icd-empty clinic-text-xs text-body-secondary"
                        >
                            Sin coincidencias en CIE-11. Puedes escribir el
                            código y diagnóstico manualmente abajo.
                        </div>
                    </div>
                </div>
            </Transition>
        </div>

        <div class="icd-fields-grid" :class="{ 'is-compact': compact }">
            <div class="icd-field-col">
                <Label :for="codeInputId" class="clinic-text-xs fw-medium mb-0">
                    {{ codeLabel }}
                </Label>
                <Input
                    :id="codeInputId"
                    :model-value="code"
                    :name="codeInputName"
                    placeholder="Ej. BA00"
                    class="icd-value-input is-code clinic-text-sm clinic-tabular"
                    @update:model-value="emit('update:code', String($event))"
                />
            </div>

            <div class="icd-field-col is-name">
                <Label :for="nameInputId" class="clinic-text-xs fw-medium mb-0">
                    {{ nameLabel }}
                </Label>
                <Input
                    :id="nameInputId"
                    :model-value="name"
                    :name="nameInputName"
                    placeholder="Ej. Hipertensión esencial"
                    class="icd-value-input clinic-text-sm"
                    @update:model-value="emit('update:name', String($event))"
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.icd-combobox {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.icd-lookup-wrap {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.icd-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.icd-search-label {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-weight: 600;
    color: var(--bs-body-color);
}

.icd-primary-icon {
    color: var(--bs-primary);
}

.icd-clear-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    min-height: 2rem;
    padding: 0.15rem 0.5rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: var(--bs-secondary-color);
    font-weight: 500;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.icd-clear-btn:hover {
    color: var(--bs-body-color);
    background-color: var(--clinic-surface-hover);
}

.icd-clear-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.icd-input-shell {
    position: relative;
    display: flex;
    align-items: center;
}

.icd-search-icon {
    position: absolute;
    left: 0.75rem;
    color: var(--bs-secondary-color);
    pointer-events: none;
    z-index: 1;
}

.icd-spinner-icon {
    position: absolute;
    right: 0.75rem;
    color: var(--bs-secondary-color);
    pointer-events: none;
    animation: icd-spin 0.8s linear infinite;
}

@keyframes icd-spin {
    to {
        transform: rotate(360deg);
    }
}

.icd-lookup-input {
    width: 100%;
    min-height: 2.625rem;
    padding-inline-start: 2.25rem;
    padding-inline-end: 2.25rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.icd-lookup-input:focus {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    outline: none;
}

.icd-dropdown {
    position: absolute;
    top: calc(100% + 0.35rem);
    left: 0;
    right: 0;
    z-index: 1060;
    overflow: hidden;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-overlay-bg);
    box-shadow: var(--clinic-shadow-overlay);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
}

@supports not (backdrop-filter: blur(1px)) {
    .icd-dropdown {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

.icd-dropdown-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.5rem 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.icd-source-pill {
    padding: 0.1rem 0.5rem;
    border-radius: 9999px;
    font-weight: 600;
    white-space: nowrap;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.icd-dropdown-list {
    max-height: 15rem;
    overflow-y: auto;
    overscroll-behavior: contain;
}

.icd-option {
    width: 100%;
    display: flex;
    align-items: flex-start;
    gap: 0.625rem;
    padding: 0.625rem 0.75rem;
    text-align: left;
    border: 0;
    border-bottom: 1px solid rgba(var(--bs-body-color-rgb), 0.08);
    background-color: transparent;
    color: var(--bs-body-color);
    cursor: pointer;
    transition: background-color var(--clinic-duration-fast)
        var(--clinic-ease-smooth);
}

.icd-option:last-child {
    border-bottom: 0;
}

.icd-option:hover,
.icd-option.is-active {
    background-color: var(--clinic-surface-hover);
}

.icd-code-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.45rem;
    border-radius: 0.375rem;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.icd-option-text {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.icd-option-title {
    font-weight: 600;
    color: var(--bs-body-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.icd-option-meta {
    color: var(--bs-secondary-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.icd-empty {
    padding: 1rem;
    text-align: center;
}

.icd-fields-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.625rem;
}

@media (min-width: 640px) {
    .icd-fields-grid:not(.is-compact) {
        grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
    }
}

.icd-field-col {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
}

.icd-value-input {
    width: 100%;
    min-height: 2.5rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.icd-value-input:focus {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    outline: none;
}

.icd-value-input.is-code {
    font-family: var(--bs-font-monospace);
    text-transform: uppercase;
}

.icd-drop-enter-active,
.icd-drop-leave-active {
    transition:
        opacity 150ms var(--clinic-ease-out),
        transform 150ms var(--clinic-ease-out);
}

.icd-drop-enter-from,
.icd-drop-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .icd-clear-btn,
    .icd-lookup-input,
    .icd-value-input,
    .icd-option,
    .icd-spinner-icon,
    .icd-drop-enter-active,
    .icd-drop-leave-active {
        transition: none;
        animation: none;
    }
}
</style>
