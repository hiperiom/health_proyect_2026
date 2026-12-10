<?php

namespace App\Support;

class AvatarCatalog
{
    /**
     * @var list<array{path: string, url: string, label: string}>
     */
    public const DOCTORS = [
        ['path' => 'avatars/doctors/doctor-01.svg', 'url' => '/avatars/doctors/doctor-01.svg', 'label' => 'Dra. Medicina General'],
        ['path' => 'avatars/doctors/doctor-02.svg', 'url' => '/avatars/doctors/doctor-02.svg', 'label' => 'Dr. Medicina Interna'],
        ['path' => 'avatars/doctors/doctor-03.svg', 'url' => '/avatars/doctors/doctor-03.svg', 'label' => 'Dra. Pediatría'],
        ['path' => 'avatars/doctors/doctor-04.svg', 'url' => '/avatars/doctors/doctor-04.svg', 'label' => 'Dr. Cardiología'],
        ['path' => 'avatars/doctors/doctor-05.svg', 'url' => '/avatars/doctors/doctor-05.svg', 'label' => 'Dra. Cirugía'],
        ['path' => 'avatars/doctors/doctor-06.svg', 'url' => '/avatars/doctors/doctor-06.svg', 'label' => 'Dr. Senior'],
        ['path' => 'avatars/doctors/doctor-07.svg', 'url' => '/avatars/doctors/doctor-07.svg', 'label' => 'Dra. Ginecología'],
        ['path' => 'avatars/doctors/doctor-08.svg', 'url' => '/avatars/doctors/doctor-08.svg', 'label' => 'Dr. Traumatología'],
        ['path' => 'avatars/doctors/doctor-09.svg', 'url' => '/avatars/doctors/doctor-09.svg', 'label' => 'Dra. Neurología'],
        ['path' => 'avatars/doctors/doctor-10.svg', 'url' => '/avatars/doctors/doctor-10.svg', 'label' => 'Dra. Dermatología'],
    ];

    /**
     * @var list<array{path: string, url: string, label: string}>
     */
    public const NURSES = [
        ['path' => 'avatars/nurses/nurse-01.svg', 'url' => '/avatars/nurses/nurse-01.svg', 'label' => 'Enf. Clásica Teal'],
        ['path' => 'avatars/nurses/nurse-02.svg', 'url' => '/avatars/nurses/nurse-02.svg', 'label' => 'Enf. Emergencias'],
        ['path' => 'avatars/nurses/nurse-03.svg', 'url' => '/avatars/nurses/nurse-03.svg', 'label' => 'Enf. Pediatría'],
        ['path' => 'avatars/nurses/nurse-04.svg', 'url' => '/avatars/nurses/nurse-04.svg', 'label' => 'Enf. UCI'],
        ['path' => 'avatars/nurses/nurse-05.svg', 'url' => '/avatars/nurses/nurse-05.svg', 'label' => 'Enf. Quirófano'],
        ['path' => 'avatars/nurses/nurse-06.svg', 'url' => '/avatars/nurses/nurse-06.svg', 'label' => 'Enf. Hospitalización'],
        ['path' => 'avatars/nurses/nurse-07.svg', 'url' => '/avatars/nurses/nurse-07.svg', 'label' => 'Enf. Maternidad'],
        ['path' => 'avatars/nurses/nurse-08.svg', 'url' => '/avatars/nurses/nurse-08.svg', 'label' => 'Enf. Consulta Externa'],
        ['path' => 'avatars/nurses/nurse-09.svg', 'url' => '/avatars/nurses/nurse-09.svg', 'label' => 'Enf. Laboratorio'],
        ['path' => 'avatars/nurses/nurse-10.svg', 'url' => '/avatars/nurses/nurse-10.svg', 'label' => 'Enf. Cuidados Generales'],
    ];

    /**
     * @var list<array{path: string, url: string, label: string}>
     */
    public const ASSISTANCE_STAFF = [
        ['path' => 'avatars/assistance-staff/staff-01.svg', 'url' => '/avatars/assistance-staff/staff-01.svg', 'label' => 'Admisión y Recepción'],
        ['path' => 'avatars/assistance-staff/staff-02.svg', 'url' => '/avatars/assistance-staff/staff-02.svg', 'label' => 'Camillero / Traslado'],
        ['path' => 'avatars/assistance-staff/staff-03.svg', 'url' => '/avatars/assistance-staff/staff-03.svg', 'label' => 'Auxiliar de Laboratorio'],
        ['path' => 'avatars/assistance-staff/staff-04.svg', 'url' => '/avatars/assistance-staff/staff-04.svg', 'label' => 'Técnico de Imágenes'],
        ['path' => 'avatars/assistance-staff/staff-05.svg', 'url' => '/avatars/assistance-staff/staff-05.svg', 'label' => 'Auxiliar de Farmacia'],
        ['path' => 'avatars/assistance-staff/staff-06.svg', 'url' => '/avatars/assistance-staff/staff-06.svg', 'label' => 'Archivo Clínico'],
        ['path' => 'avatars/assistance-staff/staff-07.svg', 'url' => '/avatars/assistance-staff/staff-07.svg', 'label' => 'Atención al Paciente'],
        ['path' => 'avatars/assistance-staff/staff-08.svg', 'url' => '/avatars/assistance-staff/staff-08.svg', 'label' => 'Logística Hospitalaria'],
        ['path' => 'avatars/assistance-staff/staff-09.svg', 'url' => '/avatars/assistance-staff/staff-09.svg', 'label' => 'Facturación y Seguros'],
        ['path' => 'avatars/assistance-staff/staff-10.svg', 'url' => '/avatars/assistance-staff/staff-10.svg', 'label' => 'Esterilización y Suministros'],
    ];

    /**
     * @return list<array{path: string, url: string, label: string}>
     */
    public static function optionsFor(string $category): array
    {
        return match ($category) {
            'doctor' => self::DOCTORS,
            'nurse' => self::NURSES,
            'assistance-staff' => self::ASSISTANCE_STAFF,
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function pathsFor(string $category): array
    {
        return array_column(self::optionsFor($category), 'path');
    }

    public static function isPresetPath(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        return str_starts_with(ltrim($path, '/'), 'avatars/');
    }
}
