<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
        'accent',
        'notification_preferences',
    ];

    /**
     * Default notification preferences.
     *
     * @var array<string, bool|int>
     */
    public const DEFAULT_NOTIFICATION_PREFERENCES = [
        'digest_email' => true,
        'digest_push' => true,
        'alerts_push' => true,
        'weekly_recap' => true,
        'digest_hour' => 7,
        'bills_due_days' => 3,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'calendar_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
            'nav_prefs' => 'array',
            'school_points' => 'array',
            'hidden_nav' => 'array',
        ];
    }

    /**
     * Get a notification preference, falling back to the default.
     */
    public function notificationPreference(string $key): mixed
    {
        return ($this->notification_preferences ?? [])[$key]
            ?? self::DEFAULT_NOTIFICATION_PREFERENCES[$key]
            ?? null;
    }

    /** @return HasMany<ApiToken, $this> */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return HasMany<CalendarSubscription, $this> */
    public function calendarSubscriptions(): HasMany
    {
        return $this->hasMany(CalendarSubscription::class);
    }

    public function attendingEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_attendees')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function familyMembers(): HasMany
    {
        return $this->hasMany(FamilyMember::class);
    }

    private bool $linkedFamilyMemberResolved = false;

    private ?FamilyMember $linkedFamilyMemberCache = null;

    private bool $myFamilyMemberResolved = false;

    private ?FamilyMember $myFamilyMemberCache = null;

    /**
     * Get the FamilyMember record linking this user into another user's family.
     * Returns null if the user IS the family owner (not linked elsewhere).
     *
     * Result is cached per-instance so repeated calls within the same request
     * (e.g. familyOwnerId(), familyOwner(), middleware) only hit the DB once.
     */
    public function linkedFamilyMember(): ?FamilyMember
    {
        if (! $this->linkedFamilyMemberResolved) {
            $this->linkedFamilyMemberCache = FamilyMember::where('linked_user_id', $this->id)
                ->where('user_id', '!=', $this->id)
                ->first();
            $this->linkedFamilyMemberResolved = true;
        }

        return $this->linkedFamilyMemberCache;
    }

    /**
     * This user's own entry in the family they belong to — including an owner's own entry, which
     * linkedFamilyMember() deliberately excludes. Cached per instance like linkedFamilyMember().
     */
    public function myFamilyMember(): ?FamilyMember
    {
        if (! $this->myFamilyMemberResolved) {
            $this->myFamilyMemberCache = $this->linkedFamilyMember()
                ?? FamilyMember::where('user_id', $this->id)->where('linked_user_id', $this->id)->first();
            $this->myFamilyMemberResolved = true;
        }

        return $this->myFamilyMemberCache;
    }

    /**
     * Resolve the family owner's user ID.
     * For family owners this returns their own ID; for linked members it
     * returns the ID of the user who owns the family.
     */
    /**
     * Current time in this user's own timezone (UTC when unset). Use this for
     * "today" / "this week" so evenings don't roll over to tomorrow early.
     */
    public function localNow(): Carbon
    {
        return Carbon::now($this->timezone ?: 'UTC');
    }

    public function familyOwnerId(): int
    {
        return $this->linkedFamilyMember()?->user_id ?? $this->id;
    }

    /**
     * Return the family owner User instance.
     * For family owners this returns $this; for linked members it returns
     * the User who owns the family. Use this when you need to create
     * resources via Eloquent relationships (e.g. $owner->chores()->create()).
     */
    public function familyOwner(): self
    {
        $ownerId = $this->familyOwnerId();

        return $ownerId === $this->id ? $this : self::findOrFail($ownerId);
    }

    public function budgetCategories(): HasMany
    {
        return $this->hasMany(BudgetCategory::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function chores(): HasMany
    {
        return $this->hasMany(Chore::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function familyLists(): HasMany
    {
        return $this->hasMany(FamilyList::class);
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    public function cookbooks(): HasMany
    {
        return $this->hasMany(Cookbook::class);
    }

    public function cuisines(): HasMany
    {
        return $this->hasMany(Cuisine::class);
    }

    public function recipeTags(): HasMany
    {
        return $this->hasMany(RecipeTag::class);
    }

    public function familyDocuments(): HasMany
    {
        return $this->hasMany(FamilyDocument::class);
    }

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }

    /** @return HasMany<MovementLog, $this> */
    public function movementLogs(): HasMany
    {
        return $this->hasMany(MovementLog::class);
    }

    /** @return HasMany<MovementChallenge, $this> */
    public function movementChallenges(): HasMany
    {
        return $this->hasMany(MovementChallenge::class);
    }

    /** @return HasMany<SchoolItem, $this> */
    public function schoolItems(): HasMany
    {
        return $this->hasMany(SchoolItem::class);
    }

    /** @return HasMany<ReadingLog, $this> */
    public function readingLogs(): HasMany
    {
        return $this->hasMany(ReadingLog::class);
    }

    /** @return HasMany<GiftIdea, $this> */
    public function giftIdeas(): HasMany
    {
        return $this->hasMany(GiftIdea::class);
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** @return HasMany<HealthRecord, $this> */
    public function healthRecords(): HasMany
    {
        return $this->hasMany(HealthRecord::class);
    }

    /** @return HasMany<Gathering, $this> */
    public function gatherings(): HasMany
    {
        return $this->hasMany(Gathering::class);
    }

    public function memories(): HasMany
    {
        return $this->hasMany(Memory::class);
    }

    public function savingsEntries(): HasMany
    {
        return $this->hasMany(SavingsEntry::class);
    }

    public function mediaItems(): HasMany
    {
        return $this->hasMany(MediaItem::class);
    }

    public function galleryShares(): HasMany
    {
        return $this->hasMany(GalleryShare::class);
    }

    public function galleryAlbums(): HasMany
    {
        return $this->hasMany(GalleryAlbum::class);
    }

    public function galleryTags(): HasMany
    {
        return $this->hasMany(GalleryTag::class);
    }

    public function scoreGames(): HasMany
    {
        return $this->hasMany(ScoreGame::class);
    }

    /** @return HasMany<Ride, $this> */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** @return HasMany<Allowance, $this> */
    public function allowances(): HasMany
    {
        return $this->hasMany(Allowance::class);
    }

    /** @return HasMany<SavingsGoal, $this> */
    public function savingsGoals(): HasMany
    {
        return $this->hasMany(SavingsGoal::class);
    }

    /** @return HasMany<Pet, $this> */
    public function pets(): HasMany
    {
        return $this->hasMany(Pet::class);
    }

    /** @return HasMany<Medication, $this> */
    public function medications(): HasMany
    {
        return $this->hasMany(Medication::class);
    }

    /** @return HasMany<FamilyMeeting, $this> */
    public function familyMeetings(): HasMany
    {
        return $this->hasMany(FamilyMeeting::class);
    }

    /** @return HasMany<FamilyInfoEntry, $this> */
    public function familyInfoEntries(): HasMany
    {
        return $this->hasMany(FamilyInfoEntry::class);
    }

    /** @return HasMany<MaintenanceTask, $this> */
    public function maintenanceTasks(): HasMany
    {
        return $this->hasMany(MaintenanceTask::class);
    }

    /** @return HasMany<GrowthMeasurement, $this> */
    public function growthMeasurements(): HasMany
    {
        return $this->hasMany(GrowthMeasurement::class);
    }

    public function pantryItems(): HasMany
    {
        return $this->hasMany(PantryItem::class);
    }

    public function mealPlanEntries(): HasMany
    {
        return $this->hasMany(MealPlanEntry::class);
    }
}
