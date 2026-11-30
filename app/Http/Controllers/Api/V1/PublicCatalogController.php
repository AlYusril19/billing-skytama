<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PublicCatalog\PublicCatalogService;
use Illuminate\Http\JsonResponse;

/**
 * API publik baca-saja (Phase 13): profil perusahaan & paket internet aktif.
 * Tanpa login; dibatasi rate limiter `public-api`.
 */
class PublicCatalogController extends Controller
{
    public function __construct(private PublicCatalogService $catalog) {}

    public function company(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->company()]);
    }

    public function packages(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->packages()]);
    }
}
