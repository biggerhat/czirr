<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $author_id
 * @property string $body
 * @property bool $is_pinned
 * @property list<string>|null $poll_options
 */
class BoardPost extends Model
{
    protected $fillable = ['user_id', 'author_id', 'body', 'is_pinned', 'poll_options'];

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean', 'poll_options' => 'array', 'body' => \App\Casts\RichTextCast::class];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<BoardPollVote, $this> */
    public function votes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BoardPollVote::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
