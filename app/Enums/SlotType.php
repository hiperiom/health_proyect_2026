<?php

namespace App\Enums;

enum SlotType: string
{
    case Attention = 'attention';
    case Break = 'break';

    public function label(): string
    {
        return match ($this) {
            self::Attention => 'Atención médica',
            self::Break => 'Descanso',
        };
    }
}
