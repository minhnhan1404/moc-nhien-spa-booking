<?php

namespace App\Enums;

enum MembershipTier: string
{
    case Member = 'member';
    case Silver = 'silver';
    case Gold = 'gold';
    case Vip = 'vip';

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Thành viên',
            self::Silver => 'Bạc',
            self::Gold => 'Vàng',
            self::Vip => 'VIP',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Member => 0,
            self::Silver => 1,
            self::Gold => 2,
            self::Vip => 3,
        };
    }

    public function thresholdPoints(): int
    {
        return match ($this) {
            self::Member => 0,
            self::Silver => 100,
            self::Gold => 300,
            self::Vip => 700,
        };
    }

    public function nextTier(): ?self
    {
        return match ($this) {
            self::Member => self::Silver,
            self::Silver => self::Gold,
            self::Gold => self::Vip,
            self::Vip => null,
        };
    }

    public static function resolveForPoints(int $points): self
    {
        if ($points >= self::Vip->thresholdPoints()) {
            return self::Vip;
        }
        if ($points >= self::Gold->thresholdPoints()) {
            return self::Gold;
        }
        if ($points >= self::Silver->thresholdPoints()) {
            return self::Silver;
        }

        return self::Member;
    }
}
