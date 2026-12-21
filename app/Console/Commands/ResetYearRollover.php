<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\RollOverYear;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Brings back the new-year rollover prompt, for trying it out locally. Pair with ROLLOVER_DATE
 * in .env (e.g. 2027-01-02) to see it before January.
 */
class ResetYearRollover extends Command
{
    protected $signature = 'rollover:reset
        {email : The user to show the rollover prompt to again}
        {--purge : Also delete the unpaid bills and unreceived income in the rollover year (local only)}';

    protected $description = 'Show a user the new-year rollover prompt again';

    public function handle(): int
    {
        $user = User::firstWhere('email', $this->argument('email'));

        if (! $user) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }

        $year = RollOverYear::today()->year;

        if (RollOverYear::isSimulated()) {
            $this->info('Using ROLLOVER_DATE: today is '.RollOverYear::today()->toDateString().'.');
        }

        if ($this->option('purge')) {
            if (! app()->isLocal()) {
                $this->error('--purge only runs in the local environment.');

                return self::FAILURE;
            }

            $from = "{$year}-01-01";
            $until = ($year + 1).'-01-01';

            $bills = $user->bills()->where('date', '>=', $from)->where('date', '<', $until)->unpaid();
            $incomes = $user->incomes()->where('date', '>=', $from)->where('date', '<', $until)->unreceived();

            $counts = "{$bills->count()} unpaid bills and {$incomes->count()} unreceived income";

            if (! $this->confirm("Delete {$counts} dated in {$year} for {$user->email}?")) {
                return self::FAILURE;
            }

            // Delete newest first, so nothing is left pointing at a deleted series root.
            $bills->orderByDesc('date')->orderByDesc('id')->get()->each->delete();
            $incomes->orderByDesc('date')->orderByDesc('id')->get()->each->delete();

            $this->info("Deleted {$counts}.");
        }

        $user->update(['rollover_year' => $year - 1]);

        $this->info("{$user->email} will be asked to roll over into {$year} on their next page load.");
        $this->line('If they chose "Remind me later", they need to log out and back in first.');

        return self::SUCCESS;
    }
}
