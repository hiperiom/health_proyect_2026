import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import type { ComputedRef } from 'vue';

const DEFAULT_APP_NAME = import.meta.env.VITE_APP_NAME || 'MedicAraguaney';
const currentAppName = ref<string>(DEFAULT_APP_NAME);

function normalizeAppName(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    const trimmed = value.trim();

    return trimmed !== '' ? trimmed : null;
}

function updateDocumentTitleBrand(
    previousName: string,
    nextName: string,
): void {
    if (typeof document === 'undefined' || previousName === nextName) {
        return;
    }

    const title = document.title;

    if (!title) {
        document.title = nextName;

        return;
    }

    if (title === previousName) {
        document.title = nextName;

        return;
    }

    const suffix = ` - ${previousName}`;

    if (title.endsWith(suffix)) {
        document.title = `${title.slice(0, -suffix.length)} - ${nextName}`;
    }
}

export function setInitialAppName(name?: unknown): void {
    const normalized = normalizeAppName(name);

    if (normalized) {
        currentAppName.value = normalized;
    }
}

export function getCurrentAppName(): string {
    return currentAppName.value || DEFAULT_APP_NAME;
}

export function bootstrapAppNameFromInertia(): void {
    const page = usePage<{ name?: string }>();

    watch(
        () => page.props.name,
        (nextRaw) => {
            const nextName = normalizeAppName(nextRaw);

            if (!nextName) {
                return;
            }

            const previousName = currentAppName.value;
            currentAppName.value = nextName;
            updateDocumentTitleBrand(previousName, nextName);
        },
        { immediate: true },
    );
}

export function useAppName(): { appName: ComputedRef<string> } {
    const page = usePage<{ name?: string }>();

    const appName = computed<string>(() => {
        return (
            normalizeAppName(page.props.name) ??
            normalizeAppName(currentAppName.value) ??
            DEFAULT_APP_NAME
        );
    });

    return {
        appName,
    };
}
