<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Category;
use Illuminate\Http\JsonResponse;

class CategoryController extends ApiController
{
    /**
     * GET /api/v1/categories
     */
    public function index(): JsonResponse
    {
        $categories = Category::with('parent')->withCount('films')->orderBy('id')->get();

        return response()->json([
            'categories' => $categories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'parentCategory' => $category->parent
                    ? ['id' => $category->parent->id, 'name' => $category->parent->name]
                    : null,
                'filmCount' => $category->films_count,
            ])->values(),
        ]);
    }
}
