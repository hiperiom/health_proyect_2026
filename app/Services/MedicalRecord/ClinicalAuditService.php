<?php

declare(strict_types=1);

namespace App\Services\MedicalRecord;

use App\Contracts\ClinicalAuditServiceInterface;
use App\Models\ClinicalAuditLog;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ClinicalAuditService implements ClinicalAuditServiceInterface
{
    /**
     * Keys stripped from `context_summary` to avoid persisting raw sensitive payloads.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'token',
        'secret',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'content',
        'epicrisis',
        'operative_note',
        'result_summary',
    ];

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?MedicalRecord $record = null,
        ?int $encounterId = null,
        ?Model $auditable = null,
        ?User $actor = null,
        array $context = [],
    ): ClinicalAuditLog {
        $resolvedActor = $actor ?? (Auth::user() instanceof User ? Auth::user() : null);
        $roleSlug = null;

        if ($resolvedActor !== null) {
            $resolvedActor->loadMissing('activeRole');
            $roleSlug = ($resolvedActor->activeRole ?? $resolvedActor->primaryRole())?->slug;
        }

        $request = request();
        $sanitizedContext = $this->sanitizeContext($context);

        $logPayload = [
            'medical_record_id' => $record?->id,
            'clinical_episode_id' => $encounterId,
            'auditable_type' => $auditable !== null ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'user_id' => $resolvedActor?->id,
            'role_slug' => $roleSlug,
            'action' => mb_substr($action, 0, 50),
            'context_summary' => $sanitizedContext !== [] ? $sanitizedContext : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'occurred_at' => now(),
        ];

        Log::channel('security')->info("ehr.{$action}", [
            'actor_id' => $logPayload['user_id'],
            'actor_role' => $logPayload['role_slug'],
            'medical_record_id' => $logPayload['medical_record_id'],
            'clinical_episode_id' => $logPayload['clinical_episode_id'],
            'auditable_type' => $logPayload['auditable_type'],
            'auditable_id' => $logPayload['auditable_id'],
            'ip' => $logPayload['ip_address'],
        ]);

        if (! Schema::hasTable('clinical_audit_logs')) {
            return new ClinicalAuditLog($logPayload);
        }

        return ClinicalAuditLog::query()->create($logPayload);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $clean[$key] = '[redacted]';

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizeContext($value);

                continue;
            }

            $clean[$key] = is_string($value) ? mb_substr($value, 0, 240) : $value;
        }

        return $clean;
    }
}
