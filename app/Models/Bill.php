<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillAlert;
use App\Enums\TransactionType;
use App\Enums\RecurringFrequency;
use App\Models\Concerns\HasPaymentBreakdown;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Bill extends Model
{
    /** @use HasFactory<\Database\Factories\BillFactory> */
    use HasFactory;
    use HasPaymentBreakdown;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'account_id',
        'transfer_to',
        'user_id',
        'parent_id',
        'rolled_over_from',
        'name',
        'type',
        'category_id',
        'amount',
        'date',
        'frequency',
        'notes',
        'paid',
        'paid_date',
        'attachments',
        'first_alert',
        'first_alert_time',
        'first_alert_sent',
        'second_alert',
        'second_alert_time',
        'second_alert_sent'
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'date' => 'date',
            'frequency' => RecurringFrequency::class,
            'paid' => 'bool',
            'paid_date' => 'date',
            'attachments' => 'array',
            'first_alert' => BillAlert::class,
            'second_alert' => BillAlert::class,
            'first_alert_sent' => 'bool',
            'second_alert_sent' => 'bool'
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(Transaction::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function seriesRootId(): int
    {
        return $this->parent_id ?? $this->id;
    }

    public function isInSeries(): bool
    {
        return $this->parent_id !== null
            || $this->frequency !== RecurringFrequency::ONE_TIME
            || $this->children()->exists();
    }

    /**
     * Every bill in the same recurring series as this one, including itself.
     */
    public function series(): Builder
    {
        $root_id = $this->seriesRootId();

        return self::query()->where(
            fn (Builder $query) => $query->where('id', $root_id)->orWhere('parent_id', $root_id)
        );
    }

    /**
     * Bills that aren't paid and have no transaction. Only these are removed when a series
     * changes, since deleting a bill also deletes its transaction.
     */
    #[Scope]
    protected function unpaid(Builder $query): void
    {
        $query->where('paid', false)->whereDoesntHave('transaction');
    }

    public function colorState(): Attribute
    {
        return Attribute::make(
            // A linked transaction decides cleared vs pending; paid with no transaction counts as cleared.
            get: fn () => match (true) {
                $this->transaction !== null => $this->transaction->status ? 'cleared' : 'pending',
                $this->paid => 'cleared',
                default => 'unpaid',
            }
        );
    }
}
