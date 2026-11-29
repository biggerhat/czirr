<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FamilyListItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'is_completed',
        'quantity',
        'notes',
        'category',
        'position',
        'assigned_member_id',
        'due_on',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $item) {
            $item->category ??= \App\Services\AisleClassifier::classify($item->name);
        });
    }

    protected function casts(): array
    {
        return [
            'is_completed' => 'boolean',
            'position' => 'integer',
            'due_on' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'assigned_member_id');
    }

    /** @return BelongsTo<FamilyList, $this> */
    public function familyList(): BelongsTo
    {
        return $this->belongsTo(FamilyList::class);
    }
}
