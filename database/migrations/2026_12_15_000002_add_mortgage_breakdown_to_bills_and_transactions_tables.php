<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * How a mortgage payment splits up, on the bill and on the transaction that pays it. Principal
 * and interest are set on every mortgage payment; escrow only when the lender collects taxes and
 * insurance. All three are null on everything else, and when set they add up to the amount.
 * Only the principal pays down the mortgage's balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['bills', 'transactions'] as $table_name) {
            Schema::table($table_name, function (Blueprint $table): void {
                $table->float('principal')->nullable()->after('amount');
                $table->float('interest')->nullable()->after('principal');
                $table->float('escrow')->nullable()->after('interest');
            });
        }
    }

    public function down(): void
    {
        foreach (['bills', 'transactions'] as $table_name) {
            Schema::table($table_name, function (Blueprint $table): void {
                $table->dropColumn(['principal', 'interest', 'escrow']);
            });
        }
    }
};
