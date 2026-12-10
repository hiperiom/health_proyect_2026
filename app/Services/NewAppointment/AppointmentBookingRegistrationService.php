<?php

namespace App\Services\NewAppointment;

use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AppointmentBookingRegistrationService implements AppointmentBookingRegistrationServiceInterface
{
    /**
     * @return array{
     *     outpatientCenters: list<array{id: string, name: string, subtitle: string, image: string}>,
     *     specialties: list<array{id: int|null, key: string, name: string, subtitle: string, icon: string, tone: string}>,
     *     doctors: list<array{id: int|null, key: string, name: string, subtitle: string, specialtyNames: list<string>, rating: float, reviews: int, avatar: string|null, initials: string}>,
     *     timeSlots: list<array{value: string, label: string}>,
     *     consultationReasons: list<string>,
     *     recentBookings: list<array<string, mixed>>
     * }
     */
    public function getRegistrationCatalog(User $user): array
    {
        return [
            'outpatientCenters' => $this->outpatientCenters(),
            'specialties' => $this->resolveSpecialties(),
            'doctors' => $this->resolveDoctors(),
            'timeSlots' => $this->timeSlots(),
            'consultationReasons' => $this->consultationReasons(),
            'recentBookings' => $this->recentBookings($user),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile|null>  $examFiles
     */
    public function registerBooking(User $user, array $payload, array $examFiles = []): AppointmentBooking
    {
        return DB::transaction(function () use ($user, $payload, $examFiles): AppointmentBooking {
            $rawExams = is_array($payload['exams'] ?? null) ? $payload['exams'] : [];
            $storedExams = [];

            foreach ($rawExams as $index => $exam) {
                if (! is_array($exam)) {
                    continue;
                }

                $title = trim((string) ($exam['title'] ?? ''));
                $examDate = trim((string) ($exam['exam_date'] ?? ''));
                $observations = trim((string) ($exam['observations'] ?? ''));
                $uploadedFile = $examFiles[$index] ?? null;

                if ($title === '' && ! $uploadedFile instanceof UploadedFile && $observations === '') {
                    continue;
                }

                $fileName = null;
                $filePath = null;
                $fileSize = null;

                if ($uploadedFile instanceof UploadedFile) {
                    $filePath = Storage::disk('public')->putFile('appointments/exams', $uploadedFile);
                    $fileName = $uploadedFile->getClientOriginalName();
                    $fileSize = $uploadedFile->getSize();
                }

                $storedExams[] = [
                    'id' => 'exm-'.Str::uuid()->toString(),
                    'title' => $title !== '' ? $title : 'Examen de laboratorio',
                    'exam_date' => $examDate !== '' ? $examDate : null,
                    'observations' => $observations !== '' ? $observations : null,
                    'file_name' => $fileName,
                    'file_path' => $filePath,
                    'file_size' => $fileSize,
                ];
            }

            $sequence = str_pad((string) (AppointmentBooking::withTrashed()->count() + 1), 4, '0', STR_PAD_LEFT);
            $code = 'CIT-'.now()->format('Y').'-'.$sequence;

            while (AppointmentBooking::withTrashed()->where('code', $code)->exists()) {
                $code = 'CIT-'.now()->format('Y').'-'.strtoupper(Str::random(4));
            }

            return AppointmentBooking::query()->create([
                'code' => $code,
                'patient_user_id' => $user->id,
                'outpatient_center' => trim((string) $payload['outpatient_center']),
                'outpatient_location' => isset($payload['outpatient_location'])
                    ? trim((string) $payload['outpatient_location'])
                    : null,
                'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
                'specialty_name' => trim((string) $payload['specialty_name']),
                'doctor_id' => $payload['doctor_id'] ?? null,
                'doctor_name' => trim((string) $payload['doctor_name']),
                'doctor_specialty_label' => isset($payload['doctor_specialty_label'])
                    ? trim((string) $payload['doctor_specialty_label'])
                    : null,
                'appointment_date' => (string) $payload['appointment_date'],
                'appointment_time' => (string) $payload['appointment_time'],
                'consultation_reason' => trim((string) $payload['consultation_reason']),
                'lab_exams' => $storedExams,
                'status' => 'confirmed',
            ]);
        });
    }

    /**
     * @return list<array{id: string, name: string, subtitle: string, image: string}>
     */
    protected function outpatientCenters(): array
    {
        return [
            ['id' => 'amb-1', 'name' => 'Centro Norte', 'subtitle' => 'Av. Principal', 'image' => 'https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-2', 'name' => 'Clínica San José', 'subtitle' => 'Zona Sur', 'image' => 'https://images.unsplash.com/photo-1586773860418-d37222d8fce3?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-3', 'name' => 'Hospital Metro', 'subtitle' => 'Zona Este', 'image' => 'https://images.unsplash.com/photo-1516549655169-df83a0774514?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-4', 'name' => 'Ambulatorio Central', 'subtitle' => 'Casco Viejo', 'image' => 'https://images.unsplash.com/photo-1538108149393-fbbd81895907?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-5', 'name' => 'Policlínica del Sol', 'subtitle' => 'Zona Oeste', 'image' => 'https://images.unsplash.com/photo-1538108149393-fbbd81895907?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-6', 'name' => 'Clínica El Parque', 'subtitle' => 'Zona Norte', 'image' => 'https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-7', 'name' => 'Centro Salud Sur', 'subtitle' => 'Av. Bolívar', 'image' => 'https://images.unsplash.com/photo-1586773860418-d37222d8fce3?auto=format&fit=crop&w=320&q=80'],
            ['id' => 'amb-8', 'name' => 'Clínica Los Andes', 'subtitle' => 'Zona Centro', 'image' => 'https://images.unsplash.com/photo-1516549655169-df83a0774514?auto=format&fit=crop&w=320&q=80'],
        ];
    }

    /**
     * @return list<array{id: int|null, key: string, name: string, subtitle: string, icon: string, tone: string}>
     */
    protected function resolveSpecialties(): array
    {
        $catalog = [
            ['key' => 'cardiologia', 'name' => 'Cardiología', 'subtitle' => 'Corazón', 'icon' => 'heart', 'tone' => 'rose'],
            ['key' => 'dermatologia', 'name' => 'Dermatología', 'subtitle' => 'Piel', 'icon' => 'sparkles', 'tone' => 'amber'],
            ['key' => 'pediatria', 'name' => 'Pediatría', 'subtitle' => 'Niños', 'icon' => 'baby', 'tone' => 'sky'],
            ['key' => 'traumatologia', 'name' => 'Traumatología', 'subtitle' => 'Huesos', 'icon' => 'bone', 'tone' => 'purple'],
            ['key' => 'oftalmologia', 'name' => 'Oftalmología', 'subtitle' => 'Ojos', 'icon' => 'eye', 'tone' => 'teal'],
            ['key' => 'neurologia', 'name' => 'Neurología', 'subtitle' => 'Cerebro', 'icon' => 'brain', 'tone' => 'indigo'],
            ['key' => 'ginecologia', 'name' => 'Ginecología', 'subtitle' => 'Mujer', 'icon' => 'heart-pulse', 'tone' => 'pink'],
            ['key' => 'urologia', 'name' => 'Urología', 'subtitle' => 'Renal', 'icon' => 'shield-plus', 'tone' => 'blue'],
            ['key' => 'endocrinologia', 'name' => 'Endocrinología', 'subtitle' => 'Hormonas', 'icon' => 'activity', 'tone' => 'emerald'],
        ];

        $dbSpecialties = MedicalSpecialty::query()
            ->orderBy('name')
            ->get(['id', 'name', 'description']);

        $dbByLower = [];
        foreach ($dbSpecialties as $spec) {
            $dbByLower[mb_strtolower(trim($spec->name))] = $spec;
        }

        $items = [];
        $usedLower = [];

        foreach ($catalog as $entry) {
            $lower = mb_strtolower($entry['name']);
            $matched = $dbByLower[$lower] ?? null;
            $usedLower[$lower] = true;

            $items[] = [
                'id' => $matched?->id,
                'key' => $entry['key'],
                'name' => $matched?->name ?? $entry['name'],
                'subtitle' => $entry['subtitle'],
                'icon' => $entry['icon'],
                'tone' => $entry['tone'],
            ];
        }

        foreach ($dbSpecialties as $spec) {
            $lower = mb_strtolower(trim($spec->name));
            if (isset($usedLower[$lower])) {
                continue;
            }

            $items[] = [
                'id' => $spec->id,
                'key' => 'db-'.$spec->id,
                'name' => $spec->name,
                'subtitle' => Str::words((string) ($spec->description ?: 'Consulta médica'), 2, '…'),
                'icon' => 'stethoscope',
                'tone' => 'teal',
            ];
        }

        return $items;
    }

    /**
     * @return list<array{id: int|null, key: string, name: string, subtitle: string, specialtyNames: list<string>, rating: float, reviews: int, avatar: string|null, initials: string}>
     */
    protected function resolveDoctors(): array
    {
        $items = [];

        $dbDoctors = Doctor::query()
            ->where('is_active', true)
            ->with(['user:id,name', 'specialties:id,name'])
            ->orderBy('id')
            ->limit(12)
            ->get();

        foreach ($dbDoctors as $index => $doctor) {
            $name = $doctor->user?->name;
            if (! $name) {
                continue;
            }

            $specialtyNames = $doctor->specialties->pluck('name')->values()->all();
            $primarySpecialty = $specialtyNames[0] ?? 'Medicina General';

            $items[] = [
                'id' => $doctor->id,
                'key' => 'doc-db-'.$doctor->id,
                'name' => $name,
                'subtitle' => $primarySpecialty,
                'specialtyNames' => $specialtyNames,
                'rating' => round(4.7 + (($index % 4) * 0.1), 1),
                'reviews' => 85 + ($index * 23),
                'avatar' => null,
                'initials' => $this->extractInitials($name),
            ];
        }

        $fallbackDoctors = [
            ['key' => 'doc-1', 'name' => 'Dra. Elena R.', 'subtitle' => 'Cardióloga', 'specialtyNames' => ['Cardiología'], 'rating' => 4.9, 'reviews' => 120, 'avatar' => 'https://images.unsplash.com/photo-1559839734-2b71ea197ec2?auto=format&fit=crop&w=240&q=80'],
            ['key' => 'doc-2', 'name' => 'Dr. Carlos S.', 'subtitle' => 'Cardiólogo', 'specialtyNames' => ['Cardiología'], 'rating' => 4.7, 'reviews' => 85, 'avatar' => 'https://images.unsplash.com/photo-1612349317150-e413f6a5b16d?auto=format&fit=crop&w=240&q=80'],
            ['key' => 'doc-3', 'name' => 'Dra. Ana L.', 'subtitle' => 'Pediatra', 'specialtyNames' => ['Pediatría'], 'rating' => 5.0, 'reviews' => 210, 'avatar' => 'https://images.unsplash.com/photo-1594824476967-48c8b964273f?auto=format&fit=crop&w=240&q=80'],
            ['key' => 'doc-4', 'name' => 'Dr. Miguel Á.', 'subtitle' => 'Dermatólogo', 'specialtyNames' => ['Dermatología'], 'rating' => 4.8, 'reviews' => 150, 'avatar' => 'https://images.unsplash.com/photo-1537368910025-700350fe46c7?auto=format&fit=crop&w=240&q=80'],
            ['key' => 'doc-5', 'name' => 'Dra. Laura M.', 'subtitle' => 'Neuróloga', 'specialtyNames' => ['Neurología'], 'rating' => 4.6, 'reviews' => 90, 'avatar' => null],
        ];

        foreach ($fallbackDoctors as $doc) {
            if (count($items) >= 8) {
                break;
            }

            $items[] = [
                'id' => null,
                'key' => $doc['key'],
                'name' => $doc['name'],
                'subtitle' => $doc['subtitle'],
                'specialtyNames' => $doc['specialtyNames'],
                'rating' => $doc['rating'],
                'reviews' => $doc['reviews'],
                'avatar' => $doc['avatar'],
                'initials' => $this->extractInitials($doc['name']),
            ];
        }

        return $items;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function timeSlots(): array
    {
        return [
            ['value' => '08:00', 'label' => '08:00 AM'],
            ['value' => '08:30', 'label' => '08:30 AM'],
            ['value' => '09:00', 'label' => '09:00 AM'],
            ['value' => '09:30', 'label' => '09:30 AM'],
            ['value' => '10:00', 'label' => '10:00 AM'],
            ['value' => '10:30', 'label' => '10:30 AM'],
            ['value' => '11:00', 'label' => '11:00 AM'],
            ['value' => '11:30', 'label' => '11:30 AM'],
            ['value' => '12:00', 'label' => '12:00 PM'],
            ['value' => '12:30', 'label' => '12:30 PM'],
            ['value' => '13:00', 'label' => '01:00 PM'],
            ['value' => '13:30', 'label' => '01:30 PM'],
            ['value' => '14:00', 'label' => '02:00 PM'],
            ['value' => '14:30', 'label' => '02:30 PM'],
            ['value' => '15:00', 'label' => '03:00 PM'],
            ['value' => '15:30', 'label' => '03:30 PM'],
            ['value' => '16:00', 'label' => '04:00 PM'],
            ['value' => '16:30', 'label' => '04:30 PM'],
            ['value' => '17:00', 'label' => '05:00 PM'],
        ];
    }

    /**
     * @return list<string>
     */
    protected function consultationReasons(): array
    {
        return [
            'Dolor de cabeza persistente',
            'Dolor en el pecho',
            'Dificultad para respirar',
            'Fiebre alta',
            'Dolor abdominal',
            'Dolor de espalda',
            'Dolor en las articulaciones',
            'Problemas de sueño',
            'Ansiedad o estrés',
            'Control de presión arterial',
            'Control de diabetes',
            'Revisión anual de salud',
            'Problemas digestivos',
            'Erupción cutánea o alergia',
            'Dolor de garganta',
            'Tos persistente',
            'Problemas de visión',
            'Dolor de oído',
            'Control prenatal',
            'Vacunación',
            'Resultado de exámenes de laboratorio',
            'Seguimiento de tratamiento',
            'Dolor muscular',
            'Problemas urinarios',
            'Mareos o vértigo',
            'Pérdida de peso inexplicable',
            'Aumento de peso',
            'Problemas de tiroides',
            'Control de colesterol',
            'Consulta dermatológica',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function recentBookings(User $user): array
    {
        $query = AppointmentBooking::query()->latest('id')->limit(5);

        if ($user->activeRole?->slug !== Role::SUPERUSER_SLUG) {
            $query->where('patient_user_id', $user->id);
        }

        return $query->get()->map(static fn (AppointmentBooking $booking): array => [
            'id' => $booking->id,
            'code' => $booking->code,
            'outpatient_center' => $booking->outpatient_center,
            'outpatient_location' => $booking->outpatient_location,
            'specialty_name' => $booking->specialty_name,
            'doctor_name' => $booking->doctor_name,
            'doctor_specialty_label' => $booking->doctor_specialty_label,
            'appointment_date' => $booking->appointment_date?->format('Y-m-d'),
            'appointment_time' => $booking->appointment_time,
            'consultation_reason' => $booking->consultation_reason,
            'exams_count' => is_array($booking->lab_exams) ? count($booking->lab_exams) : 0,
            'status' => $booking->status,
            'created_at' => $booking->created_at?->format('d/m/Y h:i A'),
        ])->values()->all();
    }

    protected function extractInitials(string $name): string
    {
        $cleaned = preg_replace('/^(Dr\.|Dra\.)\s+/i', '', trim($name)) ?? trim($name);
        $parts = preg_split('/\s+/', $cleaned) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : 'MD';
    }
}
