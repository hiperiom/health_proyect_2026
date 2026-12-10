<?php

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface AppointmentBookingRegistrationServiceInterface
{
    /**
     * Build catalog options and recent bookings for the Nueva Cita registration wizard.
     *
     * @return array{
     *     outpatientCenters: list<array{id: string, name: string, subtitle: string, image: string}>,
     *     specialties: list<array{id: int|null, key: string, name: string, subtitle: string, icon: string, tone: string}>,
     *     doctors: list<array{id: int|null, key: string, name: string, subtitle: string, specialtyNames: list<string>, rating: float, reviews: int, avatar: string|null, initials: string}>,
     *     timeSlots: list<array{value: string, label: string}>,
     *     consultationReasons: list<string>,
     *     recentBookings: list<array<string, mixed>>
     * }
     */
    public function getRegistrationCatalog(User $user): array;

    /**
     * Register a new appointment booking and store any attached PDF exam files.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile|null>  $examFiles
     */
    public function registerBooking(User $user, array $payload, array $examFiles = []): AppointmentBooking;
}
