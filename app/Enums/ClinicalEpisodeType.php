<?php

namespace App\Enums;

enum ClinicalEpisodeType: string
{
    case Emergency = 'emergency';
    case OutpatientConsultation = 'outpatient_consultation';
    case Telemedicine = 'telemedicine';
    case Laboratory = 'laboratory';
    case Hospitalization = 'hospitalization';
    case Surgery = 'surgery';

    public function label(): string
    {
        return match ($this) {
            self::Emergency => 'Emergencia',
            self::OutpatientConsultation => 'Consulta Médica',
            self::Telemedicine => 'Telemedicina',
            self::Laboratory => 'Laboratorio',
            self::Hospitalization => 'Hospitalización',
            self::Surgery => 'Cirugía / Procedimiento',
        };
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::Emergency => 'EP-EMG',
            self::OutpatientConsultation => 'EP-CON',
            self::Telemedicine => 'EP-TEL',
            self::Laboratory => 'EP-LAB',
            self::Hospitalization => 'EP-HOS',
            self::Surgery => 'EP-CIR',
        };
    }

    public static function fromAppointmentModality(AppointmentModality $modality): self
    {
        return match ($modality) {
            AppointmentModality::InPerson => self::OutpatientConsultation,
            AppointmentModality::Video => self::Telemedicine,
            AppointmentModality::Laboratory => self::Laboratory,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
