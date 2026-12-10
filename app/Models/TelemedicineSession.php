<?php

namespace App\Models;

use Database\Factories\TelemedicineSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TelemedicineSession extends Model
{
    /** @use HasFactory<TelemedicineSessionFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'openvidu_session_id',
        'invite_token',
        'doctor_user_id',
        'patient_user_id',
        'specialty_name',
        'reason',
        'status',
        'scheduled_at',
        'started_at',
        'ended_at',
        'clinical_notes',
        'vitals_snapshot',
        'medical_history_snapshot',
        'prescriptions',
        'lab_orders',
        'certificates',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'vitals_snapshot' => 'array',
            'medical_history_snapshot' => 'array',
            'prescriptions' => 'array',
            'lab_orders' => 'array',
            'certificates' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
    }

    public function isParticipant(User $user): bool
    {
        return (int) $user->id === (int) $this->doctor_user_id
            || (int) $user->id === (int) $this->patient_user_id;
    }

    protected static function booted(): void
    {
        static::creating(function (TelemedicineSession $session): void {
            if (! $session->invite_token) {
                $session->invite_token = Str::random(48);
            }
        });
    }

    public function ensureInviteToken(): string
    {
        if (! $this->invite_token) {
            $this->invite_token = Str::random(48);
            $this->save();
        }

        return $this->invite_token;
    }

    public function isAssignedDoctor(User $user): bool
    {
        return (int) $user->id === (int) $this->doctor_user_id;
    }
}
