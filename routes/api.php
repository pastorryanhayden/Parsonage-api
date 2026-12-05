<?php

use App\Http\Controllers\AlexaController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AssistantLinkController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarFeedController;
use App\Http\Controllers\Api\CalendarSubscriptionController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventReminderController;
use App\Http\Controllers\Api\GroceryItemController;
use App\Http\Controllers\Api\HouseholdController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\JournalController;
use App\Http\Controllers\Api\ListController;
use App\Http\Controllers\Api\ListItemController;
use App\Http\Controllers\Api\MealPlanController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\NamedCalendarController;
use App\Http\Controllers\Api\PasswordAuthController;
use App\Http\Controllers\Api\RecipeController;
use App\Http\Controllers\Api\ReminderSettingsController;
use App\Http\Controllers\Api\SectionController;
use App\Http\Controllers\Api\ShoppingController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\WeekController;
use App\Http\Controllers\IcalController;
use App\Http\Middleware\ResolveAssistantLink;
use App\Http\Middleware\VerifyAlexaRequest;
use Illuminate\Support\Facades\Route;

Route::post('/auth/apple', [AuthController::class, 'apple'])->middleware('throttle:10,1');

// Email and password, with an authenticator code when two-factor is on.
Route::post('/auth/login', [PasswordAuthController::class, 'login'])->middleware('throttle:password-sign-in');
Route::post('/auth/two-factor', [PasswordAuthController::class, 'twoFactor'])->middleware('throttle:two-factor');
Route::post('/auth/register', [PasswordAuthController::class, 'register'])->middleware('throttle:account-emails');
Route::post('/auth/forgot-password', [PasswordAuthController::class, 'forgotPassword'])->middleware('throttle:account-emails');
Route::post('/auth/reset-password', [PasswordAuthController::class, 'resetPassword'])->middleware('throttle:account-emails');
Route::get('/auth/verify-email/{id}/{hash}', [PasswordAuthController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// A private calendar link for Apple, Google or Outlook Calendar. The token is the key.
Route::get('/ical/{token}.ics', IcalController::class)
    ->where('token', '[A-Za-z0-9]{40,64}')
    ->middleware('throttle:60,1');

// The family's private Alexa skill. Amazon signs each request; the token picks the family.
Route::post('/alexa/{token}', AlexaController::class)
    ->where('token', '[A-Za-z0-9]{40,64}')
    ->middleware([VerifyAlexaRequest::class, ResolveAssistantLink::class.':alexa', 'throttle:60,1']);

// A family journal photo, by the signed link in its entry (works in an image tag).
Route::get('/journal-photos/{photo}/{size}', [JournalController::class, 'photo'])
    ->where(['photo' => '[0-9]+', 'size' => 'full|thumb'])
    ->middleware(['signed', 'throttle:300,1'])
    ->name('journal-photos.show');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Your own sign-in settings.
    Route::patch('/account', [AccountController::class, 'update']);
    Route::put('/account/password', [AccountController::class, 'password'])->middleware('throttle:account-codes');
    Route::post('/account/email/verification', [AccountController::class, 'resendVerification'])->middleware('throttle:account-emails');
    Route::get('/account/two-factor', [AccountController::class, 'twoFactorStatus']);
    Route::post('/account/two-factor', [AccountController::class, 'enableTwoFactor'])->middleware('throttle:account-codes');
    Route::post('/account/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->middleware('throttle:account-codes');
    Route::post('/account/two-factor/recovery-codes', [AccountController::class, 'recoveryCodes'])->middleware('throttle:account-codes');
    Route::delete('/account/two-factor', [AccountController::class, 'disableTwoFactor'])->middleware('throttle:account-codes');

    // Joining or starting a family happens before you belong to one.
    Route::post('/households', [HouseholdController::class, 'store']);
    Route::post('/invitations/{code}/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1');

    // Everything else is scoped to the current family (X-Household-Id, or your first).
    Route::middleware('household')->group(function () {
        Route::get('/household', [HouseholdController::class, 'show']);
        Route::get('/reminder-settings', [ReminderSettingsController::class, 'show']);
        Route::put('/reminder-settings', [ReminderSettingsController::class, 'update'])->middleware('throttle:10,1');
        Route::patch('/household', [HouseholdController::class, 'update']);

        Route::apiResource('members', MemberController::class)->except('show');
        Route::post('/invitations', [InvitationController::class, 'store']);

        Route::apiResource('stores', StoreController::class)->except('show');
        Route::post('/sections/reorder', [SectionController::class, 'reorder']);
        Route::apiResource('sections', SectionController::class)->except('show');
        Route::apiResource('grocery-items', GroceryItemController::class)->except('show');

        Route::apiResource('recipes', RecipeController::class);

        Route::get('/meal-plan', [MealPlanController::class, 'index']);
        Route::post('/meal-plan/build-list', [MealPlanController::class, 'buildList']);
        Route::put('/meal-plan/{date}', [MealPlanController::class, 'upsert'])->where('date', '\d{4}-\d{2}-\d{2}');
        Route::delete('/meal-plan/{date}', [MealPlanController::class, 'destroy'])->where('date', '\d{4}-\d{2}-\d{2}');

        Route::apiResource('lists', ListController::class);
        Route::post('/lists/{list}/items', [ListItemController::class, 'store']);
        Route::patch('/list-items/{listItem}', [ListItemController::class, 'update']);
        Route::delete('/list-items/{listItem}', [ListItemController::class, 'destroy']);

        Route::get('/stores/{store}/run', [ShoppingController::class, 'run']);
        Route::post('/stores/{store}/run/finish', [ShoppingController::class, 'finish']);
        Route::get('/pantry-check', [ShoppingController::class, 'pantryCheck']);

        Route::get('/week', WeekController::class);
        Route::apiResource('events', EventController::class);
        Route::get('/events/{event}/my-reminder', [EventReminderController::class, 'show']);
        Route::put('/events/{event}/my-reminder', [EventReminderController::class, 'update']);
        Route::get('/named-calendars', [NamedCalendarController::class, 'index']);
        Route::post('/named-calendars', [NamedCalendarController::class, 'store']);
        Route::post('/named-calendars/import', [NamedCalendarController::class, 'import'])->middleware('throttle:10,1');

        // The family journal: shared with everyone in the family.
        Route::get('/journal', [JournalController::class, 'index']);
        Route::post('/journal', [JournalController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/journal/{journalEntry}', [JournalController::class, 'show']);
        Route::patch('/journal/{journalEntry}', [JournalController::class, 'update']);
        Route::delete('/journal/{journalEntry}', [JournalController::class, 'destroy']);
        Route::post('/journal/{journalEntry}/photos', [JournalController::class, 'addPhotos'])->middleware('throttle:30,1');
        Route::delete('/journal-photos/{journalPhoto}', [JournalController::class, 'destroyPhoto']);

        Route::get('/calendar-feeds', [CalendarFeedController::class, 'index']);
        Route::post('/calendar-feeds', [CalendarFeedController::class, 'store']);
        Route::delete('/calendar-feeds/{calendarFeed}', [CalendarFeedController::class, 'destroy']);

        Route::get('/assistant-links', [AssistantLinkController::class, 'index']);
        Route::post('/assistant-links', [AssistantLinkController::class, 'store']);
        Route::delete('/assistant-links/{assistantLink}', [AssistantLinkController::class, 'destroy']);

        Route::apiResource('calendar-subscriptions', CalendarSubscriptionController::class)->except('show');
        Route::post('/calendar-subscriptions/{calendarSubscription}/sync', [CalendarSubscriptionController::class, 'sync'])->middleware('throttle:10,1');
    });
});
