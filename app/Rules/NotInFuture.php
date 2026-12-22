<?php

declare(strict_types=1);

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Money that has moved can't have moved on a later date. Compares calendar days in the app's
 * local timezone, so today is always allowed whatever timezone the value carries.
 */
class NotInFuture implements ValidationRule
{
    public function __construct(private string $message = "The :attribute can't be in the future.") {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (Carbon::parse($value)->toDateString() > today('America/Chicago')->toDateString()) {
            $fail($this->message);
        }
    }
}
