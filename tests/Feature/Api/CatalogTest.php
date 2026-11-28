<?php

use App\Models\Category;
use App\Models\Country;
use App\Models\Film;

// ---------- GET /api/v1/categories ----------

it('GET /categories: список жанров с родителем и количеством фильмов', function () {
    $action = Category::factory()->create(['name' => 'Action']);
    $western = Category::factory()->create(['name' => 'Western', 'parent_id' => $action->id]);

    Film::factory()->count(2)->create()->each(fn ($film) => $film->categories()->attach($western->id));
    Film::factory()->create()->categories()->attach($action->id);

    // удалённый фильм не считается
    $deletedFilm = Film::factory()->create();
    $deletedFilm->categories()->attach($western->id);
    $deletedFilm->delete();

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['categories' => [
            ['id' => $action->id, 'name' => 'Action', 'parentCategory' => null, 'filmCount' => 1],
            [
                'id' => $western->id,
                'name' => 'Western',
                'parentCategory' => ['id' => $action->id, 'name' => 'Action'],
                'filmCount' => 2,
            ],
        ]]);
});

it('GET /categories: удалённые жанры не показываются', function () {
    Category::factory()->create();
    Category::factory()->create()->delete();

    $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(1, 'categories');
});

it('GET /categories: пустой список', function () {
    $this->getJson('/api/v1/categories')->assertOk()->assertExactJson(['categories' => []]);
});

// ---------- GET /api/v1/countries ----------

it('GET /countries: список стран с количеством фильмов', function () {
    $pakistan = Country::factory()->create(['name' => 'Pakistan']);
    $empty = Country::factory()->create(['name' => 'Chile']);
    Film::factory()->count(3)->create(['country_id' => $pakistan->id]);
    Film::factory()->create(['country_id' => $pakistan->id])->delete();

    $this->getJson('/api/v1/countries')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['countries' => [
            ['id' => $pakistan->id, 'name' => 'Pakistan', 'filmCount' => 3],
            ['id' => $empty->id, 'name' => 'Chile', 'filmCount' => 0],
        ]]);
});

// ---------- GET /api/v1/genders ----------

it('GET /genders: список полов', function () {
    $this->getJson('/api/v1/genders')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['genders' => [
            ['id' => 1, 'name' => 'Мужской'],
            ['id' => 2, 'name' => 'Женский'],
        ]]);
});
