<?php

use App\Models\Category;
use App\Models\Country;
use App\Models\Film;
use App\Models\Rating;
use App\Models\Review;

// ---------- GET /api/v1/films ----------

it('GET /films: возвращает страницу по умолчанию (page=1, size=10)', function () {
    Film::factory()->count(12)->create();

    $response = $this->getJson('/api/v1/films');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('page', 1)
        ->assertJsonPath('size', 10)
        ->assertJsonPath('total', 12)
        ->assertJsonCount(10, 'films')
        ->assertJsonStructure(['films' => [[
            'id', 'name', 'duration', 'year_of_issue', 'age', 'link_img', 'link_kinopoisk',
            'link_video', 'created_at', 'country' => ['id', 'name'], 'categories', 'ratingAvg', 'reviewCount',
        ]]]);
});

it('GET /films: size в ответе — фактическое количество фильмов на странице', function () {
    Film::factory()->count(12)->create();

    $this->getJson('/api/v1/films?page=2')
        ->assertOk()
        ->assertJsonPath('page', 2)
        ->assertJsonPath('size', 2)
        ->assertJsonPath('total', 12)
        ->assertJsonCount(2, 'films');

    $this->getJson('/api/v1/films?page=3')
        ->assertOk()
        ->assertJsonPath('size', 0)
        ->assertJsonCount(0, 'films');
});

it('GET /films: учитывает параметр size', function () {
    Film::factory()->count(7)->create();

    $this->getJson('/api/v1/films?size=3&page=3')
        ->assertOk()
        ->assertJsonPath('size', 1)
        ->assertJsonPath('total', 7);
});

it('GET /films: по умолчанию сортирует по названию по возрастанию', function () {
    Film::factory()->create(['name' => 'Бета']);
    Film::factory()->create(['name' => 'Альфа']);
    Film::factory()->create(['name' => 'Гамма']);

    $this->getJson('/api/v1/films')
        ->assertJsonPath('films.0.name', 'Альфа')
        ->assertJsonPath('films.2.name', 'Гамма');

    $this->getJson('/api/v1/films?sortBy=name&sortDir=desc')
        ->assertJsonPath('films.0.name', 'Гамма')
        ->assertJsonPath('films.2.name', 'Альфа');
});

it('GET /films: сортировка по году', function () {
    Film::factory()->create(['name' => 'A', 'year_of_issue' => 2010]);
    Film::factory()->create(['name' => 'B', 'year_of_issue' => 1999]);
    Film::factory()->create(['name' => 'C', 'year_of_issue' => 2020]);

    $this->getJson('/api/v1/films?sortBy=year&sortDir=asc')
        ->assertJsonPath('films.*.year_of_issue', [1999, 2010, 2020]);

    $this->getJson('/api/v1/films?sortBy=year&sortDir=desc')
        ->assertJsonPath('films.*.year_of_issue', [2020, 2010, 1999]);
});

it('GET /films: сортировка по среднему рейтингу', function () {
    $low = Film::factory()->create(['name' => 'Low']);
    $high = Film::factory()->create(['name' => 'High']);
    $mid = Film::factory()->create(['name' => 'Mid']);

    Rating::factory()->for($low)->create(['ball' => 1]);
    Rating::factory()->for($high)->create(['ball' => 5]);
    Rating::factory()->for($high)->create(['ball' => 5]);
    Rating::factory()->for($mid)->create(['ball' => 2]);
    Rating::factory()->for($mid)->create(['ball' => 4]);

    $this->getJson('/api/v1/films?sortBy=rating&sortDir=desc')
        ->assertJsonPath('films.*.name', ['High', 'Mid', 'Low']);

    $this->getJson('/api/v1/films?sortBy=rating&sortDir=asc')
        ->assertJsonPath('films.*.name', ['Low', 'Mid', 'High']);
});

it('GET /films: фильтр по жанру', function () {
    $drama = Category::factory()->create();
    $other = Category::factory()->create();
    $inDrama = Film::factory()->create();
    $inOther = Film::factory()->create();
    $inDrama->categories()->attach($drama->id);
    $inOther->categories()->attach($other->id);

    $this->getJson('/api/v1/films?category=' . $drama->id)
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('films.0.id', $inDrama->id);

    // category=0 — без фильтра
    $this->getJson('/api/v1/films?category=0')->assertJsonPath('total', 2);
});

it('GET /films: фильтр по стране', function () {
    $ru = Country::factory()->create();
    $us = Country::factory()->create();
    Film::factory()->count(2)->create(['country_id' => $ru->id]);
    Film::factory()->create(['country_id' => $us->id]);

    $this->getJson('/api/v1/films?country=' . $ru->id)
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonPath('films.0.country.id', $ru->id);

    $this->getJson('/api/v1/films?country=0')->assertJsonPath('total', 3);
});

it('GET /films: поиск по названию', function () {
    Film::factory()->create(['name' => 'Black Mirror']);
    Film::factory()->create(['name' => 'Black Swan']);
    Film::factory()->create(['name' => 'Inception']);

    $this->getJson('/api/v1/films?search=black')
        ->assertOk()
        ->assertJsonPath('total', 2);

    $this->getJson('/api/v1/films?search=Inception')
        ->assertJsonPath('total', 1)
        ->assertJsonPath('films.0.name', 'Inception');

    $this->getJson('/api/v1/films?search=nothing')->assertJsonPath('total', 0);
});

it('GET /films: комбинирует фильтры и поиск', function () {
    $country = Country::factory()->create();
    $category = Category::factory()->create();
    $match = Film::factory()->create(['name' => 'Match', 'country_id' => $country->id]);
    $match->categories()->attach($category->id);
    Film::factory()->create(['name' => 'Match 2', 'country_id' => $country->id]); // без жанра
    Film::factory()->create(['name' => 'Other']);

    $this->getJson("/api/v1/films?search=match&country={$country->id}&category={$category->id}")
        ->assertJsonPath('total', 1)
        ->assertJsonPath('films.0.id', $match->id);
});

it('GET /films: ratingAvg, reviewCount (только одобренные), жанры и страна', function () {
    $film = Film::factory()->create(['link_img' => null, 'link_kinopoisk' => null]);
    $category = Category::factory()->create();
    $film->categories()->attach($category->id);

    Rating::factory()->for($film)->create(['ball' => 4]);
    Rating::factory()->for($film)->create(['ball' => 5]);
    Review::factory()->for($film)->approved()->count(2)->create();
    Review::factory()->for($film)->create(); // не одобрен
    Review::factory()->for($film)->approved()->create()->delete(); // удалён

    $this->getJson('/api/v1/films')
        ->assertOk()
        ->assertJsonPath('films.0.ratingAvg', 4.5)
        ->assertJsonPath('films.0.reviewCount', 2)
        ->assertJsonPath('films.0.link_img', null)
        ->assertJsonPath('films.0.link_kinopoisk', null)
        ->assertJsonPath('films.0.country.name', $film->country->name)
        ->assertJsonPath('films.0.categories.0.id', $category->id)
        ->assertJsonPath('films.0.categories.0.name', $category->name);
});

it('GET /films: created_at в формате ISO-8601', function () {
    Film::factory()->create();

    $date = $this->getJson('/api/v1/films')->json('films.0.created_at');

    expect($date)->toMatch(ISO_DATE);
});

it('GET /films: не показывает удалённые фильмы', function () {
    Film::factory()->create();
    Film::factory()->create()->delete();

    $this->getJson('/api/v1/films')->assertJsonPath('total', 1);
});

it('GET /films: неверные параметры дают 422', function (string $query) {
    $this->getJson('/api/v1/films?' . $query)->assertStatus(422);
})->with(['page=0', 'size=0', 'size=abc', 'sortBy=foo', 'sortDir=up']);

// ---------- GET /api/v1/films/{id} ----------

it('GET /films/{id}: возвращает фильм', function () {
    $film = Film::factory()->create(['name' => 'Black Mirror', 'duration' => 150, 'year_of_issue' => 2010, 'age' => 18]);
    $category = Category::factory()->create();
    $film->categories()->attach($category->id);
    Rating::factory()->for($film)->create(['ball' => 4]);
    Review::factory()->for($film)->approved()->create();

    $this->getJson('/api/v1/films/' . $film->id)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJson([
            'id' => $film->id,
            'name' => 'Black Mirror',
            'duration' => 150,
            'year_of_issue' => 2010,
            'age' => 18,
            'link_img' => null,
            'link_kinopoisk' => null,
            'link_video' => $film->link_video,
            'country' => ['id' => $film->country_id, 'name' => $film->country->name],
            'categories' => [['id' => $category->id, 'name' => $category->name]],
            'ratingAvg' => 4,
            'reviewCount' => 1,
        ]);
});

it('GET /films/{id}: 404 при неверном id', function (string $id) {
    $this->getJson('/api/v1/films/' . $id)
        ->assertNotFound()
        ->assertExactJson(['message' => 'Film not found']);
})->with(['999', 'abc']);

it('GET /films/{id}: 404 для удалённого фильма', function () {
    $film = Film::factory()->create();
    $film->delete();

    $this->getJson('/api/v1/films/' . $film->id)
        ->assertNotFound()
        ->assertExactJson(['message' => 'Film not found']);
});
