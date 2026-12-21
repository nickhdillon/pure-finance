<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The latest year whose "roll over recurring bills and income?" prompt the user has dealt with,
 * either by rolling over or by skipping it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('rollover_year')->nullable()->after('preferred_homepage');
        });

        // Existing users already set up 2026 by hand. Fixed rather than now()->year, so the 2027
        // prompt still appears if this migration only runs after the new year.
        DB::table('users')->update(['rollover_year' => 2026]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('rollover_year');
        });
    }
};
