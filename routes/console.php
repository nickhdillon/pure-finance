<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('send-bill-alerts')->everyThirtyMinutes();

Schedule::command('create-recurring-expense-records')->monthly();
