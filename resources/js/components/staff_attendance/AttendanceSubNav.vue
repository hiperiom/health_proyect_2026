<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Clock, Download, QrCode, ShieldCheck } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';
import {
    clock as attendanceClockRoute,
    index as attendanceIndexRoute,
    totem as attendanceTotemRoute,
} from '@/routes/staff-attendance';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const props = defineProps<{
    activeTab: 'audit' | 'totem' | 'clock';
}>();

const deferredInstallPrompt = ref<BeforeInstallPromptEvent | null>(null);
const isStandaloneMode = ref(false);

function handleBeforeInstallPrompt(event: Event): void {
    event.preventDefault();
    deferredInstallPrompt.value = event as BeforeInstallPromptEvent;
}

function handleAppInstalled(): void {
    deferredInstallPrompt.value = null;
    isStandaloneMode.value = true;
}

async function triggerPwaInstall(): Promise<void> {
    if (!deferredInstallPrompt.value) {
        return;
    }

    await deferredInstallPrompt.value.prompt();
    const result = await deferredInstallPrompt.value.userChoice;

    if (result.outcome === 'accepted') {
        deferredInstallPrompt.value = null;
    }
}

onMounted(() => {
    if (typeof window === 'undefined') {
        return;
    }

    isStandaloneMode.value = window.matchMedia(
        '(display-mode: standalone)',
    ).matches;
    window.addEventListener(
        'beforeinstallprompt',
        handleBeforeInstallPrompt,
    );
    window.addEventListener('appinstalled', handleAppInstalled);
});

onUnmounted(() => {
    if (typeof window === 'undefined') {
        return;
    }

    window.removeEventListener(
        'beforeinstallprompt',
        handleBeforeInstallPrompt,
    );
    window.removeEventListener('appinstalled', handleAppInstalled);
});
</script>

<template>
    <div
        class="attendance-subnav d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 border-bottom"
    >
        <nav
            aria-label="Vistas de Control de Asistencia"
            class="d-flex flex-wrap gap-2"
        >
            <Link
                :href="attendanceIndexRoute().url"
                class="btn btn-sm d-inline-flex align-items-center gap-2 attendance-nav-btn"
                :class="
                    props.activeTab === 'audit'
                        ? 'btn-primary'
                        : 'btn-outline-secondary'
                "
            >
                <ShieldCheck :size="15" aria-hidden="true" />
                <span>Gestión y Bitácora</span>
            </Link>

            <Link
                :href="attendanceTotemRoute().url"
                class="btn btn-sm d-inline-flex align-items-center gap-2 attendance-nav-btn"
                :class="
                    props.activeTab === 'totem'
                        ? 'btn-primary'
                        : 'btn-outline-secondary'
                "
            >
                <QrCode :size="15" aria-hidden="true" />
                <span>Tótem QR Dinámico</span>
            </Link>

            <Link
                :href="attendanceClockRoute().url"
                class="btn btn-sm d-inline-flex align-items-center gap-2 attendance-nav-btn"
                :class="
                    props.activeTab === 'clock'
                        ? 'btn-primary'
                        : 'btn-outline-secondary'
                "
            >
                <Clock :size="15" aria-hidden="true" />
                <span>Fichaje PWA</span>
            </Link>
        </nav>

        <div class="d-flex align-items-center gap-2">
            <button
                v-if="deferredInstallPrompt"
                type="button"
                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 attendance-nav-btn"
                @click="triggerPwaInstall"
            >
                <Download :size="14" aria-hidden="true" />
                <span>Instalar PWA</span>
            </button>

            <span
                v-else-if="isStandaloneMode"
                class="badge text-bg-success"
            >
                Modo App Instalada
            </span>
        </div>
    </div>
</template>

<style scoped>
.attendance-nav-btn {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.attendance-nav-btn:focus-visible {
    outline: 2px solid var(--bs-primary);
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
    .attendance-nav-btn {
        transition: none;
    }
}
</style>
