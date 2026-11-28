<?php

use App\Models\Rating;
use App\Models\Review;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

// ---------- GET /api/v1/users/{id} ----------

it('GET /users/{id}: возвращает данные пользователя', function () {
    $user = User::factory()->create([
        'fio' => 'Ivanov Ivan',
        'email' => 'ivanov@ivan.kz',
        'birthday' => '2006-04-15',
        'gender_id' => 1,
    ]);
    Review::factory()->for($user)->count(3)->create();
    Rating::factory()->for($user)->count(2)->create();
    Review::factory()->for($user)->create()->delete(); // удалённый не считается

    $this->getJson('/api/v1/users/' . $user->id, $this->bearer($user))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([
            'id' => $user->id,
            'fio' => 'Ivanov Ivan',
            'email' => 'ivanov@ivan.kz',
            'birthday' => '2006-04-15',
            'gender' => ['id' => 1, 'name' => 'Мужской'],
            'reviewCount' => 3,
            'ratingCount' => 2,
        ]);
});

it('GET /users/{id}: 401 без токена', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/users/' . $user->id)->assertUnauthorized();
});

it('GET /users/{id}: 404 при неверном id', function (string $id) {
    $user = User::factory()->create();

    $this->getJson('/api/v1/users/' . $id, $this->bearer($user))
        ->assertNotFound()
        ->assertExactJson(['message' => 'User not found']);
})->with(['999', 'abc']);

it('GET /users/{id}: нельзя смотреть данные другого пользователя (403)', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->getJson('/api/v1/users/' . $other->id, $this->bearer($user))->assertForbidden();
});

// ---------- PUT /api/v1/users ----------

it('PUT /users: обновляет свои данные', function () {
    $user = User::factory()->create(['email' => 'old@ivan.kz', 'gender_id' => 1]);

    $this->putJson('/api/v1/users', [
        'fio' => 'Petrov Petr',
        'email' => 'new@ivan.kz',
        'birthday' => '1999-12-31',
        'gender_id' => 2,
    ], $this->bearer($user))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['status' => 'success']);

    $user->refresh();
    expect($user->fio)->toBe('Petrov Petr')
        ->and($user->email)->toBe('new@ivan.kz')
        ->and($user->birthday->toDateString())->toBe('1999-12-31')
        ->and($user->gender_id)->toBe(2);
});

it('PUT /users: можно оставить свой email без изменений', function () {
    $user = User::factory()->create(['email' => 'same@ivan.kz']);

    $this->putJson('/api/v1/users', [
        'fio' => 'Same Email',
        'email' => 'same@ivan.kz',
        'birthday' => '2000-01-01',
        'gender_id' => 1,
    ], $this->bearer($user))->assertOk();
});

it('PUT /users: валидация (422)', function (array $override, string $field) {
    $user = User::factory()->create();
    User::factory()->create(['email' => 'busy@ivan.kz']);

    $body = array_merge([
        'fio' => 'Ivanov Ivan',
        'email' => 'ivanov@ivan.kz',
        'birthday' => '2006-04-15',
        'gender_id' => 1,
    ], $override);

    $this->putJson('/api/v1/users', $body, $this->bearer($user))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'fio короче 2' => [['fio' => 'I'], 'fio'],
    'fio пустое' => [['fio' => ''], 'fio'],
    'email не email' => [['email' => 'abc'], 'email'],
    'email занят другим' => [['email' => 'busy@ivan.kz'], 'email'],
    'birthday не дата' => [['birthday' => 'abc'], 'birthday'],
    'gender_id не существует' => [['gender_id' => 99], 'gender_id'],
]);

it('PUT /users: 401 без токена', function () {
    $this->putJson('/api/v1/users', [])->assertUnauthorized();
});

// ---------- DELETE /api/v1/users ----------

it('DELETE /users: пользователь удаляет свой аккаунт (204, пустое тело)', function () {
    $user = User::factory()->create(['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234']);
    $headers = $this->bearer($user);
    $other = User::factory()->create();

    $this->deleteJson('/api/v1/users', [], $headers)
        ->assertNoContent();

    expect(User::find($user->id))->toBeNull()
        ->and(User::withTrashed()->find($user->id))->not->toBeNull()   // мягкое удаление
        ->and(PersonalAccessToken::where('tokenable_id', $user->id)->count())->toBe(0)
        ->and(User::find($other->id))->not->toBeNull();

    // токен и вход больше не работают
    $this->getJson('/api/v1/users/' . $user->id, $headers)->assertUnauthorized();
    $this->postJson('/api/v1/auth/signin', ['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234'])
        ->assertUnauthorized();
});

it('DELETE /users: 401 без токена', function () {
    $this->deleteJson('/api/v1/users')->assertUnauthorized();
});
