<?php

namespace App\Support;

use App\Events\FamilyDataChanged;
use App\Models\Bill;
use App\Models\BoardPollVote;
use App\Models\BoardPost;
use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\Contact;
use App\Models\Cookbook;
use App\Models\Event;
use App\Models\Expense;
use App\Models\FamilyDocument;
use App\Models\FamilyInfoEntry;
use App\Models\FamilyList;
use App\Models\FamilyListItem;
use App\Models\FamilyMeeting;
use App\Models\FamilyMember;
use App\Models\GalleryAlbum;
use App\Models\GalleryPerson;
use App\Models\GalleryShare;
use App\Models\GalleryTag;
use App\Models\Gathering;
use App\Models\GatheringDish;
use App\Models\GatheringGuest;
use App\Models\GiftIdea;
use App\Models\GridGame;
use App\Models\GrowthMeasurement;
use App\Models\HealthRecord;
use App\Models\Income;
use App\Models\MaintenanceTask;
use App\Models\MealPlanEntry;
use App\Models\MediaItem;
use App\Models\Medication;
use App\Models\MedicationDose;
use App\Models\Memory;
use App\Models\PantryItem;
use App\Models\Pet;
use App\Models\PetLog;
use App\Models\PetMedication;
use App\Models\PetMedicationDose;
use App\Models\PetRecord;
use App\Models\PetWeight;
use App\Models\Place;
use App\Models\PlaceLink;
use App\Models\PlacePhoto;
use App\Models\PlaceVisit;
use App\Models\ReadingLog;
use App\Models\Recipe;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\Ride;
use App\Models\RideOverride;
use App\Models\SavingsEntry;
use App\Models\SchoolItem;
use App\Models\ScoreGame;
use App\Models\Vehicle;
use App\Models\VehicleRecord;
use App\Models\YahtzeeGame;
use Illuminate\Database\Eloquent\Model;

/**
 * Broadcasts a "data changed" ping whenever a family-owned model is saved or
 * deleted, so every open device refreshes through Inertia without polling.
 */
class FamilyRealtime
{
    /** @var array<class-string<Model>, string> model => resource key (see useRealtime.ts) */
    public const MODELS = [
        FamilyList::class => 'lists', FamilyListItem::class => 'lists',
        Chore::class => 'chores', ChoreAssignment::class => 'chores', ChoreCompletion::class => 'chores',
        FamilyMember::class => 'family',
        Reward::class => 'rewards', \App\Models\FamilyGoal::class => 'rewards', \App\Models\ChecklistItem::class => 'chores', RewardRedemption::class => 'rewards',
<<<<<<< HEAD
        BoardPost::class => 'board', BoardPollVote::class => 'board', PantryItem::class => 'pantry', GrowthMeasurement::class => 'growth', Memory::class => 'memories', Place::class => 'places', FamilyDocument::class => 'documents', PlaceVisit::class => 'places', PlaceLink::class => 'places', PlacePhoto::class => 'places', MaintenanceTask::class => 'maintenance', Medication::class => 'health', Ride::class => 'rides', RideOverride::class => 'rides', MedicationDose::class => 'health', FamilyInfoEntry::class => 'info', FamilyMeeting::class => 'meeting', Gathering::class => 'gatherings', GatheringGuest::class => 'gatherings', GatheringDish::class => 'gatherings', HealthRecord::class => 'health-records', Vehicle::class => 'vehicles', VehicleRecord::class => 'vehicles', GiftIdea::class => 'gifts', SchoolItem::class => 'school', \App\Models\MovementLog::class => 'movement', \App\Models\MovementChallenge::class => 'movement', ReadingLog::class => 'school', SavingsEntry::class => 'savings',
=======
        BoardPost::class => 'board', BoardPollVote::class => 'board', PantryItem::class => 'pantry', GrowthMeasurement::class => 'growth', Memory::class => 'memories', Place::class => 'places', FamilyDocument::class => 'documents', PlaceVisit::class => 'places', PlaceLink::class => 'places', PlacePhoto::class => 'places', MaintenanceTask::class => 'maintenance', Medication::class => 'health', Ride::class => 'rides', RideOverride::class => 'rides', MedicationDose::class => 'health', FamilyInfoEntry::class => 'info', FamilyMeeting::class => 'meeting', Gathering::class => 'gatherings', GatheringGuest::class => 'gatherings', GatheringDish::class => 'gatherings', HealthRecord::class => 'health-records', Vehicle::class => 'vehicles', VehicleRecord::class => 'vehicles', GiftIdea::class => 'gifts', SchoolItem::class => 'school', ReadingLog::class => 'school', \App\Models\SchoolPoint::class => 'school', SavingsEntry::class => 'savings',
>>>>>>> main
        Pet::class => 'pets', PetRecord::class => 'pets', PetMedication::class => 'pets', PetMedicationDose::class => 'pets', PetLog::class => 'pets', PetWeight::class => 'pets',
        MealPlanEntry::class => 'meals', Event::class => 'calendar',
        Bill::class => 'budget', Income::class => 'budget', Expense::class => 'budget',
        Contact::class => 'contacts', Recipe::class => 'recipes', Cookbook::class => 'recipes',
        MediaItem::class => 'gallery', GalleryAlbum::class => 'gallery', GalleryTag::class => 'gallery', GalleryPerson::class => 'gallery', GalleryShare::class => 'gallery',
        ScoreGame::class => 'games', GridGame::class => 'games', YahtzeeGame::class => 'games',
    ];

    public static function register(): void
    {
        foreach (self::MODELS as $model => $resource) {
            $ping = fn (Model $m) => self::ping($m, $resource);
            $model::saved($ping);
            $model::deleted($ping);
        }
    }

    public static function enabled(): bool
    {
        return ! in_array(config('broadcasting.default'), [null, 'null', 'log'], true);
    }

    private static function ping(Model $model, string $resource): void
    {
        // Unfinished uploads stay invisible; the item pings once when it becomes ready.
        if (! self::enabled() || ($model instanceof MediaItem && $model->getAttribute('status') !== 'ready')) {
            return;
        }

        $familyId = self::familyId($model);
        if ($familyId) {
            FamilyDataChanged::dispatch($familyId, $resource, auth()->id());
        }
    }

    private static function familyId(Model $model): ?int
    {
        $id = match (true) {
            $model instanceof FamilyListItem => FamilyList::whereKey($model->getAttribute('family_list_id'))->value('user_id'),
            $model instanceof BoardPollVote => BoardPost::whereKey($model->getAttribute('board_post_id'))->value('user_id'),
            $model instanceof RideOverride => Ride::whereKey($model->getAttribute('ride_id'))->value('user_id'),
            $model instanceof ChoreAssignment => Chore::whereKey($model->getAttribute('chore_id'))->value('user_id'),
            $model instanceof ChoreCompletion => FamilyMember::whereKey($model->getAttribute('family_member_id'))->value('user_id'),
            $model instanceof GatheringGuest, $model instanceof GatheringDish => Gathering::whereKey($model->getAttribute('gathering_id'))->value('user_id'),
            default => $model->getAttribute('user_id'),
        };

        return $id ? (int) $id : null;
    }
}
