<?php

use App\Http\Controllers\Api\V1;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// REST API: /api/v1/...
Route::prefix('v1')->group(function () {
    // ---- открытые эндпоинты ----
    Route::get('films', [V1\FilmController::class, 'index']);
    Route::get('films/{film}', [V1\FilmController::class, 'show']);
    Route::get('films/{film}/reviews', [V1\FilmReviewController::class, 'index']);

    Route::get('categories', [V1\CategoryController::class, 'index']);
    Route::get('countries', [V1\CountryController::class, 'index']);
    Route::get('genders', [V1\GenderController::class, 'index']);

    Route::post('auth/signup', [V1\AuthController::class, 'signup']);
    Route::post('auth/signin', [V1\AuthController::class, 'signin']);

    // ---- закрытые эндпоинты (Authorization: Bearer <token>) ----
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/signout', [V1\AuthController::class, 'signout']);

        Route::put('users', [V1\UserController::class, 'update']);
        Route::delete('users', [V1\UserController::class, 'destroy']);
        Route::get('users/{user}', [V1\UserController::class, 'show']);

        Route::get('users/{user}/reviews', [V1\UserReviewController::class, 'index']);
        Route::post('users/{user}/reviews', [V1\UserReviewController::class, 'store']);
        Route::delete('users/{user}/reviews/{review}', [V1\UserReviewController::class, 'destroy']);

        Route::get('users/{user}/ratings', [V1\UserRatingController::class, 'index']);
        Route::post('users/{user}/ratings', [V1\UserRatingController::class, 'store']);
        Route::delete('users/{user}/ratings/{rating}', [V1\UserRatingController::class, 'destroy']);
    });
});
