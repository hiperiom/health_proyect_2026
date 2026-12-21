import { usePage } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import {
    index as notificationsIndex,
    read as notificationsRead,
    readAll as notificationsReadAll,
} from '@/routes/notifications';
import {
    destroy as pushSubscriptionsDestroy,
    store as pushSubscriptionsStore,
} from '@/routes/notifications/push';
import type {
    PatientNotificationItem,
    PatientNotificationPushState,
    PatientNotificationsPayload,
} from '@/types/notifications';

const POLL_INTERVAL_MS = 60_000;

const DEFAULT_PUSH_STATE: PatientNotificationPushState = {
    configured: false,
    vapidPublicKey: '',
    hasSubscription: false,
};

function readXsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    if (!match || !match[1]) {
        return null;
    }

    try {
        return decodeURIComponent(match[1]);
    } catch {
        return match[1];
    }
}

function readMetaCsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const token = document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content')
        ?.trim();

    return token || null;
}

function buildJsonHeaders(): Record<string, string> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const xsrf = readXsrfToken();

    if (xsrf) {
        headers['X-XSRF-TOKEN'] = xsrf;
    } else {
        const metaCsrf = readMetaCsrfToken();

        if (metaCsrf) {
            headers['X-CSRF-TOKEN'] = metaCsrf;
        }
    }

    return headers;
}

function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding)
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const rawData = window.atob(base64);
    const buffer = new ArrayBuffer(rawData.length);
    const outputArray = new Uint8Array(buffer);

    for (let i = 0; i < rawData.length; i += 1) {
        outputArray[i] = rawData.charCodeAt(i);
    }

    return outputArray;
}

function detectIosNonStandalone(): boolean {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return false;
    }

    const userAgent = navigator.userAgent || '';
    const isIosDevice =
        /iPad|iPhone|iPod/.test(userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    if (!isIosDevice) {
        return false;
    }

    const isStandalone =
        window.matchMedia?.('(display-mode: standalone)').matches ||
        Boolean((navigator as Navigator & { standalone?: boolean }).standalone);

    return !isStandalone;
}

function detectInsecureContext(): boolean {
    return typeof window !== 'undefined' && window.isSecureContext === false;
}

function hasMatchingApplicationServerKey(
    subscription: PushSubscription,
    expectedKey: Uint8Array,
): boolean {
    const currentBuffer = subscription.options?.applicationServerKey;

    if (!currentBuffer) {
        return true;
    }

    const currentKey = new Uint8Array(currentBuffer);

    if (currentKey.length !== expectedKey.length) {
        return false;
    }

    for (let i = 0; i < currentKey.length; i += 1) {
        if (currentKey[i] !== expectedKey[i]) {
            return false;
        }
    }

    return true;
}

function detectPushSupport(): boolean {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return false;
    }

    return (
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

export function usePatientNotifications() {
    const page = usePage<{
        patientNotifications?: PatientNotificationsPayload | null;
    }>();

    const items = ref<PatientNotificationItem[]>(
        page.props.patientNotifications?.items ?? [],
    );
    const unreadCount = ref<number>(
        page.props.patientNotifications?.unreadCount ?? 0,
    );
    const pushState = ref<PatientNotificationPushState>(
        page.props.patientNotifications?.push ?? { ...DEFAULT_PUSH_STATE },
    );

    const isRefreshing = ref(false);
    const isPushBusy = ref(false);
    const pushError = ref<string | null>(null);
    const pushSupported = ref(false);
    const isInsecureContext = ref(false);
    const isIosInstallRequired = ref(false);
    const permissionState = ref<NotificationPermission | 'unsupported'>(
        'unsupported',
    );
    const isDeviceSubscribed = ref(false);

    let pollTimer: number | null = null;

    function syncFromPayload(
        payload: PatientNotificationsPayload | null | undefined,
    ): void {
        if (!payload) {
            items.value = [];
            unreadCount.value = 0;
            pushState.value = { ...DEFAULT_PUSH_STATE };

            return;
        }

        items.value = Array.isArray(payload.items) ? payload.items : [];
        unreadCount.value = Number(payload.unreadCount ?? 0);
        pushState.value = {
            configured: Boolean(payload.push?.configured),
            vapidPublicKey: String(payload.push?.vapidPublicKey ?? ''),
            hasSubscription: Boolean(payload.push?.hasSubscription),
        };
    }

    watch(
        () => page.props.patientNotifications,
        (nextPayload) => {
            syncFromPayload(nextPayload);
        },
        { immediate: true },
    );

    async function syncDevicePushStatus(): Promise<void> {
        if (typeof window === 'undefined') {
            return;
        }

        isInsecureContext.value = detectInsecureContext();
        isIosInstallRequired.value = detectIosNonStandalone();
        pushSupported.value = !isInsecureContext.value && detectPushSupport();

        if (!pushSupported.value) {
            permissionState.value = 'unsupported';
            isDeviceSubscribed.value = false;

            return;
        }

        permissionState.value = Notification.permission;

        try {
            const registration =
                (await navigator.serviceWorker.getRegistration('/')) ??
                (await navigator.serviceWorker.getRegistration());

            if (!registration) {
                isDeviceSubscribed.value = false;

                return;
            }

            const existing = await registration.pushManager.getSubscription();
            isDeviceSubscribed.value = existing !== null;
        } catch {
            isDeviceSubscribed.value = false;
        }
    }

    async function refresh(): Promise<void> {
        if (typeof window === 'undefined' || isRefreshing.value) {
            return;
        }

        if (!page.props.patientNotifications) {
            return;
        }

        isRefreshing.value = true;

        try {
            const response = await fetch(notificationsIndex.url(), {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                return;
            }

            const data = (await response.json()) as PatientNotificationsPayload;
            syncFromPayload(data);
        } catch {
            // Silently ignore transient network issues during background polling.
        } finally {
            isRefreshing.value = false;
        }
    }

    async function markAsRead(id: string): Promise<void> {
        if (typeof window === 'undefined' || !id) {
            return;
        }

        const target = items.value.find((item) => item.id === id);

        if (!target || target.readAt !== null) {
            return;
        }

        const previousReadAt = target.readAt;
        const previousUnread = unreadCount.value;
        target.readAt = new Date().toISOString();
        unreadCount.value = Math.max(0, unreadCount.value - 1);

        try {
            const response = await fetch(notificationsRead.url(id), {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: buildJsonHeaders(),
            });

            if (!response.ok) {
                target.readAt = previousReadAt;
                unreadCount.value = previousUnread;

                return;
            }

            const data = (await response.json()) as {
                readAt?: string | null;
                unreadCount?: number;
            };
            target.readAt = data.readAt ?? target.readAt;

            if (typeof data.unreadCount === 'number') {
                unreadCount.value = data.unreadCount;
            }
        } catch {
            target.readAt = previousReadAt;
            unreadCount.value = previousUnread;
        }
    }

    async function markAllAsRead(): Promise<void> {
        if (typeof window === 'undefined' || unreadCount.value === 0) {
            return;
        }

        const nowIso = new Date().toISOString();
        const previousSnapshot = items.value.map((item) => ({
            id: item.id,
            readAt: item.readAt,
        }));
        const previousUnread = unreadCount.value;

        items.value = items.value.map((item) => ({
            ...item,
            readAt: item.readAt ?? nowIso,
        }));
        unreadCount.value = 0;

        try {
            const response = await fetch(notificationsReadAll.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: buildJsonHeaders(),
            });

            if (!response.ok) {
                const map = new Map(
                    previousSnapshot.map((entry) => [entry.id, entry.readAt]),
                );
                items.value = items.value.map((item) => ({
                    ...item,
                    readAt: map.get(item.id) ?? item.readAt,
                }));
                unreadCount.value = previousUnread;
            }
        } catch {
            const map = new Map(
                previousSnapshot.map((entry) => [entry.id, entry.readAt]),
            );
            items.value = items.value.map((item) => ({
                ...item,
                readAt: map.get(item.id) ?? item.readAt,
            }));
            unreadCount.value = previousUnread;
        }
    }

    async function enablePush(): Promise<boolean> {
        pushError.value = null;

        if (isInsecureContext.value) {
            pushError.value =
                'Las notificaciones push requieren una conexión segura (HTTPS) o abrir la app en localhost.';

            return false;
        }

        if (!pushSupported.value) {
            pushError.value = isIosInstallRequired.value
                ? 'Instala MedicAraguaney en la pantalla de inicio para activar alertas.'
                : 'Este navegador no admite notificaciones push.';

            return false;
        }

        if (!pushState.value.configured || !pushState.value.vapidPublicKey) {
            pushError.value =
                'Las notificaciones push aún no están configuradas en el servidor.';

            return false;
        }

        isPushBusy.value = true;

        try {
            const permission = await Notification.requestPermission();
            permissionState.value = permission;

            if (permission !== 'granted') {
                pushError.value =
                    'Permiso denegado. Puedes activarlo en la configuración del navegador.';

                return false;
            }

            await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            const readyRegistration = await navigator.serviceWorker.ready;

            const applicationServerKey = urlBase64ToUint8Array(
                pushState.value.vapidPublicKey,
            );
            let subscription =
                await readyRegistration.pushManager.getSubscription();

            if (
                subscription &&
                !hasMatchingApplicationServerKey(
                    subscription,
                    applicationServerKey,
                )
            ) {
                await subscription.unsubscribe().catch(() => false);
                subscription = null;
            }

            if (!subscription) {
                try {
                    subscription = await readyRegistration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey,
                    });
                } catch (subscribeError) {
                    if (
                        subscribeError instanceof Error &&
                        subscribeError.name === 'InvalidStateError'
                    ) {
                        const existing =
                            await readyRegistration.pushManager.getSubscription();
                        if (existing) {
                            await existing.unsubscribe().catch(() => false);
                        }
                        subscription =
                            await readyRegistration.pushManager.subscribe({
                                userVisibleOnly: true,
                                applicationServerKey,
                            });
                    } else {
                        throw subscribeError;
                    }
                }
            }

            const json = subscription.toJSON();
            const p256dh = json.keys?.p256dh?.trim() ?? '';
            const auth = json.keys?.auth?.trim() ?? '';

            if (!p256dh || !auth) {
                pushError.value =
                    'El navegador devolvió una suscripción push incompleta.';

                return false;
            }

            const response = await fetch(pushSubscriptionsStore.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: buildJsonHeaders(),
                body: JSON.stringify({
                    endpoint: subscription.endpoint,
                    keys: {
                        p256dh,
                        auth,
                    },
                    content_encoding: 'aes128gcm',
                }),
            });

            if (!response.ok) {
                if (response.status === 419) {
                    pushError.value =
                        'Tu sesión expiró. Recarga la página e inténtalo de nuevo.';
                } else if (response.status === 401 || response.status === 403) {
                    pushError.value =
                        'No tienes permisos para activar alertas en esta sesión.';
                } else if (response.status === 422) {
                    let message =
                        'La suscripción del navegador no fue aceptada por el servidor.';

                    try {
                        const body = (await response.json()) as {
                            message?: unknown;
                        };
                        if (
                            typeof body.message === 'string' &&
                            body.message.trim().length > 0
                        ) {
                            message = body.message.trim();
                        }
                    } catch {
                        // Use fallback validation error message.
                    }

                    pushError.value = message;
                } else {
                    pushError.value = `No se pudo registrar este dispositivo para recibir alertas (HTTP ${response.status}).`;
                }

                return false;
            }

            isDeviceSubscribed.value = true;
            pushState.value = {
                ...pushState.value,
                hasSubscription: true,
            };

            return true;
        } catch (error) {
            console.error('[PatientNotifications] Error al activar push:', error);
            const errorName = error instanceof Error ? error.name : '';

            switch (errorName) {
                case 'NotAllowedError':
                    pushError.value =
                        'Permiso denegado. Puedes activarlo en la configuración del navegador.';
                    break;
                case 'AbortError':
                    pushError.value =
                        'El servicio push del navegador rechazó el registro. Si usas Brave, habilita "Usar servicios de Google para mensajería push" en Configuración > Privacidad.';
                    break;
                case 'InvalidStateError':
                    pushError.value =
                        'La suscripción push anterior quedó en estado inválido. Recarga la página e inténtalo de nuevo.';
                    break;
                case 'SecurityError':
                    pushError.value =
                        'Las notificaciones push requieren una conexión segura (HTTPS o localhost).';
                    break;
                default:
                    pushError.value =
                        'Ocurrió un error al activar las notificaciones en este dispositivo.';
                    break;
            }

            return false;
        } finally {
            isPushBusy.value = false;
        }
    }

    async function disablePush(): Promise<boolean> {
        pushError.value = null;

        if (!pushSupported.value) {
            isDeviceSubscribed.value = false;

            return true;
        }

        isPushBusy.value = true;

        try {
            const registration =
                (await navigator.serviceWorker.getRegistration('/')) ??
                (await navigator.serviceWorker.getRegistration());
            const subscription = registration
                ? await registration.pushManager.getSubscription()
                : null;

            if (subscription) {
                const endpoint = subscription.endpoint;

                await fetch(pushSubscriptionsDestroy.url(), {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: buildJsonHeaders(),
                    body: JSON.stringify({ endpoint }),
                });

                await subscription.unsubscribe().catch(() => false);
            }

            isDeviceSubscribed.value = false;

            return true;
        } catch {
            pushError.value =
                'No se pudo desactivar las notificaciones en este dispositivo.';

            return false;
        } finally {
            isPushBusy.value = false;
        }
    }

    async function togglePush(): Promise<void> {
        if (isDeviceSubscribed.value) {
            await disablePush();

            return;
        }

        await enablePush();
    }

    function handleVisibilityChange(): void {
        if (document.visibilityState === 'visible') {
            void refresh();
            void syncDevicePushStatus();
        }
    }

    onMounted(() => {
        if (typeof window === 'undefined') {
            return;
        }

        void syncDevicePushStatus();

        pollTimer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void refresh();
            }
        }, POLL_INTERVAL_MS);

        document.addEventListener('visibilitychange', handleVisibilityChange);
    });

    onBeforeUnmount(() => {
        if (typeof window !== 'undefined' && pollTimer !== null) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }

        if (typeof document !== 'undefined') {
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
        }
    });

    const hasUnread = computed(() => unreadCount.value > 0);
    const pushStatusLabel = computed(() => {
        if (isDeviceSubscribed.value) {
            return 'Activadas en este dispositivo';
        }

        if (isIosInstallRequired.value) {
            return 'Añade la app a Inicio en iOS';
        }

        if (isInsecureContext.value) {
            return 'Requiere HTTPS o localhost';
        }

        if (permissionState.value === 'denied') {
            return 'Bloqueadas en el navegador';
        }

        if (!pushState.value.configured) {
            return 'Pendiente de configurar';
        }

        if (!pushSupported.value) {
            return 'No compatible en este navegador';
        }

        return 'Activar alertas en este dispositivo';
    });

    return {
        items,
        unreadCount,
        hasUnread,
        pushState,
        isRefreshing,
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
        enablePush,
        disablePush,
        togglePush,
    };
}
