<?php

use App\Http\Controllers\AdminHealthController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BonusObjectiveController;
use App\Http\Controllers\BudgetCategoryController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\ChoreAssignmentController;
use App\Http\Controllers\ChoreCompletionController;
use App\Http\Controllers\ChoreController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookbookController;
use App\Http\Controllers\CuisineController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisplayController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventTypeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseImportController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\FamilyAvatarController;
use App\Http\Controllers\FamilyInfoController;
use App\Http\Controllers\FamilyInviteController;
use App\Http\Controllers\FamilyListController;
use App\Http\Controllers\FamilyListItemController;
use App\Http\Controllers\FamilyMemberController;
use App\Http\Controllers\FamilyMenuController;
use App\Http\Controllers\GalleryAlbumController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GalleryEngagementController;
use App\Http\Controllers\GalleryPersonController;
use App\Http\Controllers\GalleryShareController;
use App\Http\Controllers\GalleryTagController;
use App\Http\Controllers\GalleryToolsController;
use App\Http\Controllers\GatheringController;
use App\Http\Controllers\GiftController;
use App\Http\Controllers\GridGameController;
use App\Http\Controllers\GrowthController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MealPlanController;
use App\Http\Controllers\MedicationController;
use App\Http\Controllers\MemoryController;
use App\Http\Controllers\MyDayController;
use App\Http\Controllers\PantryController;
use App\Http\Controllers\PetCareController;
use App\Http\Controllers\PetController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PlaceExtrasController;
use App\Http\Controllers\RecipeActionsController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\RecipeImportController;
use App\Http\Controllers\RecipePhotoController;
use App\Http\Controllers\RecipeRatingController;
use App\Http\Controllers\RecipeTagController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\RideController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RsvpController;
use App\Http\Controllers\SavingsController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\ScoreboardController;
use App\Http\Controllers\ScoreGameController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleLookupController;
use App\Http\Controllers\YahtzeeGameController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('calendar/feed/{token}.ics', [CalendarFeedController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->middleware('throttle:60,1')
    ->name('calendar.feed');

// Public gallery share links (no login): unguessable token, hashed at rest, optional expiry.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('s/{token}', [GalleryShareController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('gallery.shared.show');
    Route::get('s/{token}/zip', [GalleryShareController::class, 'zip'])->where('token', '[A-Za-z0-9]{40}')->name('gallery.shared.zip');
    Route::get('s/file/{share}/{mediaItem}/{kind}', [GalleryShareController::class, 'file'])->middleware('signed')->name('gallery.shared.file');
});
// Public RSVP page (no login): unguessable token, hashed at rest; answers are rate-limited per address.
Route::get('rsvp/{token}', [RsvpController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('rsvp.show');
Route::post('rsvp/{token}', [RsvpController::class, 'respond'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('rsvp.respond');
Route::get('invite/{token}', [FamilyInviteController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('invite.show');
Route::post('invite/{token}/accept', [FamilyInviteController::class, 'accept'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware(['auth', 'throttle:10,1'])->name('invite.accept');

// Notification buttons: a signed, short-lived URL minted for one person and one dose; no session (the service worker posts it).
Route::post('push-action/dose/{id}/{user}', [\App\Http\Controllers\PushActionController::class, 'dose'])
    ->whereNumber(['id', 'user'])->middleware(['signed', 'throttle:30,1'])->name('push-action.dose');

Route::get('/offline', fn () => view('offline'));

Route::get('/', function () {
    if (auth()->check()) {
        return redirect('/dashboard');
    }

    return Inertia::render('Welcome', [
        'canRegister' => Route::has('register'),
    ]);
})->name('home');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'family'])->name('dashboard');

Route::middleware(['auth', 'verified', 'family', 'owns.models', 'throttle:family'])->group(function () {
    // Wall-tablet display (read-only; sections shown depend on the viewer's permissions)
    Route::get('display', [DisplayController::class, 'index'])->name('display');

    // Calendar (no specific permission — all authenticated family members can view)
    Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');

    // Subscribed outside calendars (school, sports…): read-only copies kept in step with their .ics link
    Route::get('calendar/subscriptions', [\App\Http\Controllers\CalendarSubscriptionController::class, 'index'])->middleware('permission:events.view')->name('calendar.subscriptions');
    Route::post('calendar/subscriptions', [\App\Http\Controllers\CalendarSubscriptionController::class, 'store'])->middleware(['permission:events.edit', 'throttle:10,1'])->name('calendar.subscriptions.store');
    Route::put('calendar/subscriptions/{subscription}', [\App\Http\Controllers\CalendarSubscriptionController::class, 'update'])->middleware('permission:events.edit')->name('calendar.subscriptions.update');
    Route::post('calendar/subscriptions/{subscription}/sync', [\App\Http\Controllers\CalendarSubscriptionController::class, 'sync'])->middleware('throttle:10,1')->name('calendar.subscriptions.sync');
    Route::delete('calendar/subscriptions/{subscription}', [\App\Http\Controllers\CalendarSubscriptionController::class, 'destroy'])->name('calendar.subscriptions.destroy');

    // Weather (Open-Meteo); the family chooses a location once
    Route::get('calendar/google', [\App\Http\Controllers\GoogleCalendarController::class, 'index'])->middleware('permission:events.view')->name('google.index');
    Route::middleware('permission:family.edit')->group(function () {
        Route::get('calendar/google/connect', [\App\Http\Controllers\GoogleCalendarController::class, 'connect'])->name('google.connect');
        Route::get('calendar/google/callback', [\App\Http\Controllers\GoogleCalendarController::class, 'callback'])->name('google.callback');
        Route::post('calendar/google/sync', [\App\Http\Controllers\GoogleCalendarController::class, 'sync'])->middleware('throttle:6,1')->name('google.sync');
        Route::delete('calendar/google', [\App\Http\Controllers\GoogleCalendarController::class, 'destroy'])->name('google.destroy');
    });
    Route::put('holidays', [\App\Http\Controllers\HolidayController::class, 'update'])->middleware('permission:family.edit')->name('holidays.update');
    Route::get('weather', [\App\Http\Controllers\WeatherController::class, 'show'])->name('weather.show');
    Route::get('weather/search', [\App\Http\Controllers\WeatherController::class, 'search'])->middleware('throttle:30,1')->name('weather.search');
    Route::put('weather', [\App\Http\Controllers\WeatherController::class, 'update'])->name('weather.update');
    Route::delete('weather', [\App\Http\Controllers\WeatherController::class, 'destroy'])->name('weather.destroy');

    // Events
    Route::get('events', [EventController::class, 'index'])->name('events.index');
    Route::get('events/conflicts', [\App\Http\Controllers\AvailabilityController::class, 'conflicts'])->middleware('throttle:120,1')->name('events.conflicts');
    Route::get('events/free-times', [\App\Http\Controllers\AvailabilityController::class, 'freeTimes'])->middleware('throttle:30,1')->name('events.free-times');
    Route::post('events', [EventController::class, 'store'])->middleware('permission:events.create')->name('events.store');
    Route::patch('events/{event}/move', [EventController::class, 'move'])->middleware('permission:events.edit')->name('events.move');
    Route::put('events/{event}', [EventController::class, 'update'])->middleware('permission:events.edit')->name('events.update');
    Route::delete('events/{event}', [EventController::class, 'destroy'])->middleware('permission:events.delete')->name('events.destroy');

    // Event Types
    Route::post('event-types', [EventTypeController::class, 'store'])->middleware('permission:events.create');

    // Lists
    Route::get('quick-add/options', [\App\Http\Controllers\QuickAddController::class, 'options'])->middleware('throttle:60,1')->name('quick-add.options');
    Route::get('lists', [FamilyListController::class, 'index'])->name('lists.index');
    Route::get('lists/{familyList}', [FamilyListController::class, 'show'])->name('lists.show');
    Route::post('lists', [FamilyListController::class, 'store'])->middleware('permission:lists.create');
    Route::post('trips', [TripController::class, 'store'])->middleware(['permission:lists.create', 'throttle:20,1'])->name('trips.store');
    Route::put('lists/{familyList}', [FamilyListController::class, 'update'])->middleware('permission:lists.edit');
    Route::delete('lists/{familyList}', [FamilyListController::class, 'destroy'])->middleware('permission:lists.delete');
    Route::patch('lists/{familyList}/pin', [FamilyListController::class, 'togglePin'])->middleware('permission:lists.edit');

    Route::post('lists/{familyList}/items', [FamilyListItemController::class, 'store'])->middleware('permission:lists.edit');
    Route::delete('lists/{familyList}/items/completed', [FamilyListItemController::class, 'clearCompleted'])->middleware('permission:lists.edit');
    Route::put('list-items/{familyListItem}', [FamilyListItemController::class, 'update'])->middleware('permission:lists.edit');
    Route::patch('list-items/{familyListItem}/toggle', [FamilyListItemController::class, 'toggleComplete'])->middleware('permission:lists.edit');
    Route::delete('list-items/{familyListItem}', [FamilyListItemController::class, 'destroy'])->middleware('permission:lists.delete');

    // Family board
    Route::get('board', [BoardController::class, 'index'])->middleware('permission:lists.view')->name('board.index');
    Route::post('board', [BoardController::class, 'store'])->middleware(['permission:lists.create', 'throttle:20,1'])->name('board.store');
    Route::post('board/{post}/vote', [BoardController::class, 'vote'])->middleware(['permission:lists.view', 'throttle:60,1'])->name('board.vote');
    Route::patch('board/{post}/pin', [BoardController::class, 'togglePin'])->middleware('permission:family.edit')->name('board.pin');
    Route::delete('board/{post}', [BoardController::class, 'destroy'])->middleware('permission:lists.view')->name('board.destroy');

    // Recipes
    Route::get('recipes', [RecipeController::class, 'index'])->middleware('permission:recipes.view')->name('recipes.index');
    Route::post('recipes/import', RecipeImportController::class)->middleware(['permission:recipes.create', 'throttle:20,1'])->name('recipes.import');
    Route::put('recipes/{recipe}/rating', [RecipeRatingController::class, 'update'])->middleware('permission:recipes.view')->name('recipes.rating.update');
    Route::delete('recipes/{recipe}/rating', [RecipeRatingController::class, 'destroy'])->middleware('permission:recipes.view')->name('recipes.rating.destroy');
    Route::get('recipes/create', [RecipeController::class, 'create'])->middleware('permission:recipes.create')->name('recipes.create');
    Route::get('recipes/{recipe}/edit', [RecipeController::class, 'edit'])->middleware('permission:recipes.edit')->name('recipes.edit');
    Route::get('recipes/{recipe}', [RecipeController::class, 'show'])->middleware('permission:recipes.view')->name('recipes.show');
    Route::post('recipes', [RecipeController::class, 'store'])->middleware('permission:recipes.create');
    Route::put('recipes/{recipe}', [RecipeController::class, 'update'])->middleware('permission:recipes.edit');
    Route::delete('recipes/{recipe}', [RecipeController::class, 'destroy'])->middleware('permission:recipes.delete');
    Route::get('recipes/{recipe}/photo', [RecipePhotoController::class, 'show'])->middleware('permission:recipes.view')->name('recipes.photo.show');
    Route::post('recipes/{recipe}/photo', [RecipePhotoController::class, 'store'])->middleware(['permission:recipes.edit', 'throttle:30,1'])->name('recipes.photo.store');
    Route::delete('recipes/{recipe}/photo', [RecipePhotoController::class, 'destroy'])->middleware('permission:recipes.edit')->name('recipes.photo.destroy');
    Route::post('recipes/{recipe}/duplicate', [RecipeActionsController::class, 'duplicate'])->middleware(['permission:recipes.create', 'throttle:30,1'])->name('recipes.duplicate');
    Route::post('recipes/{recipe}/add-to-list', [RecipeActionsController::class, 'addToList'])->middleware(['permission:lists.edit', 'throttle:30,1'])->name('recipes.add-to-list');

    // Cuisines
    Route::post('cuisines', [CuisineController::class, 'store'])->middleware('permission:cuisines.create');
    Route::delete('cuisines/{cuisine}', [CuisineController::class, 'destroy'])->middleware('permission:cuisines.delete');

    // Recipe Tags
    Route::post('recipe-tags', [RecipeTagController::class, 'store'])->middleware('permission:recipe-tags.create');
    Route::delete('recipe-tags/{recipeTag}', [RecipeTagController::class, 'destroy'])->middleware('permission:recipe-tags.delete');

    // Cookbooks
    Route::get('cookbooks', [CookbookController::class, 'index'])->middleware('permission:cookbooks.view')->name('cookbooks.index');
    Route::get('cookbooks/{cookbook}', [CookbookController::class, 'show'])->middleware('permission:cookbooks.view')->name('cookbooks.show');
    Route::post('cookbooks', [CookbookController::class, 'store'])->middleware('permission:cookbooks.create');
    Route::put('cookbooks/{cookbook}', [CookbookController::class, 'update'])->middleware('permission:cookbooks.edit');
    Route::delete('cookbooks/{cookbook}', [CookbookController::class, 'destroy'])->middleware('permission:cookbooks.delete');
    Route::post('cookbooks/{cookbook}/recipes', [CookbookController::class, 'addRecipe'])->middleware('permission:cookbooks.edit');
    Route::delete('cookbooks/{cookbook}/recipes/{recipe}', [CookbookController::class, 'removeRecipe'])->middleware('permission:cookbooks.edit');

    // Meal Plans
    Route::get('meal-plans', [MealPlanController::class, 'index'])->middleware('permission:meal-plans.view')->name('meal-plans.index');
    Route::post('meal-plan-entries', [MealPlanController::class, 'store'])->middleware('permission:meal-plans.create');
    Route::put('meal-plan-entries/{mealPlanEntry}', [MealPlanController::class, 'update'])->middleware('permission:meal-plans.edit');
    Route::delete('meal-plan-entries/{mealPlanEntry}', [MealPlanController::class, 'destroy'])->middleware('permission:meal-plans.delete');
    Route::get('meal-plans/suggestions', [MealPlanController::class, 'suggestions'])->middleware('permission:meal-plans.view')->name('meal-plans.suggestions');
    Route::post('meal-plans/copy-previous-week', [MealPlanController::class, 'copyPreviousWeek'])->middleware('permission:meal-plans.create')->name('meal-plans.copy-week');
    Route::post('meal-plans/generate-grocery-list', [MealPlanController::class, 'generateGroceryList'])->middleware('permission:meal-plans.generate-grocery-list');

    // Pantry staples (skipped when generating grocery lists)
    // Barcode → product name (Open Food Facts); used by the list and pantry add rows
    Route::get('address/check', [\App\Http\Controllers\AddressController::class, 'check'])->middleware(['permission:places.create|places.edit|contacts.create|contacts.edit', 'throttle:20,1'])->name('address.check');
    Route::get('products/barcode/{code}', [\App\Http\Controllers\ProductController::class, 'barcode'])->middleware(['permission:lists.view', 'throttle:30,1'])->name('products.barcode');
    Route::get('pantry', [PantryController::class, 'index'])->middleware('permission:meal-plans.view')->name('pantry.index');
    Route::get('pantry/cook-with', [PantryController::class, 'cookWith'])->middleware('permission:recipes.view')->name('pantry.cook-with');
    Route::post('pantry', [PantryController::class, 'store'])->middleware('permission:meal-plans.edit')->name('pantry.store');
    Route::delete('pantry/{pantryItem}', [PantryController::class, 'destroy'])->middleware('permission:meal-plans.edit')->name('pantry.destroy');

    // Medications + dose log (growth.* permissions: parents manage, kids view)
    Route::get('health-records', [HealthRecordController::class, 'index'])->middleware('permission:growth.view')->name('health-records.index');
    Route::post('health-records', [HealthRecordController::class, 'store'])->middleware(['permission:growth.create', 'throttle:60,1'])->name('health-records.store');
    Route::delete('health-records/{record}', [HealthRecordController::class, 'destroy'])->middleware('permission:growth.delete')->name('health-records.destroy');
    Route::get('health', [MedicationController::class, 'index'])->middleware('permission:growth.view')->name('health.index');
    Route::get('health/medications/lookup', [\App\Http\Controllers\DrugLookupController::class, 'suggest'])->middleware(['permission:growth.create', 'throttle:30,1'])->name('health.lookup');
    Route::get('health/medications/{medication}/about', [\App\Http\Controllers\DrugLookupController::class, 'about'])->middleware(['permission:growth.view', 'throttle:20,1'])->name('health.about');
    Route::post('health/medications', [MedicationController::class, 'store'])->middleware('permission:growth.create')->name('health.store');
    Route::put('health/medications/{medication}', [MedicationController::class, 'update'])->middleware('permission:growth.edit')->name('health.update');
    Route::delete('health/medications/{medication}', [MedicationController::class, 'destroy'])->middleware('permission:growth.delete')->name('health.destroy');
    Route::post('health/medications/{medication}/dose', [MedicationController::class, 'dose'])->middleware('permission:growth.create')->name('health.dose');

    // Carpool / pickup schedule
    Route::get('rides', [RideController::class, 'index'])->middleware('permission:events.view')->name('rides.index');
    Route::post('rides', [RideController::class, 'store'])->middleware('permission:events.create')->name('rides.store');
    Route::put('rides/{ride}', [RideController::class, 'update'])->middleware('permission:events.edit')->name('rides.update');
    Route::delete('rides/{ride}', [RideController::class, 'destroy'])->middleware('permission:events.delete')->name('rides.destroy');
    Route::put('rides/{ride}/driver', [RideController::class, 'driver'])->middleware(['permission:events.view', 'throttle:60,1'])->name('rides.driver');

    // Family member profile photos (any family member can view; parents or the person themself can change)
    Route::get('family/{familyMember}/avatar', [FamilyAvatarController::class, 'show'])->name('family.avatar.show');
    Route::post('family/{familyMember}/avatar', [FamilyAvatarController::class, 'store'])->middleware('throttle:20,1')->name('family.avatar.store');
    Route::delete('family/{familyMember}/avatar', [FamilyAvatarController::class, 'destroy'])->name('family.avatar.destroy');

    // Family cheat sheet (Wi-Fi, doctors, allergies, codes)
    Route::get('meeting', [\App\Http\Controllers\FamilyMeetingController::class, 'index'])->middleware('permission:family.view')->name('meeting.index');
    Route::put('meeting', [\App\Http\Controllers\FamilyMeetingController::class, 'update'])->middleware(['permission:family.edit', 'throttle:60,1'])->name('meeting.update');
    Route::get('emergency', \App\Http\Controllers\EmergencySheetController::class.'@show')->middleware('permission:family.view')->name('emergency.show');
    Route::get('info', [FamilyInfoController::class, 'index'])->middleware('permission:family.view')->name('info.index');
    Route::post('info', [FamilyInfoController::class, 'store'])->middleware('permission:family.create')->name('info.store');
    Route::post('info/{entry}/contact', [FamilyInfoController::class, 'saveAsContact'])->middleware(['permission:family.edit', 'permission:contacts.create', 'throttle:30,1'])->name('info.contact');
    Route::put('info/{entry}', [FamilyInfoController::class, 'update'])->middleware('permission:family.edit')->name('info.update');
    Route::delete('info/{entry}', [FamilyInfoController::class, 'destroy'])->middleware('permission:family.delete')->name('info.destroy');

    // Pets (kids can look and tap fed/walked; parents manage the file)
    Route::get('pets', [PetController::class, 'index'])->middleware('permission:pets.view')->name('pets.index');
    Route::post('pets', [PetController::class, 'store'])->middleware('permission:pets.create')->name('pets.store');
    Route::get('pets/{pet}', [PetController::class, 'show'])->middleware('permission:pets.view')->name('pets.show');
    Route::put('pets/{pet}', [PetController::class, 'update'])->middleware('permission:pets.edit')->name('pets.update');
    Route::delete('pets/{pet}', [PetController::class, 'destroy'])->middleware('permission:pets.delete')->name('pets.destroy');
    Route::get('pets/{pet}/photo', [PetController::class, 'photo'])->middleware('permission:pets.view')->name('pets.photo');
    Route::post('pets/{pet}/photo', [PetController::class, 'storePhoto'])->middleware(['permission:pets.edit', 'throttle:30,1'])->name('pets.photo.store');
    Route::delete('pets/{pet}/photo', [PetController::class, 'destroyPhoto'])->middleware('permission:pets.edit')->name('pets.photo.destroy');
    Route::post('pets/{pet}/records', [PetCareController::class, 'storeRecord'])->middleware('permission:pets.edit')->name('pets.records.store');
    Route::put('pet-records/{record}', [PetCareController::class, 'updateRecord'])->middleware('permission:pets.edit')->name('pets.records.update');
    Route::delete('pet-records/{record}', [PetCareController::class, 'destroyRecord'])->middleware('permission:pets.delete')->name('pets.records.destroy');
    Route::post('pets/{pet}/medications', [PetCareController::class, 'storeMedication'])->middleware('permission:pets.edit')->name('pets.meds.store');
    Route::put('pet-medications/{medication}', [PetCareController::class, 'updateMedication'])->middleware('permission:pets.edit')->name('pets.meds.update');
    Route::delete('pet-medications/{medication}', [PetCareController::class, 'destroyMedication'])->middleware('permission:pets.delete')->name('pets.meds.destroy');
    Route::post('pet-medications/{medication}/dose', [PetCareController::class, 'dose'])->middleware('permission:pets.create')->name('pets.meds.dose');
    Route::post('pets/{pet}/logs', [PetCareController::class, 'storeLog'])->middleware('permission:pets.create')->name('pets.logs.store');
    Route::delete('pet-logs/{log}', [PetCareController::class, 'destroyLog'])->middleware('permission:pets.delete')->name('pets.logs.destroy');
    Route::post('pets/{pet}/documents', [PetCareController::class, 'storeDocument'])->middleware(['permission:pets.edit', 'throttle:30,1'])->name('pets.documents.store');
    Route::get('pet-documents/{document}', [PetCareController::class, 'showDocument'])->middleware('permission:pets.view')->name('pets.documents.show');
    Route::delete('pet-documents/{document}', [PetCareController::class, 'destroyDocument'])->middleware('permission:pets.delete')->name('pets.documents.destroy');
    Route::post('pets/{pet}/chore', [PetCareController::class, 'createChore'])->middleware('permission:chores.create')->name('pets.chore');
    Route::post('pets/{pet}/weights', [PetCareController::class, 'storeWeight'])->middleware('permission:pets.edit')->name('pets.weights.store');
    Route::delete('pet-weights/{weight}', [PetCareController::class, 'destroyWeight'])->middleware('permission:pets.delete')->name('pets.weights.destroy');

    // Home / car / pet maintenance (reads: chores.view, writes: chores.edit)
    Route::get('maintenance', [MaintenanceController::class, 'index'])->middleware('permission:chores.view')->name('maintenance.index');
    Route::post('maintenance', [MaintenanceController::class, 'store'])->middleware('permission:chores.edit')->name('maintenance.store');
    Route::put('maintenance/{task}', [MaintenanceController::class, 'update'])->middleware('permission:chores.edit')->name('maintenance.update');
    Route::delete('maintenance/{task}', [MaintenanceController::class, 'destroy'])->middleware('permission:chores.edit')->name('maintenance.destroy');
    Route::post('maintenance/{task}/done', [MaintenanceController::class, 'complete'])->middleware('permission:chores.edit')->name('maintenance.done');

    // Growth tracking (height / weight vs. CDC reference curves)
    // Places to remember (kids: view + add; parents edit/delete). Photo/link/visit routes come first so
    // `places/photos/…` is never read as a place id.
    Route::get('places/photos/{photo}', [PlaceExtrasController::class, 'photo'])->middleware('permission:places.view')->name('places.photos.show');
    Route::delete('places/photos/{photo}', [PlaceExtrasController::class, 'destroyPhoto'])->middleware('permission:places.edit')->name('places.photos.destroy');
    Route::delete('places/links/{link}', [PlaceExtrasController::class, 'destroyLink'])->middleware('permission:places.edit')->name('places.links.destroy');
    Route::delete('places/visits/{visit}', [PlaceExtrasController::class, 'destroyVisit'])->middleware('permission:places.edit')->name('places.visits.destroy');
    Route::put('places/home', [\App\Http\Controllers\HomeAddressController::class, 'update'])->middleware(['permission:family.edit', 'throttle:20,1'])->name('places.home.update');
    Route::delete('places/home', [\App\Http\Controllers\HomeAddressController::class, 'destroy'])->middleware('permission:family.edit')->name('places.home.destroy');
    Route::get('places', [PlaceController::class, 'index'])->middleware('permission:places.view')->name('places.index');
    Route::post('places', [PlaceController::class, 'store'])->middleware(['permission:places.create', 'throttle:60,1'])->name('places.store');
    Route::get('places/{place}', [PlaceController::class, 'show'])->middleware('permission:places.view')->name('places.show');
    Route::put('places/{place}', [PlaceController::class, 'update'])->middleware('permission:places.edit')->name('places.update');
    Route::delete('places/{place}', [PlaceController::class, 'destroy'])->middleware('permission:places.delete')->name('places.destroy');
    Route::post('places/{place}/photos', [PlaceExtrasController::class, 'storePhoto'])->middleware(['permission:places.create', 'throttle:30,1'])->name('places.photos.store');
    Route::post('places/{place}/cover', [PlaceExtrasController::class, 'cover'])->middleware('permission:places.edit')->name('places.cover');
    Route::post('places/{place}/links', [PlaceExtrasController::class, 'storeLink'])->middleware(['permission:places.create', 'throttle:60,1'])->name('places.links.store');
    Route::post('places/{place}/visits', [PlaceExtrasController::class, 'storeVisit'])->middleware(['permission:places.create', 'throttle:60,1'])->name('places.visits.store');

    // Family documents (parents only: the child role has no documents.* permission)
    Route::get('documents', [\App\Http\Controllers\DocumentController::class, 'index'])->middleware('permission:documents.view')->name('documents.index');
    Route::post('documents', [\App\Http\Controllers\DocumentController::class, 'store'])->middleware(['permission:documents.create', 'throttle:30,1'])->name('documents.store');
    // Password vault (parents only; reuses documents.*). Items are sealed with a key that only a PIN opens.
    Route::get('vault', [\App\Http\Controllers\VaultController::class, 'index'])->middleware('permission:documents.view')->name('vault.index');
    Route::post('vault/setup', [\App\Http\Controllers\VaultController::class, 'setup'])->middleware(['permission:documents.create', 'throttle:10,1'])->name('vault.setup');
    Route::post('vault/unlock', [\App\Http\Controllers\VaultController::class, 'unlock'])->middleware(['permission:documents.view', 'throttle:20,1'])->name('vault.unlock');
    Route::post('vault/lock', [\App\Http\Controllers\VaultController::class, 'lock'])->middleware('permission:documents.view')->name('vault.lock');
    Route::post('vault/items', [\App\Http\Controllers\VaultController::class, 'store'])->middleware(['permission:documents.create', 'throttle:60,1'])->name('vault.items.store');
    Route::put('vault/items/{item}', [\App\Http\Controllers\VaultController::class, 'update'])->middleware(['permission:documents.edit', 'throttle:60,1'])->name('vault.items.update');
    Route::delete('vault/items/{item}', [\App\Http\Controllers\VaultController::class, 'destroy'])->middleware('permission:documents.delete')->name('vault.items.destroy');
    Route::post('vault/access', [\App\Http\Controllers\VaultController::class, 'grant'])->middleware(['permission:documents.edit', 'throttle:10,1'])->name('vault.access.grant');
    Route::post('vault/emergency', [\App\Http\Controllers\VaultEmergencyController::class, 'store'])->middleware(['permission:documents.edit', 'throttle:15,1'])->name('vault.emergency.store');
    Route::delete('vault/emergency', [\App\Http\Controllers\VaultEmergencyController::class, 'destroy'])->middleware('permission:documents.edit')->name('vault.emergency.destroy');
    Route::post('vault/emergency/request', [\App\Http\Controllers\VaultEmergencyController::class, 'request'])->middleware(['permission:documents.view', 'throttle:10,1'])->name('vault.emergency.request');
    Route::post('vault/emergency/cancel', [\App\Http\Controllers\VaultEmergencyController::class, 'cancel'])->middleware(['permission:documents.view', 'throttle:10,1'])->name('vault.emergency.cancel');
    Route::post('vault/emergency/open', [\App\Http\Controllers\VaultEmergencyController::class, 'open'])->middleware(['permission:documents.view', 'throttle:10,1'])->name('vault.emergency.open');
    Route::delete('vault/access/{userId}', [\App\Http\Controllers\VaultController::class, 'revoke'])->whereNumber('userId')->middleware('permission:documents.edit')->name('vault.access.revoke');
    Route::get('documents/activity', [\App\Http\Controllers\DocumentController::class, 'activity'])->middleware('permission:documents.view')->name('documents.activity');
    // Opening a file asks for the vault PIN (or, without one, the account password again), so a borrowed phone or an open laptop isn't enough.
    Route::get('documents/{document}/file', [\App\Http\Controllers\DocumentController::class, 'file'])->middleware(['permission:documents.view', 'vault.gate', 'throttle:60,1'])->name('documents.file');
    Route::post('documents/{document}', [\App\Http\Controllers\DocumentController::class, 'update'])->middleware(['permission:documents.edit', 'throttle:30,1'])->name('documents.update');
    Route::delete('documents/{document}', [\App\Http\Controllers\DocumentController::class, 'destroy'])->middleware('permission:documents.delete')->name('documents.destroy');

    // School tracker (kids: view + add + tick off; parents edit/delete)
    Route::get('movement', [\App\Http\Controllers\MovementController::class, 'index'])->middleware('permission:chores.view')->name('movement.index');
    Route::post('movement/logs', [\App\Http\Controllers\MovementController::class, 'store'])->middleware(['permission:chores.view', 'throttle:60,1'])->name('movement.logs.store');
    Route::delete('movement/logs/{log}', [\App\Http\Controllers\MovementController::class, 'destroy'])->middleware('permission:chores.view')->name('movement.logs.destroy');
    Route::post('movement/challenges', [\App\Http\Controllers\MovementController::class, 'storeChallenge'])->middleware('permission:chores.edit')->name('movement.challenges.store');
    Route::delete('movement/challenges/{challenge}', [\App\Http\Controllers\MovementController::class, 'destroyChallenge'])->middleware('permission:chores.edit')->name('movement.challenges.destroy');
    Route::get('my-weight', [\App\Http\Controllers\PersonalWeightController::class, 'index'])->name('my-weight.index');
    Route::post('my-weight', [\App\Http\Controllers\PersonalWeightController::class, 'store'])->middleware('throttle:60,1')->name('my-weight.store');
    Route::delete('my-weight/{id}', [\App\Http\Controllers\PersonalWeightController::class, 'destroy'])->whereNumber('id')->name('my-weight.destroy');
    // Family bookshelf (reuses the school permissions: kids add to their own shelf)
    Route::get('books', [\App\Http\Controllers\BookshelfController::class, 'index'])->middleware('permission:school.view')->name('books.index');
    Route::get('books/search', [\App\Http\Controllers\BookshelfController::class, 'search'])->middleware(['permission:school.create', 'throttle:30,1'])->name('books.search');
    Route::post('books', [\App\Http\Controllers\BookshelfController::class, 'store'])->middleware(['permission:school.create', 'throttle:60,1'])->name('books.store');
    Route::put('books/goal', [\App\Http\Controllers\BookshelfController::class, 'goal'])->middleware(['permission:school.create', 'throttle:30,1'])->name('books.goal');
    Route::patch('books/shelf/{entry}', [\App\Http\Controllers\BookshelfController::class, 'update'])->middleware(['permission:school.create', 'throttle:60,1'])->name('books.shelf.update');
    Route::delete('books/shelf/{entry}', [\App\Http\Controllers\BookshelfController::class, 'destroy'])->middleware('permission:school.create')->name('books.shelf.destroy');
    Route::patch('books/{book}/owned', [\App\Http\Controllers\BookshelfController::class, 'owned'])->middleware(['permission:school.create', 'throttle:60,1'])->name('books.owned');
    Route::post('books/{book}/recommend', [\App\Http\Controllers\BookshelfController::class, 'recommend'])->middleware(['permission:school.create', 'throttle:30,1'])->name('books.recommend');

    Route::get('school', [SchoolController::class, 'index'])->middleware('permission:school.view')->name('school.index');
    Route::post('school/items', [SchoolController::class, 'storeItem'])->middleware(['permission:school.create', 'throttle:60,1'])->name('school.items.store');
    Route::put('school/items/{item}', [SchoolController::class, 'updateItem'])->middleware('permission:school.edit')->name('school.items.update');
    Route::post('school/items/{item}/toggle', [SchoolController::class, 'toggle'])->middleware('permission:school.create')->name('school.items.toggle');
    Route::put('school/points', [SchoolController::class, 'savePoints'])->middleware(['permission:family.edit', 'throttle:20,1'])->name('school.points.save');
    Route::post('school/items/{item}/approve', [SchoolController::class, 'approveItem'])->middleware(['permission:school.edit', 'throttle:60,1'])->name('school.items.approve');
    Route::post('school/reading/{reading}/approve', [SchoolController::class, 'approveReading'])->middleware(['permission:school.edit', 'throttle:60,1'])->name('school.reading.approve');
    Route::delete('school/items/{item}', [SchoolController::class, 'destroyItem'])->middleware('permission:school.delete')->name('school.items.destroy');
    Route::get('school/books', [SchoolController::class, 'books'])->middleware(['permission:school.create', 'throttle:30,1'])->name('school.books');
    Route::post('school/reading', [SchoolController::class, 'storeReading'])->middleware(['permission:school.create', 'throttle:60,1'])->name('school.reading.store');
    Route::delete('school/reading/{reading}', [SchoolController::class, 'destroyReading'])->middleware('permission:school.delete')->name('school.reading.destroy');

    // Gift ideas (parents only)
    Route::get('gifts', [GiftController::class, 'index'])->middleware('permission:gifts.view')->name('gifts.index');
    Route::post('gifts', [GiftController::class, 'store'])->middleware(['permission:gifts.create', 'throttle:60,1'])->name('gifts.store');
    Route::put('gifts/{gift}', [GiftController::class, 'update'])->middleware('permission:gifts.edit')->name('gifts.update');
    Route::patch('gifts/{gift}/status', [GiftController::class, 'status'])->middleware('permission:gifts.edit')->name('gifts.status');
    Route::delete('gifts/{gift}', [GiftController::class, 'destroy'])->middleware('permission:gifts.delete')->name('gifts.destroy');

    // Vehicles (parents only)
    Route::get('vehicles', [VehicleController::class, 'index'])->middleware('permission:vehicles.view')->name('vehicles.index');
    Route::post('vehicles', [VehicleController::class, 'store'])->middleware(['permission:vehicles.create', 'throttle:60,1'])->name('vehicles.store');
    Route::get('vehicles/vin/{vin}', [VehicleLookupController::class, 'vin'])->middleware(['permission:vehicles.create', 'throttle:20,1'])->name('vehicles.vin');
    Route::get('vehicles/{vehicle}/recalls', [VehicleLookupController::class, 'recalls'])->middleware(['permission:vehicles.view', 'throttle:20,1'])->name('vehicles.recalls');
    Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->middleware('permission:vehicles.edit')->name('vehicles.update');
    Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy'])->middleware('permission:vehicles.delete')->name('vehicles.destroy');
    Route::post('vehicles/{vehicle}/records', [VehicleController::class, 'storeRecord'])->middleware(['permission:vehicles.create', 'throttle:60,1'])->name('vehicles.records.store');
    Route::delete('vehicle-records/{record}', [VehicleController::class, 'destroyRecord'])->middleware('permission:vehicles.delete')->name('vehicles.records.destroy');
    Route::put('family-menu', [FamilyMenuController::class, 'update'])->middleware('permission:family.edit')->name('family-menu.update');

    // Gatherings: guest list, RSVPs, potluck (reuses events.*)
    Route::get('gatherings', [GatheringController::class, 'index'])->middleware('permission:events.view')->name('gatherings.index');
    Route::post('gatherings', [GatheringController::class, 'store'])->middleware(['permission:events.create', 'throttle:60,1'])->name('gatherings.store');
    Route::get('gatherings/{gathering}', [GatheringController::class, 'show'])->middleware('permission:events.view')->name('gatherings.show');
    Route::put('gatherings/{gathering}', [GatheringController::class, 'update'])->middleware('permission:events.edit')->name('gatherings.update');
    Route::delete('gatherings/{gathering}', [GatheringController::class, 'destroy'])->middleware('permission:events.delete')->name('gatherings.destroy');
    Route::post('gatherings/{gathering}/link', [GatheringController::class, 'newLink'])->middleware('permission:events.edit')->name('gatherings.link');
    Route::post('gatherings/{gathering}/calendar', [GatheringController::class, 'toCalendar'])->middleware('permission:events.create')->name('gatherings.calendar');
    Route::post('gatherings/{gathering}/guests', [GatheringController::class, 'storeGuest'])->middleware(['permission:events.create', 'throttle:60,1'])->name('gatherings.guests.store');
    Route::put('gatherings/{gathering}/guests/{guest}', [GatheringController::class, 'updateGuest'])->middleware('permission:events.edit')->whereNumber('guest')->name('gatherings.guests.update');
    Route::delete('gatherings/{gathering}/guests/{guest}', [GatheringController::class, 'destroyGuest'])->middleware('permission:events.delete')->whereNumber('guest')->name('gatherings.guests.destroy');
    Route::post('gatherings/{gathering}/dishes', [GatheringController::class, 'storeDish'])->middleware(['permission:events.create', 'throttle:60,1'])->name('gatherings.dishes.store');
    Route::put('gatherings/{gathering}/dishes/{dish}', [GatheringController::class, 'updateDish'])->middleware('permission:events.edit')->whereNumber('dish')->name('gatherings.dishes.update');
    Route::delete('gatherings/{gathering}/dishes/{dish}', [GatheringController::class, 'destroyDish'])->middleware('permission:events.delete')->whereNumber('dish')->name('gatherings.dishes.destroy');

    // Memories & things the kids said (kids: view + add; parents edit/delete)
    Route::get('memories', [MemoryController::class, 'index'])->middleware('permission:memories.view')->name('memories.index');
    Route::post('memories', [MemoryController::class, 'store'])->middleware(['permission:memories.create', 'throttle:60,1'])->name('memories.store');
    Route::put('memories/{memory}', [MemoryController::class, 'update'])->middleware('permission:memories.edit')->name('memories.update');
    Route::delete('memories/{memory}', [MemoryController::class, 'destroy'])->middleware('permission:memories.delete')->name('memories.destroy');

    Route::get('growth', [GrowthController::class, 'index'])->middleware('permission:growth.view')->name('growth.index');
    Route::post('growth', [GrowthController::class, 'store'])->middleware('permission:growth.create')->name('growth.store');
    Route::put('growth/{measurement}', [GrowthController::class, 'update'])->middleware('permission:growth.edit')->name('growth.update');
    Route::delete('growth/{measurement}', [GrowthController::class, 'destroy'])->middleware('permission:growth.delete')->name('growth.destroy');
    Route::patch('growth/members/{familyMember}', [GrowthController::class, 'profile'])->middleware('permission:growth.edit')->name('growth.profile');

    // Chores
    Route::get('chores', [ChoreController::class, 'index'])->name('chores.index');
    Route::get('chores/{chore}/rotation', [ChoreController::class, 'rotation'])->middleware('permission:chores.view')->name('chores.rotation');
    Route::post('chores', [ChoreController::class, 'store'])->middleware('permission:chores.create');
    Route::put('chores/{chore}', [ChoreController::class, 'update'])->middleware('permission:chores.edit');
    Route::delete('chores/{chore}', [ChoreController::class, 'destroy'])->middleware('permission:chores.delete');
    Route::post('chore-assignments/toggle', [ChoreAssignmentController::class, 'toggle'])->middleware('permission:chores.assign');
    Route::post('chore-completions/toggle', [ChoreCompletionController::class, 'toggle'])->middleware('permission:chores.view');
    Route::post('chore-completions/{completion}/proof', [ChoreCompletionController::class, 'storeProof'])->middleware(['permission:chores.view', 'throttle:30,1'])->name('chore-completions.proof.store');
    Route::get('chore-completions/{completion}/proof', [ChoreCompletionController::class, 'showProof'])->middleware('permission:chores.view')->name('chore-completions.proof.show');
    Route::patch('chore-completions/{completion}', [ChoreCompletionController::class, 'resolve'])->middleware('permission:chores.edit')->name('chore-completions.resolve');

    // Bonus Objectives
    Route::post('bonus-objectives', [BonusObjectiveController::class, 'store'])->middleware('permission:chores.create');
    Route::put('bonus-objectives/{bonusObjective}', [BonusObjectiveController::class, 'update'])->middleware('permission:chores.edit');
    Route::delete('bonus-objectives/{bonusObjective}', [BonusObjectiveController::class, 'destroy'])->middleware('permission:chores.delete');
    Route::post('bonus-objectives/{bonusObjective}/claim', [BonusObjectiveController::class, 'claim'])->middleware('permission:chores.view');

    // Savings ("kid bank"): everyone with chores.view sees their own; family.edit manages
    Route::get('savings', [SavingsController::class, 'index'])->middleware('permission:chores.view')->name('savings.index');
    Route::post('savings', [SavingsController::class, 'store'])->middleware(['permission:family.edit', 'throttle:60,1'])->name('savings.store');
    Route::delete('savings/{entry}', [SavingsController::class, 'destroy'])->middleware('permission:family.edit')->name('savings.destroy');
    Route::put('savings/{familyMember}/allowance', [SavingsController::class, 'allowance'])->middleware('permission:family.edit')->name('savings.allowance');
    Route::post('savings/goals', [SavingsController::class, 'storeGoal'])->middleware(['permission:chores.view', 'throttle:30,1'])->name('savings.goals.store');
    Route::delete('savings/goals/{goal}', [SavingsController::class, 'destroyGoal'])->middleware('permission:chores.view')->name('savings.goals.destroy');

    // Scoreboard
    Route::get('my-day', [MyDayController::class, 'index'])->middleware('permission:chores.view')->name('my-day.index');

    // Rewards
    Route::get('rewards', [RewardController::class, 'index'])->middleware('permission:chores.view')->name('rewards.index');
    Route::post('rewards', [RewardController::class, 'store'])->middleware('permission:chores.edit')->name('rewards.store');
    Route::put('rewards/{reward}', [RewardController::class, 'update'])->middleware('permission:chores.edit')->name('rewards.update');
    Route::delete('rewards/{reward}', [RewardController::class, 'destroy'])->middleware('permission:chores.edit')->name('rewards.destroy');
    Route::get('checklist', [\App\Http\Controllers\ChecklistController::class, 'index'])->middleware('permission:chores.view')->name('checklist.index');
    Route::post('checklist/items', [\App\Http\Controllers\ChecklistController::class, 'store'])->middleware('permission:chores.edit')->name('checklist.store');
    Route::delete('checklist/items/{item}', [\App\Http\Controllers\ChecklistController::class, 'destroy'])->middleware('permission:chores.edit')->name('checklist.destroy');
    Route::post('checklist/items/{item}/tick', [\App\Http\Controllers\ChecklistController::class, 'tick'])->middleware(['permission:chores.view', 'throttle:120,1'])->name('checklist.tick');
    Route::post('family-goals', [\App\Http\Controllers\FamilyGoalController::class, 'store'])->middleware('permission:chores.edit')->name('family-goals.store');
    Route::delete('family-goals/{familyGoal}', [\App\Http\Controllers\FamilyGoalController::class, 'destroy'])->middleware('permission:chores.edit')->name('family-goals.destroy');
    Route::post('rewards/{reward}/redeem', [RewardController::class, 'redeem'])->middleware('permission:chores.view')->name('rewards.redeem');
    Route::patch('reward-redemptions/{redemption}', [RewardController::class, 'resolve'])->middleware('permission:chores.edit')->name('rewards.resolve');

    Route::get('report-card', [\App\Http\Controllers\ReportCardController::class, 'index'])->middleware('permission:chores.view')->name('report-card.index');
    Route::put('report-card/notes', [\App\Http\Controllers\ReportCardController::class, 'note'])->middleware(['permission:chores.edit', 'throttle:60,1'])->name('report-card.note');
    Route::get('scoreboard', [ScoreboardController::class, 'index'])->middleware('permission:chores.view')->name('scoreboard.index');

    // Yahtzee
    Route::get('yahtzee', [YahtzeeGameController::class, 'index'])->name('yahtzee.index');
    Route::post('yahtzee', [YahtzeeGameController::class, 'store'])->name('yahtzee.store');
    Route::get('yahtzee/{yahtzeeGame}', [YahtzeeGameController::class, 'show'])->name('yahtzee.show');
    Route::post('yahtzee/{yahtzeeGame}/roll', [YahtzeeGameController::class, 'roll'])->name('yahtzee.roll');
    Route::patch('yahtzee/{yahtzeeGame}/hold', [YahtzeeGameController::class, 'hold'])->name('yahtzee.hold');
    Route::post('yahtzee/{yahtzeeGame}/score', [YahtzeeGameController::class, 'score'])->name('yahtzee.score');
    Route::delete('yahtzee/{yahtzeeGame}', [YahtzeeGameController::class, 'destroy'])->name('yahtzee.destroy');

    // Game night (generic scorekeeper + Farkle)
    Route::get('games/duels', [GridGameController::class, 'index'])->middleware('permission:lists.view')->name('duels.index');
    Route::post('games/duels', [GridGameController::class, 'store'])->middleware(['permission:lists.create', 'throttle:60,1'])->name('duels.store');
    Route::get('games/duels/{gridGame}', [GridGameController::class, 'show'])->middleware('permission:lists.view')->name('duels.show');
    Route::post('games/duels/{gridGame}/move', [GridGameController::class, 'move'])->middleware('permission:lists.create')->name('duels.move');
    Route::delete('games/duels/{gridGame}', [GridGameController::class, 'destroy'])->middleware('permission:lists.delete')->name('duels.destroy');
    Route::get('games/trivia', [\App\Http\Controllers\TriviaController::class, 'index'])->middleware('permission:lists.view')->name('games.trivia');
    Route::get('games/trivia/questions', [\App\Http\Controllers\TriviaController::class, 'questions'])->middleware(['permission:lists.view', 'throttle:12,1'])->name('games.trivia.questions');
    Route::get('games/nature', [\App\Http\Controllers\NatureController::class, 'index'])->middleware('permission:lists.view')->name('games.nature');
    Route::get('games/nature/species', [\App\Http\Controllers\NatureController::class, 'species'])->middleware(['permission:lists.view', 'throttle:20,1'])->name('games.nature.species');
    Route::post('games/nature/sightings', [\App\Http\Controllers\NatureController::class, 'sighting'])->middleware(['permission:lists.create', 'throttle:60,1'])->name('games.nature.sighting');
    Route::get('games/spelling', [\App\Http\Controllers\SpellingController::class, 'index'])->middleware('permission:lists.view')->name('games.spelling');
    Route::post('games/spelling', [\App\Http\Controllers\SpellingController::class, 'store'])->middleware(['permission:school.create', 'throttle:30,1'])->name('games.spelling.store');
    Route::delete('games/spelling/{list}', [\App\Http\Controllers\SpellingController::class, 'destroy'])->middleware('permission:school.delete')->name('games.spelling.destroy');
    Route::post('games/spelling/check', [\App\Http\Controllers\SpellingController::class, 'check'])->middleware(['permission:school.create', 'throttle:10,1'])->name('games.spelling.check');
    Route::get('games/spelling/define', [\App\Http\Controllers\SpellingController::class, 'define'])->middleware(['permission:lists.view', 'throttle:60,1'])->name('games.spelling.define');
    Route::get('games/memory', fn () => \Inertia\Inertia::render('games/Memory'))->middleware('permission:lists.view')->name('games.memory');
    Route::get('games/sudoku', fn () => \Inertia\Inertia::render('games/Sudoku'))->middleware('permission:lists.view')->name('games.sudoku');
    Route::get('games/caper', fn () => \Inertia\Inertia::render('games/ColdCase'))->middleware('permission:lists.view')->name('games.caper');
    Route::get('games/today', [\App\Http\Controllers\DailyPuzzleController::class, 'index'])->middleware('permission:lists.view')->name('games.today');
    Route::post('games/today', [\App\Http\Controllers\DailyPuzzleController::class, 'store'])->middleware(['permission:lists.view', 'throttle:30,1'])->name('games.today.store');
    Route::get('games/wordsearch', [\App\Http\Controllers\SpellingController::class, 'wordSearch'])->middleware('permission:lists.view')->name('games.wordsearch');
    Route::get('games/wordguess', fn () => \Inertia\Inertia::render('games/WordGuess'))->middleware('permission:lists.view')->name('games.wordguess');
    Route::get('games/minesweeper', fn () => \Inertia\Inertia::render('games/Minesweeper'))->middleware('permission:lists.view')->name('games.minesweeper');
    Route::get('games/2048', fn () => \Inertia\Inertia::render('games/Game2048'))->middleware('permission:lists.view')->name('games.2048');
    Route::get('games/math', fn () => \Inertia\Inertia::render('games/MathSprint'))->middleware('permission:lists.view')->name('games.math');
    Route::get('games/photopuzzle', fn () => \Inertia\Inertia::render('games/PhotoPuzzle'))->middleware('permission:lists.view')->name('games.photopuzzle');
    Route::get('games/crossword', fn () => \Inertia\Inertia::render('games/Crossword'))->middleware('permission:lists.view')->name('games.crossword');
    Route::get('games/scavenger', fn () => \Inertia\Inertia::render('games/Scavenger'))->middleware('permission:lists.view')->name('games.scavenger');
    Route::get('games/leaderboard', [\App\Http\Controllers\GameScoreController::class, 'index'])->middleware('permission:lists.view')->name('games.leaderboard');
    Route::post('games/scores', [\App\Http\Controllers\GameScoreController::class, 'store'])->middleware(['permission:lists.view', 'throttle:60,1'])->name('games.scores.store');

    Route::get('games', [ScoreGameController::class, 'index'])->middleware('permission:lists.view')->name('games.index');
    Route::post('games', [ScoreGameController::class, 'store'])->middleware(['permission:lists.create', 'throttle:60,1'])->name('games.store');
    Route::get('games/{scoreGame}', [ScoreGameController::class, 'show'])->middleware('permission:lists.view')->name('games.show');
    Route::post('games/{scoreGame}/rounds', [ScoreGameController::class, 'addRound'])->middleware('permission:lists.create')->name('games.rounds.store');
    Route::delete('games/{scoreGame}/rounds', [ScoreGameController::class, 'undoRound'])->middleware('permission:lists.create')->name('games.rounds.undo');
    Route::post('games/{scoreGame}/finish', [ScoreGameController::class, 'finish'])->middleware('permission:lists.create')->name('games.finish');
    Route::delete('games/{scoreGame}', [ScoreGameController::class, 'destroy'])->middleware('permission:lists.delete')->name('games.destroy');

    Route::get('notifications', [\App\Http\Controllers\NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [\App\Http\Controllers\NotificationCenterController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [\App\Http\Controllers\NotificationCenterController::class, 'read'])->name('notifications.read');
    Route::get('whats-new', \App\Http\Controllers\ChangelogController::class)->name('whats-new');
    Route::get('year-in-review', \App\Http\Controllers\YearInReviewController::class)->name('year-in-review');
    Route::get('search', \App\Http\Controllers\SearchController::class)->middleware('throttle:60,1')->name('search');

    // Photo & video gallery
    Route::middleware('permission:gallery.view')->group(function () {
        Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
        Route::get('gallery/items', [GalleryController::class, 'items'])->name('gallery.items');
        Route::get('gallery/download', [GalleryToolsController::class, 'download'])->name('gallery.download');
        Route::get('gallery/storage', [GalleryToolsController::class, 'storage'])->name('gallery.storage');
        Route::get('gallery/people', [GalleryPersonController::class, 'index'])->name('gallery.people.index');
        Route::get('gallery/linkables', [GalleryToolsController::class, 'linkables'])->name('gallery.linkables');
        Route::get('gallery/items/{mediaItem}/engagement', [GalleryEngagementController::class, 'show'])->name('gallery.engagement');
        Route::post('gallery/items/{mediaItem}/comments', [GalleryEngagementController::class, 'comment'])->middleware('throttle:60,1')->name('gallery.comments.store');
        Route::delete('gallery/comments/{comment}', [GalleryEngagementController::class, 'destroyComment'])->name('gallery.comments.destroy');
        Route::post('gallery/items/{mediaItem}/react', [GalleryEngagementController::class, 'react'])->middleware('throttle:120,1')->name('gallery.react');
        Route::get('gallery/file/{mediaItem}/{kind}', [GalleryController::class, 'localFile'])->middleware('signed')->name('gallery.file');
    });
    Route::middleware(['permission:gallery.create', 'throttle:600,1'])->group(function () {
        Route::post('gallery/uploads', [GalleryController::class, 'initUpload'])->name('gallery.uploads.init');
        Route::put('gallery/upload/{mediaItem}/{kind}', [GalleryController::class, 'localUpload'])->middleware('signed')->name('gallery.upload');
        Route::post('gallery/uploads/{mediaItem}/complete', [GalleryController::class, 'completeUpload'])->name('gallery.uploads.complete');
    });
    Route::middleware('permission:gallery.edit')->group(function () {
        Route::post('gallery/bulk', [GalleryController::class, 'bulk'])->name('gallery.bulk');
        Route::post('gallery/reorder', [GalleryController::class, 'reorder'])->name('gallery.reorder');
        Route::patch('gallery/items/{mediaItem}', [GalleryController::class, 'update'])->name('gallery.update');
        Route::post('gallery/auto-albums', [GalleryToolsController::class, 'autoAlbums'])->name('gallery.auto-albums');
        Route::post('gallery/people', [GalleryPersonController::class, 'store'])->name('gallery.people.store');
        Route::patch('gallery/people/{person}', [GalleryPersonController::class, 'update'])->name('gallery.people.update');
        Route::delete('gallery/people/{person}', [GalleryPersonController::class, 'destroy'])->name('gallery.people.destroy');
        Route::patch('gallery/tags/{tag}', [GalleryTagController::class, 'update'])->name('gallery.tags.update');
        Route::delete('gallery/tags/{tag}', [GalleryTagController::class, 'destroy'])->name('gallery.tags.destroy');
        Route::post('gallery/shares', [GalleryShareController::class, 'store'])->name('gallery.shares.store');
        Route::delete('gallery/shares/{share}', [GalleryShareController::class, 'destroy'])->name('gallery.shares.destroy');
        Route::post('gallery/albums', [GalleryAlbumController::class, 'storeAlbum'])->name('gallery.albums.store');
        Route::post('gallery/albums/reorder', [GalleryAlbumController::class, 'reorderAlbums'])->name('gallery.albums.reorder');
        Route::patch('gallery/albums/{album}', [GalleryAlbumController::class, 'updateAlbum'])->name('gallery.albums.update');
        Route::delete('gallery/albums/{album}', [GalleryAlbumController::class, 'destroyAlbum'])->name('gallery.albums.destroy');
    });
    Route::delete('gallery/items/{mediaItem}', [GalleryController::class, 'destroy'])->middleware('permission:gallery.delete')->name('gallery.destroy');

    // Contacts
    Route::get('contacts', [ContactController::class, 'index'])->middleware('permission:contacts.view')->name('contacts.index');
    Route::post('contacts', [ContactController::class, 'store'])->middleware('permission:contacts.create');
    Route::put('contacts/{contact}', [ContactController::class, 'update'])->middleware('permission:contacts.edit');
    Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->middleware('permission:contacts.delete');

    // Budgeting
    Route::get('budgeting', [BudgetController::class, 'index'])->middleware('permission:budgeting.view')->name('budgeting.index');

    Route::post('bills', [BillController::class, 'store'])->middleware('permission:budgeting.create');
    Route::put('bills/{bill}', [BillController::class, 'update'])->middleware('permission:budgeting.edit');
    Route::delete('bills/{bill}', [BillController::class, 'destroy'])->middleware('permission:budgeting.delete');

    // Photo → proposal (Claude API); nothing is saved until the person confirms
    Route::post('scan/receipt', [\App\Http\Controllers\ScanController::class, 'receipt'])->middleware(['permission:budgeting.create', 'throttle:10,1'])->name('scan.receipt');
    Route::post('scan/text', [\App\Http\Controllers\ScanController::class, 'text'])->middleware(['permission:events.create', 'throttle:10,1'])->name('scan.text');
    Route::post('scan/flyer', [\App\Http\Controllers\ScanController::class, 'flyer'])->middleware(['permission:events.create', 'throttle:10,1'])->name('scan.flyer');

    Route::post('expenses/import/review', [ExpenseImportController::class, 'review'])->middleware(['permission:budgeting.create', 'throttle:20,1'])->name('expenses.import.review');
    Route::post('expenses/import', ExpenseImportController::class)->middleware(['permission:budgeting.create', 'throttle:10,1'])->name('expenses.import');
    Route::post('expenses', [ExpenseController::class, 'store'])->middleware('permission:budgeting.create');
    Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('permission:budgeting.delete');
    Route::get('expenses/{expense}/receipt', [ExpenseReceiptController::class, 'show'])->middleware('permission:budgeting.view')->name('expenses.receipt.show');
    Route::post('expenses/{expense}/receipt', [ExpenseReceiptController::class, 'store'])->middleware(['permission:budgeting.create', 'throttle:30,1'])->name('expenses.receipt.store');
    Route::delete('expenses/{expense}/receipt', [ExpenseReceiptController::class, 'destroy'])->middleware('permission:budgeting.delete')->name('expenses.receipt.destroy');

    Route::post('incomes', [IncomeController::class, 'store'])->middleware('permission:budgeting.create');
    Route::put('incomes/{income}', [IncomeController::class, 'update'])->middleware('permission:budgeting.edit');
    Route::delete('incomes/{income}', [IncomeController::class, 'destroy'])->middleware('permission:budgeting.delete');

    Route::post('budget-categories', [BudgetCategoryController::class, 'store'])->middleware('permission:budgeting.create');
    Route::put('budget-categories/{budgetCategory}', [BudgetCategoryController::class, 'update'])->middleware('permission:budgeting.edit');
    Route::delete('budget-categories/{budgetCategory}', [BudgetCategoryController::class, 'destroy'])->middleware('permission:budgeting.delete');

    // Family
    Route::get('family', [FamilyMemberController::class, 'index'])->middleware('permission:family.view')->name('family.index');
    Route::post('family/invites', [FamilyInviteController::class, 'store'])->middleware('permission:family.create')->name('invite.store');
    Route::post('family', [FamilyMemberController::class, 'store'])->middleware('permission:family.create');
    Route::put('family/{familyMember}', [FamilyMemberController::class, 'update'])->middleware('permission:family.edit');
    Route::delete('family/{familyMember}', [FamilyMemberController::class, 'destroy'])->middleware('permission:family.delete');
    Route::put('family/{familyMember}/password', [FamilyMemberController::class, 'resetPassword'])->middleware('throttle:5,1')->name('family.password.reset');

    // Role management
    Route::get('admin/health', [AdminHealthController::class, 'index'])->middleware('permission:roles.manage')->name('admin.health');
    Route::post('problem-reports', [\App\Http\Controllers\ProblemReportController::class, 'store'])->middleware('throttle:10,1')->name('problem-reports.store');
    Route::patch('problem-reports/{report}/resolve', [\App\Http\Controllers\ProblemReportController::class, 'resolve'])->middleware('permission:roles.manage')->name('problem-reports.resolve');
    Route::delete('problem-reports/{report}', [\App\Http\Controllers\ProblemReportController::class, 'destroy'])->middleware('permission:roles.manage')->name('problem-reports.destroy');
    Route::post('admin/health/backup/verify', [AdminHealthController::class, 'verify'])->middleware(['permission:roles.manage', 'throttle:6,1'])->name('admin.health.verify');
    Route::post('admin/health/backup', [AdminHealthController::class, 'backup'])->middleware(['permission:roles.manage', 'throttle:3,1'])->name('admin.health.backup');

    Route::middleware('permission:roles.manage')->group(function () {
        Route::get('family/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('family/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('family/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('family/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });

    Route::put('family/{familyMember}/role', [FamilyMemberController::class, 'updateRole'])->middleware('permission:roles.manage');
});

// CSP violation reports (see SecurityHeaders): logged so a report-only rollout can be reviewed.
Route::post('csp-report', function (Illuminate\Http\Request $request) {
    $report = $request->json()->all();
    $body = $report['csp-report'] ?? ($report[0]['body'] ?? $report);
    Illuminate\Support\Facades\Log::warning('CSP violation', [
        'directive' => $body['effective-directive'] ?? $body['effectiveDirective'] ?? $body['violated-directive'] ?? null,
        'blocked' => $body['blocked-uri'] ?? $body['blockedURL'] ?? null,
        'document' => $body['document-uri'] ?? $body['documentURL'] ?? null,
        'source' => $body['source-file'] ?? $body['sourceFile'] ?? null,
    ]);

    return response()->noContent();
})->middleware('throttle:30,1')->name('csp.report');

require __DIR__.'/settings.php';
