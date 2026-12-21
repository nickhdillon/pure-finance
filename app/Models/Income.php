<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IncomeFrequency;
use App\Enums\IncomeType;
use Database\Factories\IncomeFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Income extends Model
{
    /** @use HasFactory<IncomeFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'parent_id',
        'rolled_over_from',
        'account_id',
        'category_id',
        'transaction_id',
        'name',
        'amount',
        'type',
        'date',
        'frequency',
        'notes',
        'received',
        'received_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'type' => IncomeType::class,
            'date' => 'date',
            'frequency' => IncomeFrequency::class,
            'received' => 'bool',
            'received_date' => 'date',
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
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
            || $this->frequency !== null
            || $this->children()->exists();
    }

    public function series(): Builder
    {
        $root_id = $this->seriesRootId();

        return self::query()->where(
            fn (Builder $query) => $query->where('id', $root_id)->orWhere('parent_id', $root_id)
        );
    }

    #[Scope]
    protected function unreceived(Builder $query): void
    {
        $query->where('received', false)->whereNull('transaction_id');
    }

    public function status(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match (true) {
                $this->transaction !== null => $this->transaction->status ? 'received' : 'pending',
                $this->received => 'received',
                default => 'upcoming',
            }
        );
    }

    /**
     * Expected income that hasn't come in by its date. Unplanned income has no due date to miss.
     */
    public function isLate(): bool
    {
        return $this->type === IncomeType::EXPECTED
            && $this->status === 'upcoming'
            && $this->date->lt(today('America/Chicago'));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'received' => 'Received',
            'pending' => 'Pending',
            default => $this->isLate() ? 'Late' : 'Upcoming',
        };
    }
}
