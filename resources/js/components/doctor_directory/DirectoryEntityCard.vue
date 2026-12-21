<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    ExternalLink,
    Hospital,
    MapPin,
    Phone,
    Stethoscope,
    Users,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import { richTextToPlainText } from '@/lib/richText';
import { safeExternalMapUrl } from './formatters';

type MetaIconName = 'building' | 'hospital' | 'phone' | 'stethoscope' | 'users' | 'video';

type MetaRow = {
    icon: MetaIconName;
    label: string;
};

type Props = {
    title: string;
    badgeLabel: string;
    badgeTone?: 'primary' | 'info' | 'warning' | 'neutral';
    description?: string | null;
    image?: string | null;
    fallbackIcon: 'hospital' | 'building' | 'stethoscope';
    isAvailable: boolean;
    statusLabel: string;
    metaRows: MetaRow[];
    primaryLabel: string;
    primaryHref: string;
    mapUrl?: string | null;
    mapLabel?: string;
};

const props = withDefaults(defineProps<Props>(), {
    badgeTone: 'primary',
    description: null,
    image: null,
    mapUrl: null,
    mapLabel: 'Ver Mapa',
});

const ICON_MAP: Record<MetaIconName, Component> = {
    building: Building2,
    hospital: Hospital,
    phone: Phone,
    stethoscope: Stethoscope,
    users: Users,
    video: Video,
};

const headerIcon = computed<Component>(() => {
    if (props.fallbackIcon === 'hospital') {
        return Hospital;
    }
    if (props.fallbackIcon === 'building') {
        return Building2;
    }

    return Stethoscope;
});

const plainDescription = computed<string>(() =>
    props.description ? richTextToPlainText(props.description) : '',
);

const safeMapHref = computed<string | null>(() =>
    safeExternalMapUrl(props.mapUrl),
);

const categoryPillClass = computed<string>(() => {
    switch (props.badgeTone) {
        case 'info':
            return 'dir-pill is-info';
        case 'warning':
            return 'dir-pill is-warning';
        case 'neutral':
            return 'dir-pill is-neutral';
        default:
            return 'dir-pill is-primary';
    }
});
</script>

<template>
    <article class="dir-card clinic-glass-surface h-100 d-flex flex-column">
        <div class="dir-card-hero">
            <span
                class="dir-status-pill clinic-text-xs"
                :class="isAvailable ? 'is-available' : 'is-unavailable'"
            >
                <span class="dir-status-dot" aria-hidden="true" />
                {{ statusLabel }}
            </span>

            <div class="dir-card-avatar">
                <img
                    v-if="image"
                    :src="image"
                    :alt="title"
                    loading="lazy"
                    class="dir-card-avatar-img"
                />
                <component
                    :is="headerIcon"
                    v-else
                    :size="38"
                    class="text-primary"
                    aria-hidden="true"
                />
            </div>
        </div>

        <div class="dir-card-body d-flex flex-column flex-grow-1">
            <h3 class="dir-card-title clinic-text-title mb-2">
                {{ title }}
            </h3>

            <div class="mb-2">
                <span :class="categoryPillClass" class="clinic-text-xs">
                    {{ badgeLabel }}
                </span>
            </div>

            <p
                v-if="plainDescription"
                class="dir-card-desc clinic-text-sm text-body-secondary mb-0"
            >
                {{ plainDescription }}
            </p>

            <div class="dir-card-meta mt-auto pt-3">
                <div
                    v-for="(row, idx) in metaRows.slice(0, 2)"
                    :key="`${row.icon}-${idx}`"
                    class="dir-meta-row clinic-text-sm text-body-secondary"
                >
                    <component
                        :is="ICON_MAP[row.icon]"
                        :size="15"
                        class="dir-meta-icon flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span class="dir-meta-text">{{ row.label }}</span>
                </div>
            </div>

            <div class="dir-card-actions mt-3">
                <a
                    v-if="safeMapHref"
                    :href="safeMapHref"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn btn-outline-secondary dir-btn dir-btn-secondary clinic-text-sm"
                >
                    <MapPin :size="15" aria-hidden="true" />
                    <span>{{ mapLabel }}</span>
                    <ExternalLink :size="12" aria-hidden="true" />
                </a>

                <Link
                    :href="primaryHref"
                    class="btn btn-primary dir-btn dir-btn-primary clinic-text-sm"
                    :class="safeMapHref ? '' : 'w-100'"
                >
                    <span>{{ primaryLabel }}</span>
                    <ArrowRight :size="15" aria-hidden="true" />
                </Link>
            </div>
        </div>
    </article>
</template>

<style scoped>
.dir-card {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    overflow: hidden;
    min-width: 0;
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.dir-card:hover {
    transform: translate3d(0, -2px, 0);
    border-color: rgba(var(--bs-primary-rgb), 0.36);
    box-shadow: var(--clinic-shadow-glass);
}

.dir-card-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem 1.25rem 1.15rem;
    background-color: color-mix(
        in srgb,
        var(--bs-secondary-bg) 52%,
        transparent
    );
    border-bottom: 1px solid var(--bs-border-color-translucent);
}

.dir-status-pill {
    position: absolute;
    top: 0.75rem;
    right: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    font-weight: 600;
    line-height: 1.25;
    border: 1px solid transparent;
}

.dir-status-pill.is-available {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.dir-status-pill.is-unavailable {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.dir-status-dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 9999px;
    background-color: currentColor;
    flex-shrink: 0;
}

.dir-card-avatar {
    width: 6rem;
    height: 6rem;
    border-radius: 9999px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background-color: color-mix(
        in srgb,
        var(--bs-primary-bg-subtle) 85%,
        var(--bs-body-bg)
    );
    border: 3px solid rgba(var(--bs-body-bg-rgb), 0.9);
    box-shadow: var(--clinic-shadow-xs);
}

.dir-card-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.dir-card-body {
    padding: 1.15rem 1.25rem 1.25rem;
    min-width: 0;
}

.dir-card-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.dir-pill {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    font-weight: 600;
    line-height: 1.25;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    border: 1px solid transparent;
}

.dir-pill.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.dir-pill.is-info {
    background-color: color-mix(
        in srgb,
        var(--bs-primary-bg-subtle) 55%,
        var(--bs-secondary-bg)
    );
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

.dir-pill.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.dir-pill.is-neutral {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.dir-card-desc {
    line-height: 1.45;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.dir-card-meta {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    border-top: 1px solid var(--bs-border-color-translucent);
}

.dir-meta-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.dir-meta-icon {
    color: var(--bs-primary);
}

.dir-meta-text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dir-card-actions {
    display: flex;
    align-items: stretch;
    gap: 0.6rem;
}

.dir-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    flex: 1 1 0;
    min-width: 0;
    min-height: 2.75rem;
    padding: 0.5rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    white-space: nowrap;
    text-decoration: none;
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.dir-btn:active {
    transform: scale(0.985);
}

.dir-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.dir-btn-secondary {
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
    background-color: transparent;
}

.dir-btn-secondary:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-emphasis-color);
}

.dir-btn-primary {
    color: var(--clinic-primary-fg);
}

.dir-btn-primary:hover {
    transform: translate3d(0, -1px, 0);
}

@media (max-width: 380px) {
    .dir-card-actions {
        flex-direction: column;
    }
}

@media (prefers-reduced-motion: reduce) {
    .dir-card,
    .dir-btn {
        transition: none;
    }

    .dir-card:hover,
    .dir-btn:hover,
    .dir-btn:active {
        transform: none;
    }
}
</style>
