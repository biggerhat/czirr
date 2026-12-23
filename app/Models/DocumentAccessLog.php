<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who opened, added, replaced, edited or deleted a family document, and when. Kept when the document goes.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $actor_id
 * @property int|null $family_document_id
 * @property string $title
 * @property string $action
 * @property \Illuminate\Support\Carbon $created_at
 */
class DocumentAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    public static function record(User $actor, FamilyDocument $doc, string $action): void
    {
        self::note($actor, $doc->title, $action, $doc->id);
    }

    /** Any entry: documents use their own actions; `vault_*` and `pet_*` cover the password vault and pet files. */
    public static function note(User $actor, string $title, string $action, ?int $documentId = null): void
    {
        (new self)->forceFill([
            'user_id' => $actor->familyOwnerId(),
            'actor_id' => $actor->id,
            'family_document_id' => $documentId,
            'title' => mb_substr($title, 0, 160),
            'action' => $action,
        ])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
