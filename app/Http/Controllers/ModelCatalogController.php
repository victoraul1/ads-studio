<?php

namespace App\Http\Controllers;

use App\Services\ModelCatalog;
use Illuminate\Http\JsonResponse;

class ModelCatalogController extends Controller
{
    public function __invoke(string $provider, ModelCatalog $catalog): JsonResponse
    {
        return response()->json($catalog->forProvider($provider))->header('Cache-Control', 'private, no-store');
    }
}
