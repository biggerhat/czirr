<?php

namespace App\Services;

/**
 * Starter packing lists for a trip. Opinionated defaults, not a promise of completeness —
 * the generated to-do list is a normal list that can be edited.
 */
class PackingList
{
    public const KINDS = [
        'beach' => 'Beach / lake',
        'camping' => 'Camping',
        'roadtrip' => 'Road trip',
        'flight' => 'Flight',
        'ski' => 'Ski / winter',
        'city' => 'City break',
    ];

    /** Quantity scales with the length of the trip (nights + 1, capped). */
    private const PER_NIGHT = ['Underwear', 'Socks', 'Shirts'];

    private const BASE_PERSON = ['Underwear', 'Socks', 'Shirts', 'Pants / shorts', 'Pajamas', 'Jacket or sweater', 'Shoes', 'Toothbrush & toothpaste', 'Phone charger', 'Medications'];

    private const KIND_PERSON = [
        'beach' => ['Swimsuit', 'Towel', 'Sunglasses', 'Flip-flops', 'Hat'],
        'camping' => ['Sleeping bag', 'Headlamp', 'Rain jacket', 'Hiking shoes', 'Water bottle'],
        'roadtrip' => ['Something to do in the car', 'Pillow or blanket'],
        'flight' => ['Passport / ID', 'Headphones', 'Neck pillow'],
        'ski' => ['Ski jacket & pants', 'Gloves', 'Goggles', 'Thermal layers', 'Warm hat'],
        'city' => ['Comfortable walking shoes', 'Day bag'],
    ];

    private const BASE_SHARED = ['Tickets & reservations', 'Wallet & keys', 'First-aid kit', 'Snacks', 'Chargers & power bank', 'Hand sanitizer'];

    private const KIND_SHARED = [
        'beach' => ['Sunscreen', 'Beach umbrella', 'Cooler', 'Beach toys'],
        'camping' => ['Tent', 'Camp stove & fuel', 'Lantern', 'Bug spray', 'Firewood', 'Cooler', 'Matches / lighter'],
        'roadtrip' => ['Maps / GPS', 'Car snacks & drinks', 'Cooler', 'Trash bags'],
        'flight' => ['Boarding passes', 'Luggage tags', 'Travel-size toiletries bag'],
        'ski' => ['Lift tickets', 'Boot warmers', 'Lip balm & sunscreen'],
        'city' => ['Hotel confirmation', 'Reusable shopping bag'],
    ];

    /**
     * @param  list<string>  $people  display names
     * @return list<array{name: string, quantity: string|null, person: string|null}>
     */
    public function items(string $kind, int $nights, array $people): array
    {
        $count = (string) max(1, min(14, $nights + 1));
        $items = [];

        foreach ($people as $person) {
            foreach ([...self::BASE_PERSON, ...(self::KIND_PERSON[$kind] ?? [])] as $name) {
                $items[] = ['name' => $name, 'quantity' => in_array($name, self::PER_NIGHT, true) ? $count : null, 'person' => $person];
            }
        }
        foreach ([...self::BASE_SHARED, ...(self::KIND_SHARED[$kind] ?? [])] as $name) {
            $items[] = ['name' => $name, 'quantity' => null, 'person' => null];
        }

        return $items;
    }
}
