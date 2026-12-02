<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GroceryItemController;
use App\Http\Controllers\Api\HouseholdController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\ListController;
use App\Http\Controllers\Api\ListItemController;
use App\Http\Controllers\Api\MealPlanController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\RecipeController;
use App\Http\Controllers\Api\SectionController;
use App\Http\Controllers\Api\ShoppingController;
use App\Http\Controllers\Api\StoreController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/apple', [AuthController::class, 'apple'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Joining or starting a family happens before you belong to one.
    Route::post('/households', [HouseholdController::class, 'store']);
    Route::post('/invitations/{code}/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1');

    // Everything else is scoped to the current family (X-Household-Id, or your first).
    Route::middleware('household')->group(function () {
        Route::get('/household', [HouseholdController::class, 'show']);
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
    });
});
