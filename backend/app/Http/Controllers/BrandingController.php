<?php

namespace App\Http\Controllers;

use App\Services\BrandingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandingController extends Controller
{
    public function __construct(
        private readonly BrandingService $branding,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->branding->toPublicArray()]);
    }

    public function updateSidebarCover(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cover' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $data = $this->branding->storeSidebarCover($validated['cover']);

        return response()->json([
            'message' => 'Mini portada del sidebar actualizada correctamente.',
            'data'    => $data,
        ]);
    }

    public function removeSidebarCover(): JsonResponse
    {
        $data = $this->branding->removeSidebarCover();

        return response()->json([
            'message' => 'Mini portada del sidebar eliminada.',
            'data'    => $data,
        ]);
    }
}
