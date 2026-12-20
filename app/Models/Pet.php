<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A family pet. Everything about it (records, medications, logs, weights) hangs off this row and is
 * scoped to the family owner via `user_id`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $species
 * @property list<string>|null $feeding_times
 * @property string|null $photo_path
 * @property bool $is_active
 * @property-read string|null $photo_url
 */
class Pet extends Model
{
    public const SPECIES = ['dog', 'cat', 'rabbit', 'bird', 'fish', 'reptile', 'small_mammal', 'horse', 'other'];

    protected $fillable = [
        'name', 'species', 'breed', 'color', 'sex', 'neutered', 'birthdate', 'adopted_on', 'microchip',
        'vet_name', 'vet_phone', 'insurance_provider', 'insurance_policy', 'food', 'feeding_times',
        'allergies', 'notes', 'is_active', 'passed_on',
        'sire_name', 'dam_name', 'lineage_notes', 'source_name', 'source_business', 'source_phone', 'source_email', 'source_address', 'source_notes',
    ];

    /** The storage path stays server-side; pages get `photo_url`. */
    protected $hidden = ['photo_path'];

    protected $appends = ['photo_url'];

    protected static function booted(): void
    {
        static::deleting(function (self $p) {
            PrivatePhoto::delete($p->photo_path);
            // The rows cascade in the database, which skips model events, so remove the files here.
            $p->documents->each->delete();
        });
    }

    protected function casts(): array
    {
        return [
            'neutered' => 'boolean',
            'is_active' => 'boolean',
            'feeding_times' => 'array',
            'birthdate' => 'date:Y-m-d',
            'adopted_on' => 'date:Y-m-d',
            'passed_on' => 'date:Y-m-d',
        ];
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->photo_path ? "/pets/{$this->id}/photo?v=".$this->updated_at->timestamp : null);
    }

    /** @return HasMany<PetRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(PetRecord::class);
    }

    /** @return HasMany<PetMedication, $this> */
    public function medications(): HasMany
    {
        return $this->hasMany(PetMedication::class);
    }

    /** @return HasMany<PetLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(PetLog::class);
    }

    /** @return HasMany<PetDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PetDocument::class);
    }

    /** @return HasMany<PetWeight, $this> */
    public function weights(): HasMany
    {
        return $this->hasMany(PetWeight::class);
    }
}
