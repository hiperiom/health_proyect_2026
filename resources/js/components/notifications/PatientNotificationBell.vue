<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Bell,
    BellOff,
    BellRing,
    CalendarCheck2,
    CalendarClock,
    CalendarX2,
    CheckCheck,
    CheckCircle2,
    Clock,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePatientNotifications } from '@/composables/usePatientNotifications';
import type { PatientNotificationItem } from '@/types/notifications';

const {
    items,
    unreadCount,
    hasUnread,
    pushState,
    isPushBusy,
    pushError,
    pushSupported,
    isInsecureContext,
    isIosInstallRequired,
    permissionState,
    isDeviceSubscribed,
    pushStatusLabel,
    syncDevicePushStatus,
    refresh,
    markAsRead,
    markAllAsRead,
    togglePush,
} = usePatientNotifications();

const triggerAriaLabel = computed(() =>
    hasUnread.value
        ? `Notificaciones de citas (${unreadCount.value} sin leer)`
        : 'Notificaciones de citas',
);

const badgeLabel = computed(() =>
    unreadCount.value > 99 ? '99+' : String(unreadCount.value),
);

const canTogglePush = computed(
    () =>
        !isInsecureContext.value &&
        pushSupported.value &&
        pushState.value.configured &&
        permissionState.value !== 'denied' &&
        !isPushBusy.value,
);

function resolveIcon(event: string): Component {
    switch (event) {
        case 'approved':
            return CalendarCheck2;
        case 'cancelled':
            return CalendarX2;
        case 'rescheduled':
            return CalendarClock;
        case 'completed':
            return CheckCircle2;
        case 'reminder_48h':
        case 'reminder_24h':
            return Clock;
        default:
            return Bell;
    }
}

function resolveToneClass(tone: string): string {
    switch (tone) {
        case 'success':
            return 'is-success';
        case 'danger':
            return 'is-danger';
        case 'warning':
            return 'is-warning';
        case 'info':
            return 'is-info';
        default:
            return 'is-primary';
    }
}

function handleOpenChange(open: boolean): void {
    if (open) {
        void refresh();
        void syncDevicePushStatus();
    }
}

async function handleSelectNotification(
    item: PatientNotificationItem,
): Promise<void> {
    if (item.readAt === null) {
        await markAsRead(item.id);
    }

    if (item.actionUrl) {
        router.visit(item.actionUrl);
    }
}

function handleMarkAllClick(event: Event): void {
    event.preventDefault();
    event.stopPropagation();
    void markAllAsRead();
}

function handleTogglePushClick(event: Event): void {
    event.preventDefault();
    event.stopPropagation();

    if (!canTogglePush.value) {
        return;
    }

    void togglePush();
}
</script>

<template>
    <DropdownMenu @update:open="handleOpenChange">
        <DropdownMenuTrigger as-child>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="rounded-circle position-relative patient-notif-trigger"
                :aria-label="triggerAriaLabel"
                title="Notificaciones"
            >
                <Bell
                    :size="17"
                    class="text-body-secondary"
                    aria-hidden="true"
                />
                <span
                    v-if="hasUnread"
                    class="patient-notif-badge clinic-tabular"
                    aria-hidden="true"
                >
                    {{ badgeLabel }}
                </span>
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent
            align="end"
            class="patient-notif-menu"
        >
            <DropdownMenuLabel
                class="d-flex align-items-center justify-content-between gap-2 py-2 px-3"
            >
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="fw-semibold">Notificaciones</span>
                    <span
                        v-if="hasUnread"
                        class="badge rounded-pill bg-primary-subtle text-primary-emphasis clinic-tabular"
                    >
                        {{ unreadCount }}
                    </span>
                </div>
                <button
                    v-if="hasUnread"
                    type="button"
                    class="patient-notif-mark-all"
                    @click="handleMarkAllClick"
                >
                    <CheckCheck :size="14" aria-hidden="true" />
                    <span>Marcar todo</span>
                </button>
            </DropdownMenuLabel>

            <DropdownMenuSeparator />

            <div
                v-if="items.length === 0"
                class="patient-notif-empty px-3 py-4 text-center"
            >
                <div class="patient-notif-empty-icon mx-auto mb-2">
                    <Bell :size="18" aria-hidden="true" />
                </div>
                <p class="clinic-text-sm fw-semibold text-body mb-1">
                    Todo al día
                </p>
                <p class="clinic-text-xs text-body-secondary mb-0">
                    Aquí verás confirmaciones, cambios y recordatorios de tus citas.
                </p>
            </div>

            <DropdownMenuGroup v-else class="patient-notif-list">
                <DropdownMenuItem
                    v-for="item in items"
                    :key="item.id"
                    class="patient-notif-item"
                    :class="{ 'is-unread': item.readAt === null }"
                    @select="handleSelectNotification(item)"
                >
                    <span
                        class="patient-notif-icon-wrap flex-shrink-0"
                        :class="resolveToneClass(item.tone)"
                        aria-hidden="true"
                    >
                        <component :is="resolveIcon(item.event)" :size="15" />
                    </span>

                    <div class="min-w-0 flex-grow-1">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <span class="clinic-text-xs fw-semibold text-body lh-sm">
                                {{ item.title }}
                            </span>
                            <span
                                v-if="item.readAt === null"
                                class="patient-notif-unread-dot flex-shrink-0 mt-1"
                                aria-label="Sin leer"
                            />
                        </div>
                        <p class="clinic-text-xs text-body-secondary mb-1 lh-sm">
                            {{ item.detail }}
                        </p>
                        <div class="d-flex align-items-center justify-content-between gap-2 clinic-text-xs text-body-tertiary">
                            <span v-if="item.bookingCode" class="clinic-tabular">
                                {{ item.bookingCode }}
                            </span>
                            <span>{{ item.timeAgo }}</span>
                        </div>
                    </div>
                </DropdownMenuItem>
            </DropdownMenuGroup>

            <DropdownMenuSeparator />

            <div class="patient-notif-footer px-3 py-2">
                <button
                    type="button"
                    class="patient-notif-push-btn"
                    :class="{ 'is-enabled': isDeviceSubscribed }"
                    :disabled="!canTogglePush"
                    :aria-pressed="isDeviceSubscribed"
                    @click="handleTogglePushClick"
                >
                    <span class="patient-notif-push-icon flex-shrink-0" aria-hidden="true">
                        <BellRing v-if="isDeviceSubscribed" :size="15" />
                        <BellOff v-else-if="permissionState === 'denied'" :size="15" />
                        <Bell v-else :size="15" />
                    </span>
                    <span class="min-w-0 text-start flex-grow-1">
                        <span class="d-block clinic-text-xs fw-semibold text-body lh-sm">
                            Alertas push en dispositivo
                        </span>
                        <span class="d-block clinic-text-xs text-body-secondary lh-sm">
                            {{ isPushBusy ? 'Actualizando…' : pushStatusLabel }}
                        </span>
                    </span>
                    <span
                        v-if="!isInsecureContext && pushSupported && pushState.configured && permissionState !== 'denied'"
                        class="patient-notif-switch"
                        :class="{ 'is-on': isDeviceSubscribed }"
                        aria-hidden="true"
                    >
                        <span class="patient-notif-switch-thumb" />
                    </span>
                </button>

                <p
                    v-if="isIosInstallRequired"
                    class="clinic-text-xs text-body-secondary mt-2 mb-0 lh-sm"
                >
                    En iPhone o iPad, pulsa <strong>Compartir</strong> y elige
                    <strong>Añadir a pantalla de inicio</strong> para habilitar notificaciones.
                </p>
                <p
                    v-else-if="isInsecureContext"
                    class="clinic-text-xs text-body-secondary mt-2 mb-0 lh-sm"
                >
                    Para activar alertas push, abre la app con <strong>HTTPS</strong> o desde
                    <strong>http://localhost</strong> en este equipo.
                </p>
                <p
                    v-else-if="pushError"
                    class="clinic-text-xs text-danger mt-2 mb-0 lh-sm"
                    role="alert"
                >
                    {{ pushError }}
                </p>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>

<style scoped>
.patient-notif-badge {
    position: absolute;
    top: 0.2rem;
    right: 0.15rem;
    min-width: 1.05rem;
    height: 1.05rem;
    padding: 0 0.28rem;
    border-radius: 9999px;
    background-color: var(--bs-danger);
    color: #fff;
    font-size: 0.625rem;
    font-weight: 700;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 0 0 2px var(--clinic-surface, var(--bs-body-bg));
}

:deep(.patient-notif-menu) {
    width: min(23rem, calc(100vw - 1.5rem));
    max-width: min(23rem, calc(100vw - 1.5rem));
    padding: 0.25rem 0;
}

.patient-notif-mark-all {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.2rem 0.45rem;
    border: 1px solid transparent;
    border-radius: 9999px;
    background-color: transparent;
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.patient-notif-mark-all:hover {
    background-color: var(--bs-primary-bg-subtle);
}

.patient-notif-mark-all:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-notif-list {
    max-height: 21rem;
    overflow-y: auto;
    overscroll-behavior: contain;
}

:deep(.patient-notif-item) {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.65rem 0.9rem;
    border-bottom: 1px solid var(--bs-border-color-translucent);
    cursor: pointer;
    border-radius: 0;
}

:deep(.patient-notif-item:last-child) {
    border-bottom: 0;
}

:deep(.patient-notif-item.is-unread) {
    background-color: var(--bs-primary-bg-subtle);
}

.patient-notif-icon-wrap {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 0.1rem;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-notif-icon-wrap.is-success {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.patient-notif-icon-wrap.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.patient-notif-icon-wrap.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.patient-notif-icon-wrap.is-info {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.patient-notif-unread-dot {
    width: 0.48rem;
    height: 0.48rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
}

.patient-notif-empty-icon {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 9999px;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.patient-notif-push-btn {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.45rem 0.55rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-body-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.patient-notif-push-btn:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-tertiary-bg);
}

.patient-notif-push-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-notif-push-btn:disabled {
    cursor: default;
    opacity: 0.78;
}

.patient-notif-push-btn.is-enabled {
    border-color: var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
}

.patient-notif-push-icon {
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.patient-notif-push-btn.is-enabled .patient-notif-push-icon {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.patient-notif-switch {
    width: 2rem;
    height: 1.15rem;
    padding: 0.12rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.patient-notif-switch.is-on {
    background-color: var(--bs-success);
    border-color: var(--bs-success);
}

.patient-notif-switch-thumb {
    width: 0.85rem;
    height: 0.85rem;
    border-radius: 9999px;
    background-color: #fff;
    transform: translateX(0);
    transition: transform var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.patient-notif-switch.is-on .patient-notif-switch-thumb {
    transform: translateX(0.82rem);
}

@media (prefers-reduced-motion: reduce) {
    .patient-notif-mark-all,
    .patient-notif-push-btn,
    .patient-notif-switch,
    .patient-notif-switch-thumb {
        transition: none;
    }
}
</style>
