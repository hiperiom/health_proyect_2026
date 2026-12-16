<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\CompleteEnrollmentRequest;
use App\Http\Requests\Attendance\IssueEnrollmentTokenRequest;
use App\Models\StaffAttendanceDevice;
use App\Models\User;
use App\Services\Attendance\DeviceEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceEnrollmentController extends Controller
{
    public function __construct(
        private readonly DeviceEnrollmentService $enrollmentService,
    ) {}

    public function issueToken(IssueEnrollmentTokenRequest $request): JsonResponse
    {
        /** @var User $issuer */
        $issuer = $request->user();
        /** @var User $targetUser */
        $targetUser = User::query()->findOrFail((int) $request->validated('user_id'));

        $issued = $this->enrollmentService->issueToken(
            issuer: $issuer,
            targetUser: $targetUser,
            staffRoleSlug: (string) $request->validated('staff_role_slug'),
            serviceArea: $request->validated('service_area'),
            ttlMinutes: (int) ($request->validated('ttl_minutes') ?? 15),
        );

        return response()->json([
            'success' => true,
            'message' => 'Token y OTP de enrolamiento generados. Entrégalos de forma segura al colaborador.',
            'data' => [
                'id' => $issued['token_record']->id,
                'user_id' => $targetUser->id,
                'user_name' => $targetUser->name,
                'staff_role_slug' => $issued['token_record']->staff_role_slug,
                'service_area' => $issued['token_record']->service_area,
                'token' => $issued['plain_token'],
                'otp' => $issued['plain_otp'],
                'expires_at' => $issued['token_record']->expires_at->toIso8601String(),
            ],
        ], 201);
    }

    public function complete(CompleteEnrollmentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $device = $this->enrollmentService->completeEnrollment(
            user: $user,
            rawToken: (string) $request->validated('token'),
            otp: (string) $request->validated('otp'),
            publicKeyPem: (string) $request->validated('public_key_pem'),
            pin: (string) $request->validated('pin'),
            deviceLabel: (string) $request->validated('device_label'),
            serverIp: $request->ip(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo PWA enrolado criptográficamente.',
            'data' => [
                'device_uuid' => $device->device_uuid,
                'device_label' => $device->device_label,
                'fingerprint' => $device->public_key_fingerprint,
                'key_algorithm' => $device->key_algorithm,
                'staff_role_slug' => $device->staff_role_slug,
                'service_area' => $device->service_area,
                'enrolled_at' => $device->enrolled_at->toIso8601String(),
            ],
        ], 201);
    }

    public function revokeDevice(Request $request, StaffAttendanceDevice $device): JsonResponse
    {
        Gate::authorize('manageStaffAttendance');

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $revoked = $this->enrollmentService->revokeDevice(
            actor: $actor,
            device: $device,
            reason: (string) ($validated['reason'] ?? 'Revocado por administración de seguridad.'),
        );

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo revocado correctamente.',
            'data' => [
                'id' => $revoked->id,
                'device_uuid' => $revoked->device_uuid,
                'status' => $revoked->status,
                'revoked_at' => $revoked->revoked_at?->toIso8601String(),
                'revocation_reason' => $revoked->revocation_reason,
            ],
        ]);
    }
}
