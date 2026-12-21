<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Category;
use App\Models\Income;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incomes', function (Blueprint $table): void {
            $table->foreignIdFor(Income::class, 'parent_id')
                ->nullable()
                ->after('user_id')
                ->constrained('incomes')
                ->nullOnDelete();
            $table->foreignIdFor(Account::class)
                ->nullable()
                ->after('parent_id')
                ->constrained()
                ->nullOnDelete();
            $table->foreignIdFor(Category::class)
                ->nullable()
                ->after('account_id')
                ->constrained()
                ->nullOnDelete();
            $table->string('frequency')->nullable()->after('date');
            $table->date('received_date')->nullable()->after('received');
        });
    }

    public function down(): void
    {
        Schema::table('incomes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropConstrainedForeignId('account_id');
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn(['frequency', 'received_date']);
        });
    }
};
