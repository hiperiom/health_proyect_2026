<?php

namespace App\Enums;

enum ClinicalActivityType: string
{
    case PlannedConsultation = 'planned_consultation';
    case EpisodeFollowup = 'episode_followup';
    case EmergencyAttention = 'emergency_attention';
    case LabExam = 'lab_exam';
    case SpecialistReferral = 'specialist_referral';

    public function label(): string
    {
        return match ($this) {
            self::PlannedConsultation => 'Consulta Planificada',
            self::EpisodeFollowup => 'Seguimiento de Episodio',
            self::EmergencyAttention => 'Atención de Emergencia',
            self::LabExam => 'Examen de Laboratorio',
            self::SpecialistReferral => 'Cita / Derivación Especialista',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
