<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Landing\Http\Requests\EditorImageRequest;
use Landing\Support\ImageStore;

/**
 * Upload gambar dari editor teks kaya (TinyMCE images_upload_url) — web & API.
 * Disimpan di disk publik storage/app/public/landing/editor/<tahun>/<bulan>/.
 * Respons {"location": "<url>"} sesuai format TinyMCE.
 */
class EditorImageController extends Controller
{
    public function store(EditorImageRequest $request, ImageStore $images): JsonResponse
    {
        $path = $images->store($request->file('file'), 'editor');

        // URL relatif "/storage/..." agar konten tetap benar di domain billing maupun LANDING_DOMAIN
        // (keduanya melayani folder public/ yang sama).
        return response()->json(['location' => '/storage/'.$path, 'path' => $path], 201);
    }
}
