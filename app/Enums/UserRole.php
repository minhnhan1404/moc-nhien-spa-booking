<?php

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Staff = 'staff';
    case Customer = 'customer';

    public function canAccessAdmin(): bool
    {
        return $this === self::Owner || $this === self::Staff;
    }
}
