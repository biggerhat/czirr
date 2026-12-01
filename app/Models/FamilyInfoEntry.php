<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the family "cheat sheet": Wi-Fi password, pediatrician, allergies, door codes…
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $contact_id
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

    protected $fillable = ['section', 'label', 'value', 'is_secret', 'contact_id'];

    /**
     * The address-book entry this line points at (its live details are shown on the page).
     *
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** Plain-text copy of a contact, kept in `value` so the line still reads right if the contact is deleted. */
    public static function snapshot(Contact $contact): string
    {
        $address = collect([$contact->address_line_1, $contact->address_line_2, $contact->city, $contact->state, $contact->zip])->filter()->implode(', ');

        return collect([trim($contact->first_name.' '.$contact->last_name), $contact->phone, $contact->email, $address])->filter()->implode("\n");
    }

    protected function casts(): array
    {
        return ['is_secret' => 'boolean', 'value' => \App\Casts\RichTextCast::class];
    }
}
