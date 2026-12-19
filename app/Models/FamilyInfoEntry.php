<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line of the family "cheat sheet": Wi-Fi password, pediatrician, allergies, door codes…
 *
 * @property int $id
 * @property int $user_id
 * @property string $section
 * @property string $label
 * @property string $value
 * @property bool $is_secret
 */
class FamilyInfoEntry extends Model
{
    public const SECTIONS = [
        'emergency' => 'Emergency contacts',
        'medical' => 'Medical & allergies',
        'school' => 'School',
        'home' => 'Home',
        'pets' => 'Pets & vet',
        'other' => 'Other',
    ];

    protected $fillable = ['section', 'label', 'value', 'is_secret'];

    protected function casts(): array
    {
        return ['is_secret' => 'boolean', 'value' => \App\Casts\RichTextCast::class];
    }
}
