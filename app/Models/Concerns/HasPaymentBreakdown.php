<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * A mortgage payment split into principal, interest and escrow. Expects principal, interest and
 * escrow columns, null when the payment isn't split; escrow is also null without escrow.
 */
trait HasPaymentBreakdown
{
    public function initializeHasPaymentBreakdown(): void
    {
        $this->mergeFillable(['principal', 'interest', 'escrow']);

        $this->mergeCasts([
            'principal' => 'float',
            'interest' => 'float',
            'escrow' => 'float',
        ]);
    }

    public function hasBreakdown(): bool
    {
        return $this->principal !== null;
    }

    public function hasEscrow(): bool
    {
        return $this->escrow > 0;
    }
}
