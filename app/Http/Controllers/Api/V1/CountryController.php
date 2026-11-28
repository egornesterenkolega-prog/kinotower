<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Country;
use Illuminate\Http\JsonResponse;

class CountryController extends ApiController
{
    /**
     * GET /api/v1/countries
     */
    public function index(): JsonResponse
    {
        $countries = Country::withCount('films')->orderBy('id')->get();

        return response()->json([
            'countries' => $countries->map(fn ($country) => [
                'id' => $country->id,
                'name' => $country->name,
                'filmCount' => $country->films_count,
            ])->values(),
        ]);
    }
}
