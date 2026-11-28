<?php

use App\Models\Film;
use App\Models\Review;
use App\Models\User;

// ---------- POST /api/v1/users/{user-id}/reviews ----------

it('POST /users/{id}/reviews: добавляет отзыв (не одобрен)', function () {
    $user = User::factory()->create();
    $film = Film::factory()->create(['name' => 'Black Mirror']);

    $response = $this->postJson("/api/v1/users/{$user->id}/reviews", [
        'film_id' => $film->id,
        'message' => 'Very Good!',
    ], $this->bearer($user));

    $response->assertCreated()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('film.id', $film->id)
        ->assertJsonPath('film.name', 'Black Mirror')
        ->assertJsonPath('message', 'Very Good!')
        ->assertJsonPath('is_approved', 0)
        ->assertJsonStructure(['id', 'film' => ['id', 'name'], 'message', 'is_approved', 'created_at']);

    expect($response->json('created_at'))->toMatch(ISO_DATE);
    $this->assertDatabaseHas('reviews', [
        'id' => $response->json('id'),
        'user_id' => $user->id,
        'film_id' => $film->id,
        'is_approved' => 0,
    ]);
});

it('POST /users/{id}/reviews: валидация (422)', function (array $body, string $field) {
    $user = User::factory()->create();
    Film::factory()->create();
    $deleted = Film::factory()->create();
    $deleted->delete();

    if (($body['film_id'] ?? null) === 'deleted') {
        $body['film_id'] = $deleted->id;
    }

    $this->postJson("/api/v1/users/{$user->id}/reviews", $body, $this->bearer($user))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'нет film_id' => [['message' => 'Very Good!'], 'film_id'],
    'film_id не существует' => [['film_id' => 999, 'message' => 'Very Good!'], 'film_id'],
    'фильм удалён' => [['film_id' => 'deleted', 'message' => 'Very Good!'], 'film_id'],
    'нет message' => [['film_id' => 1], 'message'],
    'message короче 4' => [['film_id' => 1, 'message' => 'abc'], 'message'],
    'message длиннее 1024' => [['film_id' => 1, 'message' => str_repeat('a', 1025)], 'message'],
]);

it('POST /users/{id}/reviews: 404 при неверном user-id, 403 для чужого, 401 без токена', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $film = Film::factory()->create();
    $body = ['film_id' => $film->id, 'message' => 'Very Good!'];

    $this->postJson('/api/v1/users/999/reviews', $body, $this->bearer($user))
        ->assertNotFound()->assertExactJson(['message' => 'User not found']);

    $this->postJson("/api/v1/users/{$other->id}/reviews", $body, $this->bearer($user))->assertForbidden();
    $this->postJson("/api/v1/users/{$user->id}/reviews", $body)->assertUnauthorized();

    expect(Review::count())->toBe(0);
});

// ---------- GET /api/v1/users/{user-id}/reviews ----------

it('GET /users/{id}/reviews: список отзывов пользователя (с одобренными и нет)', function () {
    $user = User::factory()->create();
    $film = Film::factory()->create(['name' => 'Black Mirror']);
    $approved = Review::factory()->for($user)->for($film)->approved()->create(['message' => 'Very Good!']);
    $pending = Review::factory()->for($user)->create();
    Review::factory()->create();                        // чужой отзыв
    Review::factory()->for($user)->create()->delete();  // удалённый

    $response = $this->getJson("/api/v1/users/{$user->id}/reviews", $this->bearer($user));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonCount(2, 'reviews')
        ->assertJsonPath('reviews.0.id', $approved->id)
        ->assertJsonPath('reviews.0.film', ['id' => $film->id, 'name' => 'Black Mirror'])
        ->assertJsonPath('reviews.0.message', 'Very Good!')
        ->assertJsonPath('reviews.0.is_approved', 1)
        ->assertJsonPath('reviews.1.id', $pending->id)
        ->assertJsonPath('reviews.1.is_approved', 0);

    expect($response->json('reviews.0.created_at'))->toMatch(ISO_DATE);
});

it('GET /users/{id}/reviews: 404 при неверном user-id, 401 без токена', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/users/999/reviews', $this->bearer($user))
        ->assertNotFound()->assertExactJson(['message' => 'User not found']);

    $this->getJson("/api/v1/users/{$user->id}/reviews")->assertUnauthorized();
});

// ---------- DELETE /api/v1/users/{user-id}/reviews/{id} ----------

it('DELETE /users/{id}/reviews/{id}: удаляет свой отзыв (204)', function () {
    $user = User::factory()->create();
    $review = Review::factory()->for($user)->create();
    $keep = Review::factory()->for($user)->create();

    $this->deleteJson("/api/v1/users/{$user->id}/reviews/{$review->id}", [], $this->bearer($user))
        ->assertNoContent();

    expect(Review::find($review->id))->toBeNull()
        ->and(Review::withTrashed()->find($review->id))->not->toBeNull()
        ->and(Review::find($keep->id))->not->toBeNull();
});

it('DELETE /users/{id}/reviews/{id}: 404 при неверном user-id и при неверном id', function () {
    $user = User::factory()->create();
    $foreign = Review::factory()->create(); // отзыв другого пользователя
    $headers = $this->bearer($user);

    $this->deleteJson("/api/v1/users/999/reviews/{$foreign->id}", [], $headers)
        ->assertNotFound()->assertExactJson(['message' => 'User not found']);

    $this->deleteJson("/api/v1/users/{$user->id}/reviews/999", [], $headers)
        ->assertNotFound()->assertExactJson(['message' => 'Review not found']);

    // чужой отзыв удалить нельзя
    $this->deleteJson("/api/v1/users/{$user->id}/reviews/{$foreign->id}", [], $headers)
        ->assertNotFound()->assertExactJson(['message' => 'Review not found']);
    expect(Review::find($foreign->id))->not->toBeNull();
});

it('DELETE /users/{id}/reviews/{id}: 403 для чужого user-id, 401 без токена', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $review = Review::factory()->for($other)->create();

    $this->deleteJson("/api/v1/users/{$other->id}/reviews/{$review->id}", [], $this->bearer($user))->assertForbidden();
    $this->deleteJson("/api/v1/users/{$other->id}/reviews/{$review->id}")->assertUnauthorized();

    expect(Review::find($review->id))->not->toBeNull();
});
