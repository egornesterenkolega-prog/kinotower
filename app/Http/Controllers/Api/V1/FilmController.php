<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\FilmResource;
use App\Models\Film;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FilmController extends ApiController
{
    private const SORT_COLUMNS = [
        'name' => 'name',
        'year' => 'year_of_issue',
        'rating' => 'ratings_avg_ball',
    ];

    /**
     * GET /api/v1/films — поиск, пагинация, фильтрация и сортировка.
     */
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'size' => ['nullable', 'integer', 'min:1'],
            'sortBy' => ['nullable', 'in:name,year,rating'],
            'sortDir' => ['nullable', 'in:asc,desc'],
            'category' => ['nullable', 'integer', 'min:0'],
            'country' => ['nullable', 'integer', 'min:0'],
            'search' => ['nullable', 'string', 'max:150'],
        ]);

        $page = (int) ($params['page'] ?? 1);
        $size = (int) ($params['size'] ?? 10);
        $sortBy = $params['sortBy'] ?? 'name';
        $sortDir = $params['sortDir'] ?? 'asc';
        $category = (int) ($params['category'] ?? 0);
        $country = (int) ($params['country'] ?? 0);
        $search = $params['search'] ?? null;

        $films = $this->baseQuery()
            ->when($category > 0, fn ($q) => $q->whereHas(
                'categories',
                fn ($c) => $c->where('categories.id', $category)
            ))
            ->when($country > 0, fn ($q) => $q->where('country_id', $country))
            ->when($search !== null && $search !== '', fn ($q) => $q->where('name', 'like', '%' . $search . '%'))
            ->orderBy(self::SORT_COLUMNS[$sortBy], $sortDir)
            ->orderBy('id')
            ->paginate($size, ['*'], 'page', $page);

        return response()->json([
            'page' => $page,
            'size' => count($films->items()),
            'total' => $films->total(),
            'films' => FilmResource::collection($films->items()),
        ]);
    }

    /**
     * GET /api/v1/films/{id}
     */
    public function show(string $id): JsonResponse
    {
        $film = $this->findOrFail($this->baseQuery(), $id, 'Film not found');

        return response()->json(new FilmResource($film));
    }

    private function baseQuery()
    {
        return Film::query()
            ->with(['country', 'categories'])
            ->withAvg('ratings', 'ball')
            ->withCount(['reviews as review_count' => fn ($q) => $q->where('is_approved', true)]);
    }
}
