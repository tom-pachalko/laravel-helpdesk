<?php

namespace App\Enums;

enum Role: string
{
    case Agent = 'agent';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Agent => 'Agent',
            self::Admin => 'Admin',
        };
    }
}
