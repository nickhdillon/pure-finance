<?php

declare(strict_types=1);

namespace App\Enums;

enum IncomeFrequency: string
{
    case BI_WEEKLY = 'bi_weekly';
    case WEEKLY = 'weekly';

    public function label(): string
    {
        return match ($this) {
            self::BI_WEEKLY => 'Every 2 weeks',
            self::WEEKLY => 'Every week',
        };
    }

    public function weeks(): int
    {
        return match ($this) {
            self::BI_WEEKLY => 2,
            self::WEEKLY => 1,
        };
    }
}
