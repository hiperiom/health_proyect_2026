<?php

declare(strict_types=1);

namespace App\Enums;

enum DoctorPrefix: string
{
    case Dr = 'Dr.';
    case Dra = 'Dra.';
    case Lic = 'Lic.';
    case Licda = 'Licda.';
    case Od = 'Od.';
    case Bioan = 'Bioan.';
    case Tsu = 'T.S.U.';
    case Msc = 'MSc.';
    case Esp = 'Esp.';

    public function label(): string
    {
        return match ($this) {
            self::Dr => 'Dr. (Doctor)',
            self::Dra => 'Dra. (Doctora)',
            self::Lic => 'Lic. (Licenciado)',
            self::Licda => 'Licda. (Licenciada)',
            self::Od => 'Od. (Odontólogo/a)',
            self::Bioan => 'Bioan. (Bioanalista)',
            self::Tsu => 'T.S.U. (Técnico Superior)',
            self::Msc => 'MSc. (Magíster)',
            self::Esp => 'Esp. (Especialista)',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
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
