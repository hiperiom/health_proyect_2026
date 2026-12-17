<?php

namespace App\Models;

use Database\Factories\PatientDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $patient_user_id
 * @property int|null $appointment_booking_id
 * @property int|null $uploaded_by_user_id
 * @property string $description
 * @property Carbon|null $document_date
 * @property string $original_name
 * @property string $stored_path
 * @property string $disk
 * @property string $mime_type
 * @property int $size_bytes
 * @property-read AppointmentBooking|null $appointmentBooking
 */
class PatientDocument extends Model
{
    /** @use HasFactory<PatientDocumentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'patient_documents';

    protected $fillable = [
        'patient_user_id',
        'appointment_booking_id',
        'uploaded_by_user_id',
        'description',
        'document_date',
        'original_name',
        'stored_path',
        'disk',
        'mime_type',
        'size_bytes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'size_bytes' => 'integer',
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
     * @return BelongsTo<AppointmentBooking, $this>
     */
    public function appointmentBooking(): BelongsTo
    {
        return $this->belongsTo(AppointmentBooking::class, 'appointment_booking_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /**
     * @return BelongsToMany<AppointmentBooking, $this>
     */
    public function attachedBookings(): BelongsToMany
    {
        return $this->belongsToMany(
            AppointmentBooking::class,
            'appointment_booking_patient_document',
            'patient_document_id',
            'appointment_booking_id',
        )->withTimestamps();
    }
}
