<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property bool $is_active
 * @property int $points
 * @property bool $requires_approval
 * @property bool $rotates_weekly
 * @property bool $rotation_paused
 * @property \Carbon\Carbon|null $last_rotated_on
 * @property-read User $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, FamilyMember> $rotationMembers
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ChoreAssignment> $assignments
 */
class Chore extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'points',
        'requires_approval',
        'rotates_weekly',
        'rotation_paused',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'points' => 'integer',
            'requires_approval' => 'boolean',
            'rotates_weekly' => 'boolean',
            'rotation_paused' => 'boolean',
            'last_rotated_on' => 'date',
            'description' => \App\Casts\RichTextCast::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The ordered pool a rotating chore moves through (position order).
     *
     * @return BelongsToMany<FamilyMember, $this>
     */
    public function rotationMembers(): BelongsToMany
    {
        return $this->belongsToMany(FamilyMember::class, 'chore_rotation_members')->withPivot('position')->orderByPivot('position');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ChoreAssignment::class);
    }
}
