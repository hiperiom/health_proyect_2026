<script setup lang="ts">
import {
    Calendar,
    ChevronLeft,
    ChevronRight,
    Clock,
    X,
} from '@lucide/vue';
import { ref } from 'vue';
import { RichTextContent } from '@/components/ui/rich-text';
import type { HistoricalConsultation } from '@/types/medical_consultation';

defineProps<{
    episodes: HistoricalConsultation[];
    selectedEpisode: HistoricalConsultation | null;
}>();

const emit = defineEmits<{
    select: [episode: HistoricalConsultation];
    close: [];
}>();

const carouselRef = ref<HTMLElement | null>(null);

function scrollEpisodes(direction: number): void {
    carouselRef.value?.scrollBy({
        left: direction * 220,
        behavior: 'smooth',
    });
}

function shortDoctorName(fullName: string): string {
    const parts = fullName.split('. ');

    return parts[parts.length - 1] || fullName;
}
</script>

<template>
    <section
        class="app-surface-card mc-history-panel"
        aria-label="Comparación de historial clínico"
    >
        <header class="mc-history-header">
            <div class="mc-history-title-group">
                <Clock :size="18" class="mc-history-icon" aria-hidden="true" />
                <div class="min-w-0">
                    <h2 class="clinic-text-title fw-semibold text-body mb-0">
                        Historial clínico
                    </h2>
                    <p
                        class="clinic-text-xs text-body-secondary clinic-tabular mb-0"
                    >
                        {{
                            selectedEpisode
                                ? `Episodio del ${selectedEpisode.day} ${selectedEpisode.month} ${selectedEpisode.year}`
                                : 'Sin episodio seleccionado'
                        }}
                    </p>
                </div>
            </div>

            <button
                type="button"
                class="mc-history-close-btn"
                title="Cerrar comparación"
                aria-label="Cerrar comparación"
                @click="emit('close')"
            >
                <X :size="18" aria-hidden="true" />
            </button>
        </header>

        <div
            v-if="episodes.length > 0"
            class="mc-episode-rail"
            role="region"
            aria-label="Episodios anteriores"
        >
            <button
                type="button"
                class="mc-rail-arrow"
                aria-label="Episodios anteriores"
                @click="scrollEpisodes(-1)"
            >
                <ChevronLeft :size="18" aria-hidden="true" />
            </button>

            <div ref="carouselRef" class="mc-episode-carousel" role="listbox">
                <button
                    v-for="episode in episodes"
                    :key="episode.id"
                    type="button"
                    role="option"
                    :aria-selected="selectedEpisode?.id === episode.id"
                    class="mc-episode-card"
                    :class="{
                        'is-selected': selectedEpisode?.id === episode.id,
                    }"
                    @click="emit('select', episode)"
                >
                    <span class="mc-episode-date clinic-tabular">
                        <span class="mc-episode-day">{{ episode.day }}</span>
                        <span class="mc-episode-month">{{ episode.month }}</span>
                    </span>

                    <span class="mc-episode-meta">
                        <span class="mc-episode-doctor clinic-text-xs">
                            {{ shortDoctorName(episode.doctor) }}
                        </span>
                        <span class="mc-episode-spec clinic-text-xs">
                            {{ episode.spec }}
                        </span>
                        <span class="mc-episode-badge clinic-text-xs">
                            {{ episode.badge }}
                        </span>
                    </span>
                </button>
            </div>

            <button
                type="button"
                class="mc-rail-arrow"
                aria-label="Episodios siguientes"
                @click="scrollEpisodes(1)"
            >
                <ChevronRight :size="18" aria-hidden="true" />
            </button>
        </div>

        <div class="mc-history-body">
            <div v-if="!selectedEpisode" class="mc-history-empty">
                <Calendar
                    :size="36"
                    class="mc-history-empty-icon"
                    aria-hidden="true"
                />
                <p class="clinic-text-sm fw-semibold text-body mb-1">
                    No hay episodios previos disponibles
                </p>
                <p class="clinic-text-xs text-body-secondary mb-0">
                    Cuando el paciente tenga consultas firmadas aparecerán aquí
                    para comparar su evolución.
                </p>
            </div>

            <Transition v-else name="mc-episode-swap" mode="out-in">
                <div :key="selectedEpisode.id" class="mc-episode-detail">
                    <section class="mc-detail-section">
                        <h3 class="mc-detail-heading clinic-text-xs mb-0">
                            Signos Vitales
                        </h3>
                        <div class="clinic-glass-subtle mc-vitals-readonly">
                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    Peso
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.peso || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        kg
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    Talla
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.talla || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        m
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    Temp
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.temp || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        °C
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    SpO2
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.spo2 || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        %
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    FC
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.fc || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        lpm
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    FR
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.fr || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        rpm
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat">
                                <span class="mc-vital-label clinic-text-xs">
                                    Glicemia
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.glic || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        mg/dL
                                    </span>
                                </span>
                            </div>

                            <div class="mc-vital-stat is-bp">
                                <span class="mc-vital-label clinic-text-xs">
                                    Tensión Arterial
                                </span>
                                <span
                                    class="mc-vital-value clinic-text-base clinic-tabular"
                                >
                                    {{ selectedEpisode.vitals.taSis || '—' }} /
                                    {{ selectedEpisode.vitals.taDia || '—' }}
                                    <span class="mc-vital-unit clinic-text-xs">
                                        mmHg
                                    </span>
                                </span>
                            </div>
                        </div>
                    </section>

                    <section class="mc-detail-section">
                        <h3 class="mc-detail-heading clinic-text-xs mb-0">
                            Motivo de Consulta
                        </h3>
                        <div class="clinic-glass-subtle mc-prose-box">
                            <RichTextContent
                                :content="selectedEpisode.motivo"
                                empty-text="Sin registro"
                                compact
                            />
                        </div>
                    </section>

                    <section class="mc-detail-section">
                        <h3 class="mc-detail-heading clinic-text-xs mb-0">
                            Enfermedad Actual
                        </h3>
                        <div class="clinic-glass-subtle mc-prose-box">
                            <RichTextContent
                                :content="selectedEpisode.enfermedad"
                                empty-text="Sin registro"
                                compact
                            />
                        </div>
                    </section>

                    <section class="mc-detail-section">
                        <h3 class="mc-detail-heading clinic-text-xs mb-0">
                            Examen Físico
                        </h3>
                        <div class="clinic-glass-subtle mc-prose-box">
                            <RichTextContent
                                :content="selectedEpisode.examen"
                                empty-text="Sin registro"
                                compact
                            />
                        </div>
                    </section>

                    <section class="mc-detail-section">
                        <h3 class="mc-detail-heading clinic-text-xs mb-0">
                            Impresión Diagnóstica
                        </h3>

                        <!-- Tarjetas móviles (< 768px) -->
                        <div class="d-md-none mc-hist-diag-cards">
                            <div
                                v-if="selectedEpisode.diag.length === 0"
                                class="mc-hist-diag-empty clinic-text-xs text-body-secondary"
                            >
                                Sin diagnósticos registrados
                            </div>
                            <article
                                v-for="item in selectedEpisode.diag"
                                :key="`hist-card-${item.id || item.name}`"
                                class="clinic-glass-subtle mc-hist-diag-card"
                            >
                                <span
                                    v-if="item.code"
                                    class="mc-cie-pill clinic-text-xs clinic-tabular"
                                >
                                    {{ item.code }}
                                </span>
                                <div
                                    class="clinic-text-sm fw-semibold text-body mt-1"
                                >
                                    {{ item.name }}
                                </div>
                                <p
                                    v-if="item.desc"
                                    class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                >
                                    {{ item.desc }}
                                </p>
                            </article>
                        </div>

                        <!-- Tabla de escritorio (md+) -->
                        <div class="d-none d-md-block mc-table-shell">
                            <div class="table-responsive">
                                <table class="table mc-hist-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="clinic-text-xs">
                                                Diagnóstico
                                            </th>
                                            <th class="clinic-text-xs">
                                                CIE-11
                                            </th>
                                            <th class="clinic-text-xs">
                                                Descripción
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-if="
                                                selectedEpisode.diag.length ===
                                                0
                                            "
                                        >
                                            <td
                                                colspan="3"
                                                class="text-center text-body-secondary clinic-text-xs py-4"
                                            >
                                                Sin diagnósticos registrados
                                            </td>
                                        </tr>
                                        <tr
                                            v-for="item in selectedEpisode.diag"
                                            :key="item.id || item.name"
                                        >
                                            <td
                                                class="clinic-text-sm fw-medium text-body"
                                            >
                                                {{ item.name }}
                                            </td>
                                            <td>
                                                <span
                                                    v-if="item.code"
                                                    class="mc-cie-pill clinic-text-xs clinic-tabular"
                                                >
                                                    {{ item.code }}
                                                </span>
                                                <span
                                                    v-else
                                                    class="text-body-secondary clinic-text-xs"
                                                >
                                                    —
                                                </span>
                                            </td>
                                            <td
                                                class="clinic-text-xs text-body-secondary"
                                            >
                                                {{ item.desc || '—' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <section class="mc-detail-section">
                        <h3 class="mc-detail-heading clinic-text-xs mb-0">
                            Plan de Tratamiento
                        </h3>
                        <div class="clinic-glass-subtle mc-prose-box">
                            <RichTextContent
                                :content="selectedEpisode.plan"
                                empty-text="Sin registro"
                                compact
                            />
                        </div>
                    </section>
                </div>
            </Transition>
        </div>
    </section>
</template>

<style scoped>
.mc-history-panel {
    display: flex;
    flex-direction: column;
    min-width: 0;
    overflow: hidden;
}

@media (min-width: 1200px) {
    .mc-history-panel {
        position: sticky;
        top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
        max-height: calc(100dvh - var(--clinic-header-height, 3.5rem) - 2rem);
    }
}

.mc-history-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.875rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    flex-shrink: 0;
}

.mc-history-title-group {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    min-width: 0;
}

.mc-history-icon {
    color: var(--bs-primary);
    flex-shrink: 0;
}

.mc-history-close-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    cursor: pointer;
    flex-shrink: 0;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-history-close-btn:hover {
    color: var(--bs-body-color);
    background-color: var(--clinic-surface-hover);
    border-color: rgba(var(--bs-body-color-rgb), 0.2);
}

.mc-history-close-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.mc-history-close-btn:active {
    transform: scale(0.97);
}

.mc-episode-rail {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.625rem 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: rgba(var(--bs-body-color-rgb), 0.03);
    flex-shrink: 0;
}

.mc-rail-arrow {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    cursor: pointer;
    flex-shrink: 0;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-rail-arrow:hover {
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.mc-rail-arrow:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.mc-rail-arrow:active {
    transform: scale(0.97);
}

.mc-episode-carousel {
    display: flex;
    flex: 1;
    gap: 0.625rem;
    overflow-x: auto;
    min-width: 0;
    padding: 0.125rem;
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.mc-episode-carousel::-webkit-scrollbar {
    display: none;
}

.mc-episode-card {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-shrink: 0;
    text-align: left;
    padding: 0.625rem 0.875rem;
    border-radius: 0.625rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-episode-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    background-color: var(--clinic-surface-hover);
}

.mc-episode-card:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.mc-episode-card:active {
    transform: scale(0.97);
}

.mc-episode-card.is-selected {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.mc-episode-date {
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 2.375rem;
    padding-inline-end: 0.625rem;
    border-inline-end: 1px solid rgba(var(--bs-body-color-rgb), 0.12);
    line-height: 1.1;
}

.mc-episode-card.is-selected .mc-episode-date {
    border-inline-end-color: color-mix(
        in srgb,
        var(--clinic-primary-fg) 24%,
        transparent
    );
}

.mc-episode-day {
    font-size: var(--clinic-text-title);
    font-weight: 600;
}

.mc-episode-month {
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    opacity: 0.8;
    letter-spacing: 0.03em;
}

.mc-episode-meta {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    min-width: 0;
}

.mc-episode-doctor {
    font-weight: 600;
    line-height: 1.25;
    white-space: nowrap;
}

.mc-episode-spec {
    opacity: 0.78;
    line-height: 1.2;
    white-space: nowrap;
}

.mc-episode-badge {
    align-self: flex-start;
    margin-top: 0.2rem;
    padding: 0.1rem 0.5rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.mc-episode-card.is-selected .mc-episode-badge {
    background-color: color-mix(
        in srgb,
        var(--clinic-primary-fg) 18%,
        transparent
    );
    color: var(--clinic-primary-fg);
}

.mc-history-body {
    flex: 1;
    min-height: 0;
    padding: 1.25rem;
}

@media (min-width: 1200px) {
    .mc-history-body {
        overflow-y: auto;
        overscroll-behavior: contain;
        max-height: calc(100dvh - var(--clinic-header-height, 3.5rem) - 12rem);
    }
}

.mc-history-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 3rem 1.25rem;
}

.mc-history-empty-icon {
    color: var(--bs-secondary-color);
    opacity: 0.45;
    margin-bottom: 0.75rem;
}

.mc-episode-detail {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.mc-detail-section {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.mc-detail-heading {
    font-weight: 600;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    color: var(--bs-secondary-color);
}

.mc-vitals-readonly {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(6.5rem, 1fr));
    gap: 0.875rem 1rem;
    padding: 0.875rem 1rem;
    border-radius: 0.75rem;
}

.mc-vital-stat {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    min-width: 0;
}

.mc-vital-stat.is-bp {
    grid-column: span 2;
}

@media (max-width: 479.98px) {
    .mc-vital-stat.is-bp {
        grid-column: span 1;
    }
}

.mc-vital-label {
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.mc-vital-value {
    font-weight: 600;
    color: var(--bs-body-color);
    line-height: 1.3;
}

.mc-vital-unit {
    font-weight: 500;
    color: var(--bs-secondary-color);
    margin-inline-start: 0.15rem;
}

.mc-prose-box {
    border-radius: 0.75rem;
    padding: 0.875rem 1rem;
    line-height: 1.55;
    color: var(--bs-body-color);
    max-width: 75ch;
}

.mc-hist-diag-cards {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.mc-hist-diag-card {
    border-radius: 0.75rem;
    padding: 0.75rem 0.875rem;
}

.mc-hist-diag-empty {
    text-align: center;
    padding: 1.25rem;
    border-radius: 0.75rem;
    border: 1px dashed rgba(var(--bs-body-color-rgb), 0.18);
}

.mc-table-shell {
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    overflow: hidden;
    background-color: var(--clinic-surface);
}

.mc-hist-table {
    --bs-table-bg: transparent;
    --bs-table-color: var(--bs-body-color);
    --bs-table-border-color: var(--bs-border-color);
}

.mc-hist-table thead th {
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
    padding: 0.625rem 0.875rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.mc-hist-table tbody td {
    padding: 0.75rem 0.875rem;
    vertical-align: middle;
}

.mc-hist-table tbody tr:last-child td {
    border-bottom: 0;
}

.mc-cie-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.15rem 0.5rem;
    border-radius: 9999px;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-episode-swap-enter-active,
.mc-episode-swap-leave-active {
    transition:
        opacity 160ms var(--clinic-ease-out),
        transform 160ms var(--clinic-ease-out);
}

.mc-episode-swap-enter-from {
    opacity: 0;
    transform: translate3d(0, 6px, 0);
}

.mc-episode-swap-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .mc-history-close-btn,
    .mc-rail-arrow,
    .mc-episode-card,
    .mc-episode-swap-enter-active,
    .mc-episode-swap-leave-active {
        transition: none;
    }
}
</style>
