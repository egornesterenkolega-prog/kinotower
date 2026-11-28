<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

function signupData(array $override = []): array
{
    return array_merge([
        'fio' => 'Ivanov Ivan',
        'email' => 'ivanov@ivan.kz',
        'password' => 'asdf1234',
        'birthday' => '2006-04-15',
        'gender_id' => 1,
    ], $override);
}

// ---------- POST /api/v1/auth/signup ----------

it('POST /auth/signup: создаёт пользователя и возвращает токен', function () {
    $response = $this->postJson('/api/v1/auth/signup', signupData());

    $response->assertCreated()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('fio', 'Ivanov Ivan')
        ->assertJsonStructure(['status', 'token', 'id', 'fio']);

    $user = User::where('email', 'ivanov@ivan.kz')->first();
    expect($user)->not->toBeNull()
        ->and($response->json('id'))->toBe($user->id)
        ->and($user->password)->not->toBe('asdf1234')
        ->and($user->birthday->toDateString())->toBe('2006-04-15');

    // выданный токен работает
    $this->getJson('/api/v1/users/' . $user->id, ['Authorization' => 'Bearer ' . $response->json('token')])
        ->assertOk();
});

it('POST /auth/signup: валидация (422)', function (array $override, string $field) {
    $this->postJson('/api/v1/auth/signup', signupData($override))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'fio пустое' => [['fio' => ''], 'fio'],
    'fio короче 2' => [['fio' => 'I'], 'fio'],
    'fio длиннее 150' => [['fio' => str_repeat('a', 151)], 'fio'],
    'email пустой' => [['email' => ''], 'email'],
    'email не email' => [['email' => 'not-an-email'], 'email'],
    'email длиннее 50' => [['email' => str_repeat('a', 45) . '@b.com'], 'email'],
    'password пустой' => [['password' => ''], 'password'],
    'password короче 6' => [['password' => '12345'], 'password'],
    'birthday пустая' => [['birthday' => ''], 'birthday'],
    'birthday не дата' => [['birthday' => 'вчера'], 'birthday'],
    'gender_id пустой' => [['gender_id' => null], 'gender_id'],
    'gender_id не существует' => [['gender_id' => 99], 'gender_id'],
]);

it('POST /auth/signup: email должен быть уникальным', function () {
    User::factory()->create(['email' => 'ivanov@ivan.kz']);

    $this->postJson('/api/v1/auth/signup', signupData())
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
});

// ---------- POST /api/v1/auth/signin ----------

it('POST /auth/signin: возвращает токен при верных данных', function () {
    $user = User::factory()->create(['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234', 'fio' => 'Ivanov Ivan']);

    $response = $this->postJson('/api/v1/auth/signin', ['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234']);

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('id', $user->id)
        ->assertJsonPath('fio', 'Ivanov Ivan')
        ->assertJsonStructure(['status', 'token', 'id', 'fio']);
});

it('POST /auth/signin: 401 при неверном пароле или email', function (string $email, string $password) {
    User::factory()->create(['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234']);

    $this->postJson('/api/v1/auth/signin', ['email' => $email, 'password' => $password])
        ->assertUnauthorized()
        ->assertExactJson(['status' => 'invalid', 'message' => 'Wrong email or password']);
})->with([
    'неверный пароль' => ['ivanov@ivan.kz', 'wrong-pass'],
    'неизвестный email' => ['nobody@ivan.kz', 'asdf1234'],
]);

it('POST /auth/signin: удалённый пользователь войти не может', function () {
    User::factory()->create(['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234'])->delete();

    $this->postJson('/api/v1/auth/signin', ['email' => 'ivanov@ivan.kz', 'password' => 'asdf1234'])
        ->assertUnauthorized();
});

it('POST /auth/signin: валидация (422)', function (array $body, string $field) {
    $this->postJson('/api/v1/auth/signin', $body)
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'нет email' => [['password' => 'asdf1234'], 'email'],
    'email не email' => [['email' => 'abc', 'password' => 'asdf1234'], 'email'],
    'нет пароля' => [['email' => 'a@b.kz'], 'password'],
    'пароль короче 6' => [['email' => 'a@b.kz', 'password' => '123'], 'password'],
]);

// ---------- POST /api/v1/auth/signout ----------

it('POST /auth/signout: удаляет токен текущего сеанса', function () {
    $user = User::factory()->create();
    $headers = $this->bearer($user);
    $other = $this->bearer($user); // второй сеанс этого же пользователя

    $this->postJson('/api/v1/auth/signout', [], $headers)
        ->assertOk()
        ->assertExactJson(['status' => 'success']);

    expect(PersonalAccessToken::count())->toBe(1);

    // старый токен больше не работает, второй сеанс остаётся рабочим
    $this->getJson('/api/v1/users/' . $user->id, $headers)->assertUnauthorized();
    $this->getJson('/api/v1/users/' . $user->id, $other)->assertOk();
});

it('POST /auth/signout: 401 без токена', function () {
    $this->postJson('/api/v1/auth/signout')
        ->assertUnauthorized()
        ->assertJsonStructure(['message']);
});

it('закрытые эндпоинты отвечают JSON 401 и без заголовка Accept', function () {
    $this->post('/api/v1/auth/signout')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json');
});
