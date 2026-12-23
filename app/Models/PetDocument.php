<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Model;

/**
 * A private file attached to a pet (vet PDF, vaccine certificate, insurance card).
 *
 * @property int $id
 * @property int $user_id
 * @property int $pet_id
 * @property string $title
 * @property string $path
 * @property bool $encrypted
 */
class PetDocument extends Model
{
    protected $fillable = ['title', 'original_name', 'mime', 'size'];

    /** The storage path never leaves the server. */
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['encrypted' => 'boolean'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Pet, $this> */
    public function pet(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    protected static function booted(): void
    {
        static::deleting(fn (self $d) => PrivatePhoto::delete($d->path));
    }
}
