<?php

declare(strict_types=1);

use App\Enums\AttendanceEventType;
use App\Enums\AttendanceShiftState;
use App\Exceptions\AttendanceDomainException;
use App\Services\Attendance\AttendanceCryptoService;
use App\Services\Attendance\AttendanceStateMachine;
use App\Services\Attendance\RoleAttendancePolicyResolver;

function generateTestEcKeyPair(): array
{
    $resource = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);

    expect($resource)->not->toBeFalse();

    $privatePem = '';
    openssl_pkey_export($resource, $privatePem);
    $details = openssl_pkey_get_details($resource);

    return [
        'private' => $privatePem,
        'public' => (string) $details['key'],
    ];
}

function derToP1363(string $der): string
{
    $offset = 2;
    $rLen = ord($der[$offset + 1]);
    $r = substr($der, $offset + 2, $rLen);
    $offset += 2 + $rLen;

    $sLen = ord($der[$offset + 1]);
    $s = substr($der, $offset + 2, $sLen);

    $rPad = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $sPad = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

    return $rPad.$sPad;
}

it('validates ECDSA P-256 public keys and verifies Web Crypto P1363 signatures', function (): void {
    $crypto = new AttendanceCryptoService;
    $keys = generateTestEcKeyPair();

    $validatedPem = $crypto->validatePublicKeyPem($keys['public']);
    expect($validatedPem)->toContain('BEGIN PUBLIC KEY');

    $payload = $crypto->canonicalChallengePayload(
        '11111111-1111-4111-8111-111111111111',
        'nonce-abc-123',
        '22222222-2222-4222-8222-222222222222',
        'clock_in',
        '2026-12-15T18:00:00Z'
    );

    $derSignature = '';
    openssl_sign($payload, $derSignature, $keys['private'], OPENSSL_ALGO_SHA256);
    $p1363Base64 = base64_encode(derToP1363($derSignature));

    expect($crypto->verifyEcdsaSignature($validatedPem, $payload, $p1363Base64))->toBeTrue()
        ->and($crypto->verifyEcdsaSignature($validatedPem, $payload.'|tampered', $p1363Base64))->toBeFalse();
});

it('enforces valid attendance shift state machine transitions', function (): void {
    $machine = new AttendanceStateMachine;

    $s1 = $machine->transition(AttendanceShiftState::FueraDeTurno, AttendanceEventType::ClockIn);
    expect($s1)->toBe(AttendanceShiftState::EnJornada);

    $s2 = $machine->transition($s1, AttendanceEventType::PauseStart);
    expect($s2)->toBe(AttendanceShiftState::EnPausa);

    $s3 = $machine->transition($s2, AttendanceEventType::PauseEnd);
    expect($s3)->toBe(AttendanceShiftState::EnJornada);

    $s4 = $machine->transition($s3, AttendanceEventType::ClockOut);
    expect($s4)->toBe(AttendanceShiftState::Finalizada);

    $s5 = $machine->transition($s4, AttendanceEventType::ClockIn);
    expect($s5)->toBe(AttendanceShiftState::EnJornada);

    expect(fn () => $machine->transition(AttendanceShiftState::FueraDeTurno, AttendanceEventType::ClockOut))
        ->toThrow(AttendanceDomainException::class);

    expect(fn () => $machine->transition(AttendanceShiftState::EnPausa, AttendanceEventType::PauseStart))
        ->toThrow(AttendanceDomainException::class);
});

it('resolves role-specific clinical policies across doctors, nursing, assistance, and management', function (): void {
    $resolver = new RoleAttendancePolicyResolver;

    $doctor = $resolver->forRole('doctor');
    $nurse = $resolver->forRole('enfermeria');
    $manager = $resolver->forRole('administrador');

    expect($doctor['maxShiftHours'])->toBe(24)
        ->and($doctor['enforceServiceArea'])->toBeFalse()
        ->and($nurse['enforceServiceArea'])->toBeTrue()
        ->and($nurse['maxShiftHours'])->toBe(14)
        ->and($manager['enforceScheduledShift'])->toBeFalse();
});
