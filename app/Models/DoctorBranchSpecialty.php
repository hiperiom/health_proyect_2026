<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $doctor_id
 * @property int $ambulatory_id
 * @property int $medical_specialty_id
 * @property-read Doctor $doctor
 * @property-read Ambulatory $ambulatory
 * @property-read MedicalSpecialty $medicalSpecialty
 */
#[Fillable(['doctor_id', 'ambulatory_id', 'medical_specialty_id'])]
class DoctorBranchSpecialty extends Model
{
    protected $table = 'doctor_ambulatory_specialty';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'doctor_id' => 'integer',
            'ambulatory_id' => 'integer',
            'medical_specialty_id' => 'integer',
        ];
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
     * @return BelongsTo<MedicalSpecialty, $this>
     */
    public function medicalSpecialty(): BelongsTo
    {
        return $this->belongsTo(MedicalSpecialty::class);
    }
}
