<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\TotemChallengeServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\IssueTotemChallengeRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AttendanceTotemController extends Controller
{
    public function __construct(
        private readonly TotemChallengeServiceInterface $challengeService,
    ) {}

    public function issueChallenge(IssueTotemChallengeRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $challenge = $this->challengeService->issueChallenge(
            actor: $actor,
            totemCode: (string) $request->validated('totem_code'),
            serviceArea: (string) $request->validated('service_area'),
            healthCenterId: $request->validated('health_center_id') !== null
                ? (int) $request->validated('health_center_id')
                : $actor->active_health_center_id,
            ambulatoryId: $request->validated('ambulatory_id') !== null
                ? (int) $request->validated('ambulatory_id')
                : $actor->active_ambulatory_id,
            serverIp: $request->ip(),
            ttlSeconds: (int) ($request->validated('ttl_seconds') ?? 45),
        );

        $qrPayload = [
            'v' => 1,
            'challenge_uuid' => $challenge->challenge_uuid,
            'nonce' => $challenge->nonce,
            'totem_code' => $challenge->totem_code,
            'service_area' => $challenge->service_area,
            'issued_at' => $challenge->issued_at->toIso8601String(),
            'expires_at' => $challenge->expires_at->toIso8601String(),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'challenge_uuid' => $challenge->challenge_uuid,
                'nonce' => $challenge->nonce,
                'totem_code' => $challenge->totem_code,
                'service_area' => $challenge->service_area,
                'issued_at' => $challenge->issued_at->toIso8601String(),
                'expires_at' => $challenge->expires_at->toIso8601String(),
                'ttl_seconds' => max(1, (int) now()->diffInSeconds($challenge->expires_at, false)),
                'qr_json' => json_encode($qrPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ],
        ], 201);
    }
}
