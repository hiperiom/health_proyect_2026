<?php

namespace App\Models;

use App\Enums\EmergencyCareStatus;
use App\Enums\EmergencyEventType;
use App\Enums\EmergencyTriageLevel;
use Database\Factories\EmergencyCareFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_code
 * @property int|null $patient_user_id
 * @property bool $is_unidentified
 * @property string|null $unidentified_alias
 * @property string|null $unidentified_notes
 * @property int|null $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $health_center_id
 * @property int|null $ambulatory_id
 * @property EmergencyEventType $event_type
 * @property EmergencyTriageLevel $triage_level
 * @property EmergencyCareStatus $status
 * @property Carbon $arrived_at
 * @property Carbon|null $discharged_at
 * @property string|null $incident_location
 * @property string $chief_complaint
 * @property array<string, mixed>|null $initial_vitals
 * @property string|null $procedures_applied
 * @property string|null $clinical_notes
 * @property string|null $outcome_notes
 * @property int|null $registered_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $patient
 * @property-read MedicalRecord|null $medicalRecord
 * @property-read ClinicalEpisode|null $clinicalEpisode
 * @property-read HealthCenter|null $healthCenter
 * @property-read Ambulatory|null $ambulatory
 * @property-read User|null $registeredBy
 * @property-read Collection<int, Doctor> $doctors
 * @property-read Collection<int, Nurse> $nurses
 */
#[Fillable([
    'event_code',
    'patient_user_id',
    'is_unidentified',
    'unidentified_alias',
    'unidentified_notes',
    'medical_record_id',
    'clinical_episode_id',
    'health_center_id',
    'ambulatory_id',
    'event_type',
    'triage_level',
    'status',
    'arrived_at',
    'discharged_at',
    'incident_location',
    'chief_complaint',
    'initial_vitals',
    'procedures_applied',
    'clinical_notes',
    'outcome_notes',
    'registered_by_user_id',
])]
class EmergencyCare extends Model
{
    /** @use HasFactory<EmergencyCareFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_user_id' => 'integer',
            'is_unidentified' => 'boolean',
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'health_center_id' => 'integer',
            'ambulatory_id' => 'integer',
            'registered_by_user_id' => 'integer',
            'event_type' => EmergencyEventType::class,
            'triage_level' => EmergencyTriageLevel::class,
            'status' => EmergencyCareStatus::class,
            'initial_vitals' => 'array',
            'arrived_at' => 'datetime',
            'discharged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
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
    public function clinicalEpisode(): BelongsTo
    {
        return $this->belongsTo(ClinicalEpisode::class);
    }

    /**
     * @return BelongsTo<HealthCenter, $this>
     */
    public function healthCenter(): BelongsTo
    {
        return $this->belongsTo(HealthCenter::class);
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
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_user_id');
    }

    /**
     * @return BelongsToMany<Doctor, $this>
     */
    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class, 'emergency_care_doctor')
            ->withPivot('role_note')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Nurse, $this>
     */
    public function nurses(): BelongsToMany
    {
        return $this->belongsToMany(Nurse::class, 'emergency_care_nurse')
            ->withPivot('role_note')
            ->withTimestamps();
    }
}
