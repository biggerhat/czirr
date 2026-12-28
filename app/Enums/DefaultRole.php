<?php

namespace App\Enums;

enum DefaultRole: string
{
    case Admin = 'admin';
    case Parent = 'parent';
    case Child = 'child';

    /**
     * Get the permissions for this default role.
     *
     * @return array<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::values(),
            self::Parent => array_values(array_filter(
                Permission::values(),
                fn (string $p) => $p !== Permission::RolesManage->value,
            )),
            self::Child => [
                // View-only for the calendar and chores. Recipes, meal plans, contacts, memories,
                // places and every health page (growth, records, medications) are deliberately
                // left to the grown-ups.
                Permission::EventsView->value,
                Permission::ChoresView->value,

                // Full list access (matches current child behavior)
                Permission::ListsView->value,
                Permission::ListsCreate->value,
                Permission::ListsEdit->value,
                Permission::ListsDelete->value,

                // Kids can browse and add photos/videos, not reorganise or delete them
                Permission::GalleryView->value,
                Permission::GalleryCreate->value,

                // Kids can see the pets and tap "fed"/"walked" (create); vet records and deletes stay with parents
                Permission::PetsView->value,
                Permission::PetsCreate->value,

                // Kids can see their school list, add to it and tick things off; editing/removing stays with parents
                Permission::SchoolView->value,
                Permission::SchoolCreate->value,
            ],
        };
    }

    /**
     * Get all default role names.
     *
     * @return array<string>
     */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
