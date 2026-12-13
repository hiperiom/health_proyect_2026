<?php

namespace App\Models;

use Database\Factories\PatientDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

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
}
