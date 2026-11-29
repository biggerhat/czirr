<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Hides restricted albums (and the photos in them) from signed-in users who may not see them.
 *
 * Applied globally to MediaItem and GalleryAlbum on purpose: every query, relation and route binding
 * is covered, so a new code path can't leak a private album by forgetting a filter.
 * Console/queue work and public share pages have no signed-in user and are unrestricted.
 *
 * Who can see a restricted album: the family owner, whoever created it, and the family members it lists.
 */
class GalleryVisibility implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $hidden = fn ($q) => $q->select('ga.id')->from('gallery_albums as ga')
            ->where('ga.restricted', true)
            ->where('ga.user_id', '!=', $user->id)
            ->where(fn ($w) => $w->whereNull('ga.created_by')->orWhere('ga.created_by', '!=', $user->id))
            ->whereNotExists(fn ($e) => $e->select(DB::raw(1))->from('gallery_album_member as gam')
                ->join('family_members as fm', 'fm.id', '=', 'gam.family_member_id')
                ->whereColumn('gam.gallery_album_id', 'ga.id')
                ->where('fm.linked_user_id', $user->id));

        if ($model instanceof \App\Models\GalleryAlbum) {
            $builder->whereNotIn($model->qualifyColumn('id'), $hidden);
        } else {
            $builder->where(fn ($q) => $q->whereNull($model->qualifyColumn('album_id'))
                ->orWhereNotIn($model->qualifyColumn('album_id'), $hidden));
        }
    }
}
