<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * "Kroger is always Groceries": remembered the first time a person confirms a category for a merchant
 * in a CSV import, and applied to every later import.
 *
 * @property int $id
 * @property int $user_id
 * @property string $merchant_key
 * @property int $budget_category_id
 */
class MerchantRule extends Model
{
    protected $fillable = ['merchant_key', 'budget_category_id'];

    /** Words banks add around the merchant name; they say nothing about who it is. */
    private const NOISE = ['pos', 'debit', 'purchase', 'card', 'visa', 'sq', 'tst', 'pp', 'payment', 'ach', 'web', 'recurring', 'checkcard', 'the'];

    /** "KROGER #12 SPRINGFIELD OH" → "kroger springfield": letters only, noise dropped, first two words. */
    public static function keyFor(string $description): string
    {
        $text = mb_strtolower($description);
        $text = preg_replace('/[^\p{L}\s]/u', ' ', $text) ?? $text;
        $words = array_values(array_filter(
            preg_split('/\s+/', trim($text)) ?: [],
            fn ($w) => mb_strlen($w) >= 2 && ! in_array($w, self::NOISE, true),
        ));

        return mb_substr(implode(' ', array_slice($words, 0, 2)), 0, 120);
    }
}
