<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $title
 * @property string $chapter_code
 * @property string $chapter_title
 * @property string|null $parent_code
 * @property string|null $linearization_uri
 * @property string|null $foundation_uri
 * @property string|null $definition
 * @property array<int, string>|null $inclusions
 * @property array<int, string>|null $exclusions
 * @property bool $is_leaf
 * @property bool $is_frequent
 * @property string $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'code',
    'title',
    'chapter_code',
    'chapter_title',
    'parent_code',
    'linearization_uri',
    'foundation_uri',
    'definition',
    'inclusions',
    'exclusions',
    'is_leaf',
    'is_frequent',
    'source',
])]
class Icd11Code extends Model
{
    use HasFactory;

    protected $table = 'icd11_codes';

    /**
     * Official 26 chapters of WHO ICD-11 (MMS) in Spanish.
     *
     * @var array<string, string>
     */
    public const CHAPTERS = [
        '01' => 'Algunas enfermedades infecciosas o parasitarias',
        '02' => 'Neoplasias',
        '03' => 'Enfermedades de la sangre o de los órganos hematopoyéticos',
        '04' => 'Enfermedades del sistema inmunitario',
        '05' => 'Enfermedades endocrinas, nutricionales o metabólicas',
        '06' => 'Trastornos mentales, del comportamiento y del neurodesarrollo',
        '07' => 'Trastornos del sueño y la vigilia',
        '08' => 'Enfermedades del sistema nervioso',
        '09' => 'Enfermedades del sistema visual',
        '10' => 'Enfermedades del oído o de la apófisis mastoides',
        '11' => 'Enfermedades del sistema circulatorio',
        '12' => 'Enfermedades del sistema respiratorio',
        '13' => 'Enfermedades del sistema digestivo',
        '14' => 'Enfermedades de la piel',
        '15' => 'Enfermedades del sistema musculoesquelético o del tejido conjuntivo',
        '16' => 'Enfermedades del sistema genitourinario',
        '17' => 'Condiciones relacionadas con la salud sexual',
        '18' => 'Embarazo, parto o puerperio',
        '19' => 'Algunas afecciones que se originan en el período perinatal',
        '20' => 'Anomalías del desarrollo',
        '21' => 'Síntomas, signos o hallazgos clínicos, no clasificados en otra parte',
        '22' => 'Traumatismos, intoxicaciones u otras consecuencias de causas externas',
        '23' => 'Causas externas de morbilidad o mortalidad',
        '24' => 'Factores que influyen en el estado de salud o el contacto con los servicios de salud',
        '25' => 'Códigos para propósitos especiales',
        '26' => 'Condiciones de la medicina tradicional',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inclusions' => 'array',
            'exclusions' => 'array',
            'is_leaf' => 'boolean',
            'is_frequent' => 'boolean',
        ];
    }
}
