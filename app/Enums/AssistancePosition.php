<?php

namespace App\Enums;

enum AssistancePosition: string
{
    case AdmissionReception = 'admission_reception';
    case OrderlyTransport = 'orderly_transport';
    case LabAssistant = 'lab_assistant';
    case ImagingTechnician = 'imaging_technician';
    case PharmacyAssistant = 'pharmacy_assistant';
    case MedicalRecords = 'medical_records';
    case ServiceCoordination = 'service_coordination';
    case BillingInsurance = 'billing_insurance';
    case SterilizationSupplies = 'sterilization_supplies';

    public function label(): string
    {
        return match ($this) {
            self::AdmissionReception => 'Admisión y Recepción',
            self::OrderlyTransport => 'Camillero / Traslado de Pacientes',
            self::LabAssistant => 'Auxiliar de Laboratorio',
            self::ImagingTechnician => 'Técnico de Imágenes / Radiología',
            self::PharmacyAssistant => 'Auxiliar de Farmacia',
            self::MedicalRecords => 'Archivo e Historias Médicas',
            self::ServiceCoordination => 'Coordinación / Logística Hospitalaria',
            self::BillingInsurance => 'Facturación y Seguros',
            self::SterilizationSupplies => 'Esterilización y Suministros',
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
