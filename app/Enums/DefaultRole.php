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
                // View-only for most modules
                Permission::EventsView->value,
                Permission::RecipesView->value,
                Permission::CookbooksView->value,
                Permission::MealPlansView->value,
                Permission::ChoresView->value,
                Permission::ContactsView->value,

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

                // Kids can read the family journal and add their own entries; editing/removing stays with parents
                Permission::MemoriesView->value,
                Permission::MemoriesCreate->value,

                // Kids can see their school list, add to it and tick things off; editing/removing stays with parents
                Permission::SchoolView->value,
                Permission::SchoolCreate->value,

                // Kids can browse places and add their own finds, photos and visits; editing/removing stays with parents
                Permission::PlacesView->value,
                Permission::PlacesCreate->value,

                // Kids can look at the charts, parents record the numbers
                Permission::GrowthView->value,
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
