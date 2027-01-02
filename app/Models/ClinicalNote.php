<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $note_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $appointment_booking_id
 * @property ClinicalNoteType $note_type
 * @property string $title
 * @property int|null $medical_specialty_id
 * @property int|null $doctor_id
 * @property int|null $ambulatory_id
 * @property string|null $subjective
 * @property string|null $objective
 * @property string|null $assessment
 * @property string|null $plan
 * @property string $coding_system
 * @property string|null $diagnosis_code
 * @property string|null $diagnosis_name
 * @property array<int, array<string, mixed>>|null $secondary_diagnoses
 * @property array<string, mixed>|null $structured_payload
 * @property ClinicalRecordStatus $status
 * @property ClinicalVisibility $visibility
 * @property int|null $author_user_id
 * @property string|null $author_role_slug
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 * @property Carbon|null $occurred_at
 */
#[Fillable([
    'note_code',
    'medical_record_id',
    'clinical_episode_id',
    'appointment_booking_id',
    'note_type',
    'title',
    'medical_specialty_id',
    'doctor_id',
    'ambulatory_id',
    'subjective',
    'objective',
    'assessment',
    'plan',
    'coding_system',
    'diagnosis_code',
    'diagnosis_name',
    'secondary_diagnoses',
    'structured_payload',
    'status',
    'visibility',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
    'occurred_at',
])]
class ClinicalNote extends Model
{
    use ClinicallyImmutable;

    protected $table = 'clinical_notes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'appointment_booking_id' => 'integer',
            'medical_specialty_id' => 'integer',
            'doctor_id' => 'integer',
            'ambulatory_id' => 'integer',
            'note_type' => ClinicalNoteType::class,
            'secondary_diagnoses' => 'array',
            'structured_payload' => 'array',
            'status' => ClinicalRecordStatus::class,
            'visibility' => ClinicalVisibility::class,
            'author_user_id' => 'integer',
            'signed_by_user_id' => 'integer',
            'signed_at' => 'datetime',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MedicalRecord, $this>
     */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    /**
     * @return BelongsTo<ClinicalEpisode, $this>
     */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(ClinicalEpisode::class, 'clinical_episode_id');
    }

    /**
     * @return BelongsTo<AppointmentBooking, $this>
     */
    public function appointmentBooking(): BelongsTo
    {
        return $this->belongsTo(AppointmentBooking::class);
    }

    /**
     * @return BelongsTo<MedicalSpecialty, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(MedicalSpecialty::class, 'medical_specialty_id');
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<Ambulatory, $this>
     */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /**
     * @return MorphMany<ClinicalAddendum, $this>
     */
    public function addenda(): MorphMany
    {
        return $this->morphMany(ClinicalAddendum::class, 'amendable')->orderBy('signed_at');
    }
}
