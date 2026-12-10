<?php

namespace App\Enums;

enum AssistanceArea: string
{
    case ReceptionAdmission = 'reception_admission';
    case Emergency = 'emergency';
    case Hospitalization = 'hospitalization';
    case Outpatient = 'outpatient';
    case OperatingRoom = 'operating_room';
    case Laboratory = 'laboratory';
    case Imaging = 'imaging';
    case Pharmacy = 'pharmacy';
    case MedicalArchive = 'medical_archive';
    case GeneralLogistics = 'general_logistics';

    public function label(): string
    {
        return match ($this) {
            self::ReceptionAdmission => 'Recepción / Admisión',
            self::Emergency => 'Emergencia',
            self::Hospitalization => 'Hospitalización',
            self::Outpatient => 'Consulta Externa',
            self::OperatingRoom => 'Quirófano',
            self::Laboratory => 'Laboratorio Clínico',
            self::Imaging => 'Imágenes / Radiología',
            self::Pharmacy => 'Farmacia',
            self::MedicalArchive => 'Archivo Clínico',
            self::GeneralLogistics => 'Logística General',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
