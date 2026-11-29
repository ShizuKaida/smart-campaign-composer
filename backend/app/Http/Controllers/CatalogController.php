<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Catalog;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    /**
     * What the rule editor can offer (D-70). Keys only; the frontend adds the Turkish labels (D-56).
     */
    public function __invoke(Catalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->toArray()]);
    }
}
