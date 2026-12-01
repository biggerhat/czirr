<?php

namespace App\Models;

use App\Casts\RichTextCast;
use App\Enums\RecipeDifficulty;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'ingredients',
        'instructions',
        'prep_time',
        'cook_time',
        'servings',
        'image_url',
        'source_url',
        'cuisine_id',
        'difficulty',
        'notes',
    ];

    /** The stored file path stays server-side; clients get {@see getPhotoUrlAttribute()}. */
    protected $hidden = ['photo_path'];

    protected $appends = ['photo_url'];

    protected static function booted(): void
    {
        static::deleting(fn (Recipe $recipe) => \App\Support\PrivatePhoto::delete($recipe->photo_path));
    }

    /** Own uploaded photo (private, streamed by RecipePhotoController); the imported `image_url` is separate. */
    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? "/recipes/{$this->id}/photo?v=".$this->updated_at->timestamp : null;
    }

    protected function casts(): array
    {
        return [
            'ingredients' => 'array',
            'prep_time' => 'integer',
            'cook_time' => 'integer',
            'servings' => 'integer',
            'difficulty' => RecipeDifficulty::class,
            'instructions' => RichTextCast::class,
            'notes' => RichTextCast::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(RecipeRating::class);
    }

    public function cuisine(): BelongsTo
    {
        return $this->belongsTo(Cuisine::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RecipeTag::class, 'recipe_recipe_tag')->withTimestamps();
    }

    public function cookbooks(): BelongsToMany
    {
        return $this->belongsToMany(Cookbook::class, 'cookbook_recipe')
            ->withPivot('position')
            ->withTimestamps();
    }
}
