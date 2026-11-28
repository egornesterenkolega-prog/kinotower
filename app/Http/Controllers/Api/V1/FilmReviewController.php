<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\FilmReviewResource;
use App\Models\Film;
use Illuminate\Http\JsonResponse;

class FilmReviewController extends ApiController
{
    /**
     * GET /api/v1/films/{film-id}/reviews — одобренные отзывы фильма.
     */
    public function index(string $filmId): JsonResponse
    {
        /** @var Film $film */
        $film = $this->findOrFail(Film::query(), $filmId, 'Film not found');

        $reviews = $film->reviews()
            ->where('is_approved', true)
            ->with('user')
            ->orderBy('id')
            ->get();

        return response()->json(['reviews' => FilmReviewResource::collection($reviews)]);
    }
}
