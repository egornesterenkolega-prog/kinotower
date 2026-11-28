<?php

use App\Models\Film;
use App\Models\Review;
use App\Models\User;

// ---------- GET /api/v1/films/{film-id}/reviews ----------

it('GET /films/{id}/reviews: возвращает только одобренные отзывы', function () {
    $film = Film::factory()->create();
    $author = User::factory()->create(['fio' => 'Ivanov Ivan']);

    $approved = Review::factory()->for($film)->for($author)->approved()->create(['message' => 'Very Good!']);
    Review::factory()->for($film)->create(); // не одобрен
    Review::factory()->for($film)->approved()->create()->delete(); // удалён
    Review::factory()->approved()->create(); // чужой фильм

    $response = $this->getJson("/api/v1/films/{$film->id}/reviews");

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonCount(1, 'reviews')
        ->assertJsonPath('reviews.0.id', $approved->id)
        ->assertJsonPath('reviews.0.user.id', $author->id)
        ->assertJsonPath('reviews.0.user.fio', 'Ivanov Ivan')
        ->assertJsonPath('reviews.0.message', 'Very Good!');

    expect($response->json('reviews.0.created_at'))->toMatch(ISO_DATE);
});

it('GET /films/{id}/reviews: пустой список, если одобренных нет', function () {
    $film = Film::factory()->create();

    $this->getJson("/api/v1/films/{$film->id}/reviews")
        ->assertOk()
        ->assertExactJson(['reviews' => []]);
});

it('GET /films/{id}/reviews: 404 при неверном film-id', function () {
    $this->getJson('/api/v1/films/999/reviews')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Film not found']);
});
