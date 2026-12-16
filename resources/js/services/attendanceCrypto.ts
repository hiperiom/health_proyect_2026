const DB_NAME = 'medicalapp_staff_attendance_keystore';
const DB_VERSION = 1;
const STORE_NAME = 'device_keys';
const ACTIVE_BINDING_KEY = 'active_binding';

export interface StoredDeviceBinding {
    deviceUuid: string;
    deviceLabel: string;
    fingerprint: string;
    enrolledAt: string;
    privateKey: CryptoKey;
}

export interface DeviceBindingSummary {
    deviceUuid: string;
    deviceLabel: string;
    fingerprint: string;
    enrolledAt: string;
}

export function isWebCryptoAvailable(): boolean {
    if (typeof window === 'undefined' || typeof indexedDB === 'undefined') {
        return false;
    }

    return Boolean(window.crypto?.subtle);
}

function arrayBufferToBase64(buffer: ArrayBuffer): string {
    const bytes = new Uint8Array(buffer);
    let binary = '';

    for (let i = 0; i < bytes.byteLength; i++) {
        binary += String.fromCharCode(bytes[i]);
    }

    return btoa(binary);
}

function spkiToPem(spkiBuffer: ArrayBuffer): string {
    const base64 = arrayBufferToBase64(spkiBuffer);
    const lines = base64.match(/.{1,64}/g) ?? [base64];

    return `-----BEGIN PUBLIC KEY-----\n${lines.join('\n')}\n-----END PUBLIC KEY-----`;
}

function openKeystoreDb(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('IndexedDB no disponible en este navegador.'));

            return;
        }

        const request = indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = () => {
            const db = request.result;

            if (!db.objectStoreNames.contains(STORE_NAME)) {
                db.createObjectStore(STORE_NAME);
            }
        };

        request.onsuccess = () => {
            resolve(request.result);
        };

        request.onerror = () => {
            reject(request.error ?? new Error('No se pudo abrir IndexedDB.'));
        };
    });
}

export async function generateDeviceKeyPair(): Promise<{
    publicKeyPem: string;
    privateKey: CryptoKey;
}> {
    if (!isWebCryptoAvailable()) {
        throw new Error(
            'Web Crypto API (ECDSA P-256) requiere HTTPS o localhost.',
        );
    }

    const keyPair = await window.crypto.subtle.generateKey(
        {
            name: 'ECDSA',
            namedCurve: 'P-256',
        },
        false,
        ['sign', 'verify'],
    );

    const spki = await window.crypto.subtle.exportKey('spki', keyPair.publicKey);

    return {
        publicKeyPem: spkiToPem(spki),
        privateKey: keyPair.privateKey,
    };
}

export async function saveDeviceBinding(
    binding: StoredDeviceBinding,
): Promise<void> {
    const db = await openKeystoreDb();

    try {
        await new Promise<void>((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);

            store.put(binding, ACTIVE_BINDING_KEY);

            tx.oncomplete = () => {
                resolve();
            };

            tx.onerror = () => {
                reject(
                    tx.error ?? new Error('Error guardando la llave local.'),
                );
            };
        });
    } finally {
        db.close();
    }
}

export async function getDeviceBinding(): Promise<StoredDeviceBinding | null> {
    if (!isWebCryptoAvailable()) {
        return null;
    }

    const db = await openKeystoreDb();

    try {
        return await new Promise<StoredDeviceBinding | null>(
            (resolve, reject) => {
                const tx = db.transaction(STORE_NAME, 'readonly');
                const store = tx.objectStore(STORE_NAME);
                const request = store.get(ACTIVE_BINDING_KEY);

                request.onsuccess = () => {
                    const result = request.result as
                        | StoredDeviceBinding
                        | undefined;

                    if (
                        !result ||
                        typeof result.deviceUuid !== 'string' ||
                        !result.privateKey
                    ) {
                        resolve(null);

                        return;
                    }

                    resolve(result);
                };

                request.onerror = () => {
                    reject(
                        request.error ??
                            new Error('Error leyendo el llavero local.'),
                    );
                };
            },
        );
    } finally {
        db.close();
    }
}

export async function clearDeviceBinding(): Promise<void> {
    if (!isWebCryptoAvailable()) {
        return;
    }

    const db = await openKeystoreDb();

    try {
        await new Promise<void>((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);

            store.delete(ACTIVE_BINDING_KEY);

            tx.oncomplete = () => {
                resolve();
            };

            tx.onerror = () => {
                reject(
                    tx.error ?? new Error('Error limpiando el llavero local.'),
                );
            };
        });
    } finally {
        db.close();
    }
}

export function buildCanonicalChallengePayload(params: {
    challengeUuid: string;
    nonce: string;
    deviceUuid: string;
    eventType: string;
    clientTimestamp: string;
}): string {
    return [
        params.challengeUuid,
        params.nonce,
        params.deviceUuid,
        params.eventType,
        params.clientTimestamp,
    ].join('|');
}

export async function signChallengePayload(payload: string): Promise<string> {
    const binding = await getDeviceBinding();

    if (!binding) {
        throw new Error(
            'Este dispositivo aún no posee una clave privada enrolada.',
        );
    }

    const encoded = new TextEncoder().encode(payload);
    const signatureBuffer = await window.crypto.subtle.sign(
        {
            name: 'ECDSA',
            hash: { name: 'SHA-256' },
        },
        binding.privateKey,
        encoded,
    );

    return arrayBufferToBase64(signatureBuffer);
}
