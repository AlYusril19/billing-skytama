<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateThemeRequest;
use App\Services\Appearance\ThemeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/** Simpan tema tampilan milik pengguna yang login (panel "Atur tampilan"). */
class ThemeController extends Controller
{
    public function update(UpdateThemeRequest $request, ThemeService $themes): JsonResponse
    {
        $settings = $request->boolean('reset')
            ? $themes->reset($request->user())
            : $themes->save($request->user(), Arr::except($request->validated(), 'reset'));

        return response()->json(['settings' => $settings, 'attributes' => $themes->attributes($settings)]);
    }
}
