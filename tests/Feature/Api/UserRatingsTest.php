<?php

use App\Models\Film;
use App\Models\Rating;
use App\Models\User;

// ---------- POST /api/v1/users/{user-id}/ratings ----------

it('POST /users/{id}/ratings: добавляет оценку', function () {
    $user = User::factory()->create();
    $film = Film::factory()->create(['name' => 'Black Mirror']);

    $response = $this->postJson("/api/v1/users/{$user->id}/ratings", [
        'film_id' => $film->id,
        'ball' => 5,
    ], $this->bearer($user));

    $response->assertCreated()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('film', ['id' => $film->id, 'name' => 'Black Mirror'])
        ->assertJsonPath('score', 5)
        ->assertJsonStructure(['id', 'film' => ['id', 'name'], 'score', 'created_at']);

    expect($response->json('created_at'))->toMatch(ISO_DATE);
    $this->assertDatabaseHas('ratings', ['user_id' => $user->id, 'film_id' => $film->id, 'ball' => 5]);
});

it('POST /users/{id}/ratings: повторная оценка того же фильма — 401 "Score exist"', function () {
    $user = User::factory()->create();
    $film = Film::factory()->create();
    Rating::factory()->for($user)->for($film)->create(['ball' => 3]);

    $this->postJson("/api/v1/users/{$user->id}/ratings", ['film_id' => $film->id, 'ball' => 5], $this->bearer($user))
        ->assertUnauthorized()
        ->assertExactJson(['status' => 'invalid', 'message' => 'Score exist']);

    expect(Rating::count())->toBe(1)
        ->and(Rating::first()->ball)->toBe(3);
});

it('POST /users/{id}/ratings: разные пользователи могут оценить один фильм', function () {
    $film = Film::factory()->create();
    $a = User::factory()->create();
    $b = User::factory()->create();

    $this->postJson("/api/v1/users/{$a->id}/ratings", ['film_id' => $film->id, 'ball' => 4], $this->bearer($a))->assertCreated();
    $this->postJson("/api/v1/users/{$b->id}/ratings", ['film_id' => $film->id, 'ball' => 2], $this->bearer($b))->assertCreated();

    expect(Rating::count())->toBe(2);
});

it('POST /users/{id}/ratings: валидация (422)', function (array $body, string $field) {
    $user = User::factory()->create();
    Film::factory()->create();

    $this->postJson("/api/v1/users/{$user->id}/ratings", $body, $this->bearer($user))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'нет film_id' => [['ball' => 5], 'film_id'],
    'film_id не существует' => [['film_id' => 999, 'ball' => 5], 'film_id'],
    'нет ball' => [['film_id' => 1], 'ball'],
    'ball меньше 1' => [['film_id' => 1, 'ball' => 0], 'ball'],
    'ball больше 5' => [['film_id' => 1, 'ball' => 6], 'ball'],
    'ball не число' => [['film_id' => 1, 'ball' => 'five'], 'ball'],
]);

it('POST /users/{id}/ratings: 404 при неверном user-id, 403 для чужого, 401 без токена', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $film = Film::factory()->create();
    $body = ['film_id' => $film->id, 'ball' => 5];

    $this->postJson('/api/v1/users/999/ratings', $body, $this->bearer($user))
        ->assertNotFound()->assertExactJson(['message' => 'User not found']);

    $this->postJson("/api/v1/users/{$other->id}/ratings", $body, $this->bearer($user))->assertForbidden();
    $this->postJson("/api/v1/users/{$user->id}/ratings", $body)->assertUnauthorized();

    expect(Rating::count())->toBe(0);
});

// ---------- GET /api/v1/users/{user-id}/ratings ----------

it('GET /users/{id}/ratings: список оценок пользователя', function () {
    $user = User::factory()->create();
    $film = Film::factory()->create(['name' => 'Black Mirror']);
    $rating = Rating::factory()->for($user)->for($film)->create(['ball' => 5]);
    Rating::factory()->create(); // чужая оценка

    $response = $this->getJson("/api/v1/users/{$user->id}/ratings", $this->bearer($user));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonCount(1, 'ratings')
        ->assertJsonPath('ratings.0.id', $rating->id)
        ->assertJsonPath('ratings.0.film', ['id' => $film->id, 'name' => 'Black Mirror'])
        ->assertJsonPath('ratings.0.score', 5);

    expect($response->json('ratings.0.created_at'))->toMatch(ISO_DATE);
});

it('GET /users/{id}/ratings: 404 при неверном user-id, 401 без токена', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/users/999/ratings', $this->bearer($user))
        ->assertNotFound()->assertExactJson(['message' => 'User not found']);

    $this->getJson("/api/v1/users/{$user->id}/ratings")->assertUnauthorized();
});

// ---------- DELETE /api/v1/users/{user-id}/ratings/{id} ----------

it('DELETE /users/{id}/ratings/{id}: удаляет свою оценку (204)', function () {
    $user = User::factory()->create();
    $rating = Rating::factory()->for($user)->create();
    $keep = Rating::factory()->for($user)->create();

    $this->deleteJson("/api/v1/users/{$user->id}/ratings/{$rating->id}", [], $this->bearer($user))
        ->assertNoContent();

    expect(Rating::find($rating->id))->toBeNull()
        ->and(Rating::find($keep->id))->not->toBeNull();

    // после удаления фильм можно оценить заново
    $this->postJson("/api/v1/users/{$user->id}/ratings", ['film_id' => $rating->film_id, 'ball' => 1], $this->bearer($user))
        ->assertCreated();
});

it('DELETE /users/{id}/ratings/{id}: 404 при неверном user-id и при неверном id', function () {
    $user = User::factory()->create();
    $foreign = Rating::factory()->create();
    $headers = $this->bearer($user);

    $this->deleteJson("/api/v1/users/999/ratings/{$foreign->id}", [], $headers)
        ->assertNotFound()->assertExactJson(['message' => 'User not found']);

    $this->deleteJson("/api/v1/users/{$user->id}/ratings/999", [], $headers)
        ->assertNotFound()->assertExactJson(['message' => 'Rating not found']);

    // чужую оценку удалить нельзя
    $this->deleteJson("/api/v1/users/{$user->id}/ratings/{$foreign->id}", [], $headers)
        ->assertNotFound()->assertExactJson(['message' => 'Rating not found']);
    expect(Rating::find($foreign->id))->not->toBeNull();
});

it('DELETE /users/{id}/ratings/{id}: 403 для чужого user-id, 401 без токена', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $rating = Rating::factory()->for($other)->create();

    $this->deleteJson("/api/v1/users/{$other->id}/ratings/{$rating->id}", [], $this->bearer($user))->assertForbidden();
    $this->deleteJson("/api/v1/users/{$other->id}/ratings/{$rating->id}")->assertUnauthorized();

    expect(Rating::find($rating->id))->not->toBeNull();
});
