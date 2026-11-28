<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\UserReviewResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserReviewController extends ApiController
{
    /**
     * GET /api/v1/users/{user-id}/reviews
     */
    public function index(Request $request, string $userId): JsonResponse
    {
        $user = $this->ownUser($request, $userId);

        $reviews = $user->reviews()->with('film')->orderBy('id')->get();

        return response()->json(['reviews' => UserReviewResource::collection($reviews)]);
    }

    /**
     * POST /api/v1/users/{user-id}/reviews
     */
    public function store(Request $request, string $userId): JsonResponse
    {
        $user = $this->ownUser($request, $userId);

        $data = $request->validate([
            'film_id' => ['required', 'integer', 'exists:films,id,deleted_at,NULL'],
            'message' => ['required', 'string', 'min:4', 'max:1024'],
        ]);

        $review = $user->reviews()->create($data + ['is_approved' => false]);
        $review->load('film');

        return response()->json(new UserReviewResource($review), 201);
    }

    /**
     * DELETE /api/v1/users/{user-id}/reviews/{id}
     */
    public function destroy(Request $request, string $userId, string $id): Response
    {
        $user = $this->ownUser($request, $userId);

        $review = $this->findOrFail($user->reviews()->getQuery(), $id, 'Review not found');
        $review->delete();

        return response()->noContent();
    }
}
