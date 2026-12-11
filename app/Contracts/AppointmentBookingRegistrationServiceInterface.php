<?php

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface AppointmentBookingRegistrationServiceInterface
{
    /**
     * Build the cascading registration catalog for Nueva Cita from real database records:
     * HealthCenter -> Ambulatory (Sucursal) -> MedicalSpecialty -> Doctor -> Reasons.
     *
     * @return array{
     *     healthCenters: list<array<string, mixed>>,
     *     branches: list<array<string, mixed>>,
     *     specialties: list<array<string, mixed>>,
     *     doctors: list<array<string, mixed>>,
     *     consultationReasons: list<string>,
     *     featuredReasons: list<string>
     * }
     */
    public function getRegistrationCatalog(User $user): array;

    /**
     * Compute real-time available calendar dates and open time slots for a doctor
     * (and optional specialty), strictly excluding holidays/non-working days,
     * fully booked days, private/break blocks, and already booked hours.
     *
     * @return array{
     *     month: string,
     *     first_available_date: string|null,
     *     available_months: list<string>,
     *     days: array<string, list<array{
     *         slot_id: int,
     *         value: string,
     *         label: string,
     *         end_time: string,
     *         consulting_room: string|null,
     *         remaining_capacity: int
     *     }>>
     * }
     */
    public function getDoctorAvailability(int $doctorId, ?int $specialtyId = null, ?string $month = null): array;

    /**
     * Register a new appointment booking enforcing the full relational chain
     * and slot availability with pessimistic locking.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile|null>  $examFiles
     */
    public function registerBooking(User $user, array $payload, array $examFiles = []): AppointmentBooking;
}
