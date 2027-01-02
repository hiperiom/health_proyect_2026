<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicalNoteType: string
{
    case SoapEvolution = 'soap_evolution';
    case NursingNote = 'nursing_note';
    case MedicationAdministration = 'medication_administration';
    case PreconsultationCheck = 'preconsultation_check';
    case Interconsultation = 'interconsultation';
    case EmergencyNote = 'emergency_note';

    public function label(): string
    {
        return match ($this) {
            self::SoapEvolution => 'Evolución Médica (SOAP)',
            self::NursingNote => 'Nota de Enfermería',
            self::MedicationAdministration => 'Administración de Tratamiento (MAR)',
            self::PreconsultationCheck => 'Verificación Preconsulta',
            self::Interconsultation => 'Interconsulta',
            self::EmergencyNote => 'Nota de Emergencia',
        };
    }

    public function isNursingType(): bool
    {
        return in_array($this, [
            self::NursingNote,
            self::MedicationAdministration,
            self::PreconsultationCheck,
        ], true);
    }

    public function isMedicalType(): bool
    {
        return ! $this->isNursingType();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** @return list<string> */
    public static function nursingValues(): array
    {
        return [
            self::NursingNote->value,
            self::MedicationAdministration->value,
            self::PreconsultationCheck->value,
        ];
    }

    /** @return list<string> */
    public static function medicalValues(): array
    {
        return [
            self::SoapEvolution->value,
            self::Interconsultation->value,
            self::EmergencyNote->value,
        ];
    }
}
