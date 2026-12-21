<?php

declare(strict_types=1);

namespace App\Enums;

enum IncomeFrequency: string
{
    case WEEKLY = 'weekly';
    case BI_WEEKLY = 'bi_weekly';

    public function label(): string
    {
        return match ($this) {
            self::WEEKLY => 'Every week',
            self::BI_WEEKLY => 'Every 2 weeks',
        };
    }

    public function weeks(): int
    {
        return match ($this) {
            self::WEEKLY => 1,
            self::BI_WEEKLY => 2,
        };
    }
}
