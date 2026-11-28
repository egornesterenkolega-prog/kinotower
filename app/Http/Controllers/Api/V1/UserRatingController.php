<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\RatingResource;
use App\Models\Rating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserRatingController extends ApiController
{
    /**
     * GET /api/v1/users/{user-id}/ratings
     */
    public function index(Request $request, string $userId): JsonResponse
    {
        $user = $this->ownUser($request, $userId);

        $ratings = $user->ratings()->with('film')->orderBy('id')->get();

        return response()->json(['ratings' => RatingResource::collection($ratings)]);
    }

    /**
     * POST /api/v1/users/{user-id}/ratings
     */
    public function store(Request $request, string $userId): JsonResponse
    {
        $user = $this->ownUser($request, $userId);

        $data = $request->validate([
            'film_id' => ['required', 'integer', 'exists:films,id,deleted_at,NULL'],
            'ball' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        if (Rating::where('user_id', $user->id)->where('film_id', $data['film_id'])->exists()) {
            return response()->json(['status' => 'invalid', 'message' => 'Score exist'], 401);
        }

        $rating = $user->ratings()->create($data);
        $rating->load('film');

        return response()->json(new RatingResource($rating), 201);
    }

    /**
     * DELETE /api/v1/users/{user-id}/ratings/{id}
     */
    public function destroy(Request $request, string $userId, string $id): Response
    {
        $user = $this->ownUser($request, $userId);

        $rating = $this->findOrFail($user->ratings()->getQuery(), $id, 'Rating not found');
        $rating->delete();

        return response()->noContent();
    }
}
