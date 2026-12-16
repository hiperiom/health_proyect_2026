import type { Ref } from 'vue';

export type HybridScannerSource = 'hid' | 'camera';

export type HybridScanCallback = (
    code: string,
    source: HybridScannerSource,
) => void;

export interface UseHybridScannerOptions {
    readerElementId?: string;
    hidMaxIntervalMs?: number;
    hidMinLength?: number;
    duplicateCooldownMs?: number;
    enableHid?: boolean;
    onScanSuccess?: HybridScanCallback;
}

export interface UseHybridScannerReturn {
    isCameraActive: Ref<boolean>;
    cameraError: Ref<string | null>;
    isHidListening: Ref<boolean>;
    lastSource: Ref<HybridScannerSource | null>;
    startCamera: (elementId?: string) => Promise<void>;
    stopCamera: () => Promise<void>;
    onScanSuccess: (callback: HybridScanCallback) => () => void;
}

export declare function useHybridScanner(
    options?: UseHybridScannerOptions,
): UseHybridScannerReturn;
