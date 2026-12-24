<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $family_member_id
 * @property string $title
 * @property list<string> $words
 */
class SpellingList extends Model
{
    protected $fillable = ['family_member_id', 'title', 'words'];

    protected function casts(): array
    {
        return ['words' => 'array'];
    }
}
