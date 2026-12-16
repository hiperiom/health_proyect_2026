<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Exceptions\AttendanceDomainException;

final readonly class AttendanceCryptoService
{
    public function validatePublicKeyPem(string $pem): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($pem));
        $key = openssl_pkey_get_public($normalized);

        if ($key === false) {
            throw new AttendanceDomainException(
                'La clave pública enviada no tiene un formato PEM válido.',
                422,
                'INVALID_PUBLIC_KEY'
            );
        }

        $details = openssl_pkey_get_details($key);

        if (! is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC) {
            throw new AttendanceDomainException(
                'La clave pública del dispositivo debe ser una llave elíptica ECDSA P-256.',
                422,
                'INVALID_KEY_TYPE'
            );
        }

        $curveName = $details['ec']['curve_name'] ?? null;

        if ($curveName !== 'prime256v1') {
            throw new AttendanceDomainException(
                'La curva criptográfica del dispositivo debe ser NIST P-256 (prime256v1).',
                422,
                'INVALID_EC_CURVE'
            );
        }

        return $normalized;
    }

    public function fingerprintPublicKey(string $pem): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($pem));

        return hash('sha256', $normalized);
    }

    public function canonicalChallengePayload(
        string $challengeUuid,
        string $nonce,
        string $deviceUuid,
        string $eventType,
        string $clientTimestamp,
    ): string {
        return implode('|', [
            $challengeUuid,
            $nonce,
            $deviceUuid,
            $eventType,
            $clientTimestamp,
        ]);
    }

    public function verifyEcdsaSignature(
        string $publicKeyPem,
        string $payload,
        string $signatureBase64,
    ): bool {
        $rawSignature = base64_decode(trim($signatureBase64), true);

        if ($rawSignature === false || $rawSignature === '') {
            return false;
        }

        $key = openssl_pkey_get_public($publicKeyPem);

        if ($key === false) {
            return false;
        }

        // Web Crypto API outputs IEEE P1363 (64 bytes: r || s for P-256), whereas OpenSSL expects ASN.1 DER.
        $derSignature = strlen($rawSignature) === 64
            ? $this->p1363ToDer($rawSignature)
            : $rawSignature;

        return openssl_verify($payload, $derSignature, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function computeLogHash(?string $previousHash, array $fields): string
    {
        ksort($fields);
        $encoded = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash('sha256', ($previousHash ?? 'GENESIS').'|'.$encoded);
    }

    private function p1363ToDer(string $rawSignature): string
    {
        $r = $this->encodeDerInteger(substr($rawSignature, 0, 32));
        $s = $this->encodeDerInteger(substr($rawSignature, 32, 32));
        $sequence = $r.$s;

        return "\x30".chr(strlen($sequence)).$sequence;
    }

    private function encodeDerInteger(string $unsignedBytes): string
    {
        $trimmed = ltrim($unsignedBytes, "\x00");

        if ($trimmed === '') {
            $trimmed = "\x00";
        } elseif (ord($trimmed[0]) >= 0x80) {
            $trimmed = "\x00".$trimmed;
        }

        return "\x02".chr(strlen($trimmed)).$trimmed;
    }
}
