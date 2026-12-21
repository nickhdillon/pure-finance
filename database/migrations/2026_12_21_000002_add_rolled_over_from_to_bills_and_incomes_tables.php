<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which of last year's bills (or income) a rolled-over series continues: the last one of that
 * series. Every record in the new series carries it, so deleting one doesn't lose the link, and
 * the rollover prompt never offers that series again. Not a foreign key, so the link outlives
 * the record it points at.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['bills', 'incomes'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedBigInteger('rolled_over_from')->nullable()->after('parent_id')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['bills', 'incomes'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropIndex(['rolled_over_from']);
                $table->dropColumn('rolled_over_from');
            });
        }
    }
};
