import type { ComputedRef, MaybeRefOrGetter } from 'vue';
import { computed, onBeforeUnmount, ref, toValue, watchEffect } from 'vue';

export type FormProgressStage = 'empty' | 'initial' | 'progress' | 'complete';

export type FormProgressInput = {
    completed: number;
    total: number;
    label?: string;
};

export type FormProgressState = {
    active: boolean;
    completed: number;
    total: number;
    percentage: number;
    stage: FormProgressStage;
    label: string;
};

const DEFAULT_PROGRESS_LABEL = 'Campos obligatorios del formulario';

const IGNORED_CONTAINER_SELECTOR = [
    'header.app-header-bar',
    '[role="dialog"]',
    '[data-slot="dialog-content"]',
    '[data-slot="sheet-content"]',
    '.modal',
    '.offcanvas',
    '[role="search"]',
    '[data-form-progress="ignore"]',
].join(', ');

const REQUIRED_CONTROL_SELECTOR = [
    'input[required]',
    'select[required]',
    'textarea[required]',
    '[aria-required="true"]',
].join(', ');

const NON_VALUE_INPUT_TYPES = new Set([
    'hidden',
    'search',
    'submit',
    'button',
    'reset',
    'image',
]);

const explicitRegistration = ref<{
    id: number;
    input: FormProgressInput;
} | null>(null);
const autoProgress = ref<FormProgressInput | null>(null);

let nextRegistrationId = 0;

export function calculateFormProgressPercentage(
    completed: number,
    total: number,
): number {
    if (!Number.isFinite(total) || total <= 0) {
        return 0;
    }

    const safeTotal = Math.max(0, Math.floor(total));

    if (safeTotal === 0) {
        return 0;
    }

    const rawCompleted = Number.isFinite(completed) ? Math.floor(completed) : 0;
    const safeCompleted = Math.min(safeTotal, Math.max(0, rawCompleted));

    return Math.round((safeCompleted / safeTotal) * 100);
}

export function resolveFormProgressStage(
    percentage: number,
    total: number,
): FormProgressStage {
    if (total <= 0 || percentage <= 0) {
        return 'empty';
    }

    if (percentage >= 100) {
        return 'complete';
    }

    if (percentage >= 40) {
        return 'progress';
    }

    return 'initial';
}

function isElementHiddenOrDisabled(el: Element): boolean {
    if (el.hasAttribute('disabled') || el.getAttribute('aria-disabled') === 'true') {
        return true;
    }

    if (el.closest('[hidden], .d-none, [aria-hidden="true"]') !== null) {
        return true;
    }

    if (
        typeof HTMLElement !== 'undefined' &&
        el instanceof HTMLElement &&
        el.hidden
    ) {
        return true;
    }

    return false;
}

function isControlCompleted(el: Element): boolean {
    if (typeof HTMLInputElement !== 'undefined' && el instanceof HTMLInputElement) {
        const type = el.type.toLowerCase();

        if (type === 'checkbox') {
            return el.checked;
        }

        if (type === 'file') {
            return (el.files?.length ?? 0) > 0;
        }

        return el.value.trim().length > 0 && el.validity.valid;
    }

    if (
        typeof HTMLSelectElement !== 'undefined' &&
        el instanceof HTMLSelectElement
    ) {
        return el.value.trim().length > 0 && el.validity.valid;
    }

    if (
        typeof HTMLTextAreaElement !== 'undefined' &&
        el instanceof HTMLTextAreaElement
    ) {
        return el.value.trim().length > 0 && el.validity.valid;
    }

    return (
        el.getAttribute('aria-checked') === 'true' ||
        el.getAttribute('data-state') === 'checked' ||
        (el.getAttribute('data-value') ?? '').trim().length > 0
    );
}

function isEligibleForm(form: HTMLFormElement): boolean {
    if (form.closest(IGNORED_CONTAINER_SELECTOR) !== null) {
        return false;
    }

    if (isElementHiddenOrDisabled(form)) {
        return false;
    }

    const trackingMode = form.getAttribute('data-form-progress');

    if (trackingMode === 'ignore') {
        return false;
    }

    const method = (form.getAttribute('method') ?? 'get').toLowerCase();

    if (method === 'get' && trackingMode !== 'track') {
        return false;
    }

    return true;
}

export function computeDomFormProgress(
    root: ParentNode,
): FormProgressInput | null {
    const forms = Array.from(root.querySelectorAll('form'));
    let total = 0;
    let completed = 0;
    const processedRadioGroups = new Set<string>();

    forms.forEach((form, formIndex) => {
        if (!isEligibleForm(form)) {
            return;
        }

        const controls = Array.from(
            form.querySelectorAll(REQUIRED_CONTROL_SELECTOR),
        );

        controls.forEach((control, controlIndex) => {
            if (control.closest(IGNORED_CONTAINER_SELECTOR) !== null) {
                return;
            }

            if (isElementHiddenOrDisabled(control)) {
                return;
            }

            if (
                typeof HTMLInputElement !== 'undefined' &&
                control instanceof HTMLInputElement
            ) {
                const inputType = control.type.toLowerCase();

                if (NON_VALUE_INPUT_TYPES.has(inputType)) {
                    return;
                }

                if (inputType === 'radio') {
                    const groupName = control.name.trim();
                    const groupKey = groupName
                        ? `${formIndex}:${groupName}`
                        : `${formIndex}:__unnamed_${controlIndex}`;

                    if (processedRadioGroups.has(groupKey)) {
                        return;
                    }

                    processedRadioGroups.add(groupKey);
                    total += 1;

                    if (groupName) {
                        const groupRadios = Array.from(
                            form.querySelectorAll('input[type="radio"]'),
                        ).filter(
                            (radio): radio is HTMLInputElement =>
                                radio instanceof HTMLInputElement &&
                                radio.name === control.name &&
                                !isElementHiddenOrDisabled(radio),
                        );

                        if (groupRadios.some((radio) => radio.checked)) {
                            completed += 1;
                        }
                    } else if (control.checked) {
                        completed += 1;
                    }

                    return;
                }
            }

            total += 1;

            if (isControlCompleted(control)) {
                completed += 1;
            }
        });
    });

    if (total <= 0) {
        return null;
    }

    return {
        completed,
        total,
        label: DEFAULT_PROGRESS_LABEL,
    };
}

export function useRegisterFormProgress(
    source: MaybeRefOrGetter<FormProgressInput | null>,
): void {
    const id = ++nextRegistrationId;

    watchEffect(() => {
        const input = toValue(source);

        if (input && input.total > 0) {
            explicitRegistration.value = { id, input };
        } else if (explicitRegistration.value?.id === id) {
            explicitRegistration.value = null;
        }
    });

    onBeforeUnmount(() => {
        if (explicitRegistration.value?.id === id) {
            explicitRegistration.value = null;
        }
    });
}

export function setAutoFormProgress(input: FormProgressInput | null): void {
    autoProgress.value = input && input.total > 0 ? input : null;
}

export function resetFormProgress(): void {
    explicitRegistration.value = null;
    autoProgress.value = null;
}

export function useFormProgressState(): {
    formProgress: ComputedRef<FormProgressState>;
    setAutoFormProgress: (input: FormProgressInput | null) => void;
    resetFormProgress: () => void;
} {
    const formProgress = computed<FormProgressState>(() => {
        const activeInput =
            explicitRegistration.value?.input ?? autoProgress.value;

        if (!activeInput || activeInput.total <= 0) {
            return {
                active: false,
                completed: 0,
                total: 0,
                percentage: 0,
                stage: 'empty',
                label: DEFAULT_PROGRESS_LABEL,
            };
        }

        const safeTotal = Math.max(0, Math.floor(activeInput.total));
        const safeCompleted = Math.min(
            safeTotal,
            Math.max(0, Math.floor(activeInput.completed)),
        );
        const percentage = calculateFormProgressPercentage(
            safeCompleted,
            safeTotal,
        );
        const stage = resolveFormProgressStage(percentage, safeTotal);

        return {
            active: safeTotal > 0,
            completed: safeCompleted,
            total: safeTotal,
            percentage,
            stage,
            label: activeInput.label?.trim() || DEFAULT_PROGRESS_LABEL,
        };
    });

    return {
        formProgress,
        setAutoFormProgress,
        resetFormProgress,
    };
}
