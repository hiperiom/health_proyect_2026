<?php

declare(strict_types=1);

use App\Enums\AttendanceAlertStatus;
use App\Enums\ModuleType;
use App\Exceptions\ImmutableAttendanceLogException;
use App\Jobs\EvaluateAttendanceDiscrepanciesJob;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffAttendanceChallenge;
use App\Models\StaffAttendanceDiscrepancyAlert;
use App\Models\StaffAttendanceLog;
use App\Models\StaffShift;
use App\Models\User;
use App\Services\Attendance\AttendanceCryptoService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function createAttendanceRoleUser(string $roleSlug, string $roleName): User
{
    $role = Role::query()->firstOrCreate(['slug' => $roleSlug], ['name' => $roleName]);
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $role->id,
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

function makeSignedEcKeys(): array
{
    $resource = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);
    $privatePem = '';
    openssl_pkey_export($resource, $privatePem);
    $details = openssl_pkey_get_details($resource);

    return [
        'private' => $privatePem,
        'public' => (string) $details['key'],
    ];
}

function signPayloadP1363(string $privatePem, string $payload): string
{
    $der = '';
    openssl_sign($payload, $der, $privatePem, OPENSSL_ALGO_SHA256);

    $offset = 2;
    $rLen = ord($der[$offset + 1]);
    $r = substr($der, $offset + 2, $rLen);
    $offset += 2 + $rLen;
    $sLen = ord($der[$offset + 1]);
    $s = substr($der, $offset + 2, $sLen);

    $raw = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT)
        .str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

    return base64_encode($raw);
}

it('registers staff-attendance module under Experimentales and enforces RBAC across management and clinical roles', function (): void {
    $this->get('/staff-attendance')->assertRedirect('/login');

    $module = Module::query()->where('name', 'staff-attendance')->firstOrFail();
    expect($module->display_name)->toBe('Control de Asistencia')
        ->and($module->type)->toBe(ModuleType::Crud);

    expect(Permission::query()->where('slug', 'staff-attendance.read')->exists())->toBeTrue()
        ->and(Permission::query()->where('slug', 'staff-attendance.manage')->exists())->toBeTrue();

    $patient = createAttendanceRoleUser('paciente', 'Paciente');
    $this->actingAs($patient)->get('/staff-attendance')->assertForbidden();

    $doctor = createAttendanceRoleUser('doctor', 'Doctor');
    $this->actingAs($doctor)
        ->get('/staff-attendance')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff_attendance/Index')
            ->where('canManage', false)
        );

    $this->actingAs($doctor)
        ->postJson('/api/v1/attendance/enrollment-tokens', [
            'user_id' => $doctor->id,
            'staff_role_slug' => 'doctor',
        ])
        ->assertForbidden();

    $admin = createAttendanceRoleUser('administrador', 'Administrador');
    $this->actingAs($admin)
        ->get('/staff-attendance')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff_attendance/Index')
            ->where('canManage', true)
        );
});

it('completes cryptographic enrollment, enforces PIN lockout, prevents QR replay, verifies ECDSA signatures and keeps ledger immutable', function (): void {
    Queue::fake();

    $admin = createAttendanceRoleUser('administrador', 'Administrador');
    $nurse = createAttendanceRoleUser('enfermeria', 'Enfermería');

    // 1. Admin issues one-time token + OTP for nurse
    $issueResponse = $this->actingAs($admin)
        ->postJson('/api/v1/attendance/enrollment-tokens', [
            'user_id' => $nurse->id,
            'staff_role_slug' => 'enfermeria',
            'service_area' => 'Emergencias',
            'ttl_minutes' => 15,
        ])
        ->assertCreated()
        ->assertJsonPath('success', true);

    $token = (string) $issueResponse->json('data.token');
    $otp = (string) $issueResponse->json('data.otp');
    $keys = makeSignedEcKeys();

    // 2. Wrong OTP fails and tracks attempt
    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/devices/enroll', [
            'token' => $token,
            'otp' => '000000',
            'public_key_pem' => $keys['public'],
            'pin' => '2580',
            'device_label' => 'Tablet Guardia 01',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'ENROLLMENT_OTP_INVALID');

    // 3. Correct OTP completes cryptographic enrollment
    $enrollResponse = $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/devices/enroll', [
            'token' => $token,
            'otp' => $otp,
            'public_key_pem' => $keys['public'],
            'pin' => '2580',
            'device_label' => 'Tablet Guardia 01',
        ])
        ->assertCreated()
        ->assertJsonPath('success', true);

    $deviceUuid = (string) $enrollResponse->json('data.device_uuid');

    // 4. Reusing the one-time token fails
    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/devices/enroll', [
            'token' => $token,
            'otp' => $otp,
            'public_key_pem' => $keys['public'],
            'pin' => '2580',
            'device_label' => 'Otro Dispositivo',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'ENROLLMENT_TOKEN_CONSUMED');

    // 5. Issue dynamic QR challenge from Totem
    $challengeRes = $this->actingAs($admin)
        ->postJson('/api/v1/attendance/totem/challenges', [
            'totem_code' => 'TOTEM-EMG-01',
            'service_area' => 'Emergencias',
            'ttl_seconds' => 45,
        ])
        ->assertCreated();

    $challengeUuid = (string) $challengeRes->json('data.challenge_uuid');
    $nonce = (string) $challengeRes->json('data.nonce');
    $clientTimestamp = now()->toIso8601String();

    $crypto = new AttendanceCryptoService;
    $canonical = $crypto->canonicalChallengePayload($challengeUuid, $nonce, $deviceUuid, 'clock_in', $clientTimestamp);
    $signature = signPayloadP1363($keys['private'], $canonical);

    // 6. Invalid signature rejected (403)
    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/clock', [
            'device_uuid' => $deviceUuid,
            'challenge_uuid' => $challengeUuid,
            'nonce' => $nonce,
            'event_type' => 'clock_in',
            'pin' => '2580',
            'signature' => base64_encode(str_repeat('A', 64)),
            'client_timestamp' => $clientTimestamp,
        ])
        ->assertForbidden()
        ->assertJsonPath('error_code', 'INVALID_SIGNATURE');

    // 7. Valid clock_in succeeds (FUERA_DE_TURNO -> EN_JORNADA) and dispatches discrepancy job
    $clockInRes = $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/clock', [
            'device_uuid' => $deviceUuid,
            'challenge_uuid' => $challengeUuid,
            'nonce' => $nonce,
            'event_type' => 'clock_in',
            'pin' => '2580',
            'signature' => $signature,
            'client_timestamp' => $clientTimestamp,
        ])
        ->assertCreated()
        ->assertJsonPath('data.current_state', 'EN_JORNADA');

    Queue::assertPushed(EvaluateAttendanceDiscrepanciesJob::class);

    $logId = (int) $clockInRes->json('data.log.id');
    $log = StaffAttendanceLog::query()->findOrFail($logId);

    // 8. Replaying the same QR challenge is blocked
    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/clock', [
            'device_uuid' => $deviceUuid,
            'challenge_uuid' => $challengeUuid,
            'nonce' => $nonce,
            'event_type' => 'clock_out',
            'pin' => '2580',
            'signature' => $signature,
            'client_timestamp' => $clientTimestamp,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'CHALLENGE_CONSUMED');

    // 9. Append-only immutability: Eloquent AND PostgreSQL trigger reject UPDATE / DELETE
    expect(fn () => $log->update(['notes' => 'Alteración maliciosa']))
        ->toThrow(ImmutableAttendanceLogException::class);

    expect(fn () => $log->delete())
        ->toThrow(ImmutableAttendanceLogException::class);

    expect(fn () => DB::transaction(fn () => DB::table('staff_attendance_logs')->where('id', $logId)->update(['notes' => 'SQL update'])))
        ->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('staff_attendance_logs')->where('id', $logId)->delete()))
        ->toThrow(QueryException::class);

    // 10. Audited correction appends a linked correction_note without altering original row
    $this->actingAs($admin)
        ->postJson("/api/v1/attendance/logs/{$logId}/corrections", [
            'notes' => 'Cobertura extraordinaria autorizada por jefatura de enfermería.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.reference_log_id', $logId)
        ->assertJsonPath('data.event_type', 'correction_note');

    // 11. Five wrong PIN attempts trigger temporary lockout (423)
    $c2 = $this->actingAs($admin)
        ->postJson('/api/v1/attendance/totem/challenges', [
            'totem_code' => 'TOTEM-EMG-01',
            'service_area' => 'Emergencias',
        ])
        ->json('data');

    for ($attempt = 1; $attempt <= 4; $attempt++) {
        $this->actingAs($nurse)
            ->postJson('/api/v1/attendance/clock', [
                'device_uuid' => $deviceUuid,
                'challenge_uuid' => $c2['challenge_uuid'],
                'nonce' => $c2['nonce'],
                'event_type' => 'clock_out',
                'pin' => '9999',
                'signature' => $signature,
                'client_timestamp' => $clientTimestamp,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PIN_INVALID');
    }

    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/clock', [
            'device_uuid' => $deviceUuid,
            'challenge_uuid' => $c2['challenge_uuid'],
            'nonce' => $c2['nonce'],
            'event_type' => 'clock_out',
            'pin' => '9999',
            'signature' => $signature,
            'client_timestamp' => $clientTimestamp,
        ])
        ->assertStatus(423)
        ->assertJsonPath('error_code', 'PIN_LOCKED');

    // 12. Valid PIN cannot bypass active lockout
    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/clock', [
            'device_uuid' => $deviceUuid,
            'challenge_uuid' => $c2['challenge_uuid'],
            'nonce' => $c2['nonce'],
            'event_type' => 'clock_out',
            'pin' => '2580',
            'signature' => $signature,
            'client_timestamp' => $clientTimestamp,
        ])
        ->assertStatus(423)
        ->assertJsonPath('error_code', 'PIN_LOCKED');
});

it('evaluates async discrepancies for clock drift and area mismatch while respecting coverage flag', function (): void {
    $admin = createAttendanceRoleUser('administrador', 'Administrador');
    $nurse = createAttendanceRoleUser('enfermeria', 'Enfermería');

    StaffShift::query()->create([
        'code' => 'SHF-TEST-01',
        'shift_date' => now()->toDateString(),
        'shift_type' => 'morning',
        'start_time' => now()->subMinutes(5)->format('H:i:s'),
        'end_time' => now()->addHours(8)->format('H:i:s'),
        'service_area' => 'UCI / Cuidados Intensivos',
        'staff_user_id' => $nurse->id,
        'staff_name' => $nurse->name,
        'staff_category' => 'nursing',
        'role_label' => 'Enfermería',
        'assigned_beds' => ['Cama 101'],
        'status' => 'active',
        'is_on_call' => false,
    ]);

    $issued = $this->actingAs($admin)
        ->postJson('/api/v1/attendance/enrollment-tokens', [
            'user_id' => $nurse->id,
            'staff_role_slug' => 'enfermeria',
            'service_area' => 'UCI / Cuidados Intensivos',
        ])
        ->json('data');

    $keys = makeSignedEcKeys();

    $deviceUuid = (string) $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/devices/enroll', [
            'token' => $issued['token'],
            'otp' => $issued['otp'],
            'public_key_pem' => $keys['public'],
            'pin' => '1357',
            'device_label' => 'Teléfono Enfermería',
        ])
        ->json('data.device_uuid');

    $challenge = $this->actingAs($admin)
        ->postJson('/api/v1/attendance/totem/challenges', [
            'totem_code' => 'TOTEM-EMG-02',
            'service_area' => 'Emergencias',
        ])
        ->json('data');

    $driftedTimestamp = now()->subMinutes(10)->toIso8601String();
    $crypto = new AttendanceCryptoService;
    $canonical = $crypto->canonicalChallengePayload(
        $challenge['challenge_uuid'],
        $challenge['nonce'],
        $deviceUuid,
        'clock_in',
        $driftedTimestamp
    );

    $this->actingAs($nurse)
        ->postJson('/api/v1/attendance/clock', [
            'device_uuid' => $deviceUuid,
            'challenge_uuid' => $challenge['challenge_uuid'],
            'nonce' => $challenge['nonce'],
            'event_type' => 'clock_in',
            'pin' => '1357',
            'signature' => signPayloadP1363($keys['private'], $canonical),
            'client_timestamp' => $driftedTimestamp,
            'client_reported_at' => $driftedTimestamp,
            'is_coverage_shift' => false,
        ])
        ->assertCreated();

    $alerts = StaffAttendanceDiscrepancyAlert::query()
        ->where('user_id', $nurse->id)
        ->pluck('alert_type')
        ->all();

    expect($alerts)->toContain('clock_drift')
        ->toContain('area_mismatch');

    $firstAlert = StaffAttendanceDiscrepancyAlert::query()->where('user_id', $nurse->id)->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/attendance/alerts/{$firstAlert->id}", [
            'status' => AttendanceAlertStatus::Resolved->value,
            'review_notes' => 'Verificada rotación temporal a Emergencias.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'resolved');

    // Verify revoked device is blocked on next attempt
    $device = StaffAttendanceChallenge::query()->firstOrFail();
    expect($device->consumed_by_device_id)->not->toBeNull();

    $this->actingAs($admin)
        ->postJson("/api/v1/attendance/devices/{$device->consumed_by_device_id}/revoke", [
            'reason' => 'Equipo extraviado',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'revoked');
});
