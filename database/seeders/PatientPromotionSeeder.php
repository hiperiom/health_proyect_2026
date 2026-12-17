<?php

namespace Database\Seeders;

use App\Models\PatientPromotion;
use Illuminate\Database\Seeder;

class PatientPromotionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::defaultPromotions() as $promotion) {
            PatientPromotion::query()->updateOrCreate(
                ['title' => $promotion['title']],
                $promotion,
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function defaultPromotions(): array
    {
        return [
            [
                'title' => 'Chequeo Cardiológico Integral',
                'description' => 'Consulta + Electrocardiograma',
                'badge_label' => '20% DCTO',
                'icon' => 'heart-pulse',
                'cta_label' => 'Aprovechar oferta',
                'cta_variant' => 'primary',
                'appointment_modality' => 'in_person',
                'terms' => 'Incluye consulta con especialista en cardiología y electrocardiograma en reposo. Aplica previa reserva de cita presencial en sedes habilitadas.',
                'starts_at' => null,
                'ends_at' => null,
                'display_order' => 1,
                'is_featured' => true,
                'is_active' => true,
                'created_by_user_id' => null,
            ],
            [
                'title' => 'Perfil de Laboratorio Completo',
                'description' => 'Hematología, glicemia y perfil lipídico',
                'badge_label' => '30% DCTO',
                'icon' => 'flask-conical',
                'cta_label' => 'Solicitar examen',
                'cta_variant' => 'outline',
                'appointment_modality' => 'laboratory',
                'terms' => 'Requiere ayuno estricto de 8 a 12 horas previo a la toma de muestra. Resultados digitales disponibles en Mis Documentos.',
                'starts_at' => null,
                'ends_at' => null,
                'display_order' => 2,
                'is_featured' => false,
                'is_active' => true,
                'created_by_user_id' => null,
            ],
        ];
    }
}
