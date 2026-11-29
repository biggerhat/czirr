<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $receipt_path
 * @property-read bool $has_receipt
 */
class Expense extends Model
{
    use HasFactory;

    /** The raw storage path stays server-side; the page only learns whether a receipt exists. */
    protected $hidden = ['receipt_path'];

    protected $appends = ['has_receipt'];

    protected static function booted(): void
    {
        static::deleting(fn (self $e) => \App\Support\PrivatePhoto::delete($e->receipt_path));
    }

    protected function hasReceipt(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::get(fn () => $this->receipt_path !== null);
    }

    protected $fillable = [
        'budget_category_id',
        'bill_id',
        'name',
        'amount',
        'date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'budget_category_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
