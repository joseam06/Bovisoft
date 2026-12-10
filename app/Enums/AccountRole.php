<?php

namespace App\Enums;

enum AccountRole: string
{
    case Owner = 'propietario';
    case Veterinarian = 'veterinario';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propietario',
            self::Veterinarian => 'Veterinario',
        };
    }
}
