<?php

namespace App\Http\Controllers;

use App\Services\BrandingService;
use App\Services\CompanyProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class BrandingController extends Controller
{
    public function __construct(
        private readonly BrandingService $branding,
        private readonly CompanyProfileService $companyProfile,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => array_merge(
                $this->branding->toPublicArray(),
                $this->companyProfile->toPublicArray(),
            ),
        ]);
    }

    public function manifest(): \Symfony\Component\HttpFoundation\Response
    {
        $company = $this->companyProfile->toPublicArray();

        $appName = $company['pwa_app_name'] ?: $company['trade_name'];
        $themeColor = $company['pwa_theme_color'] ?: '#1677ff';

        $manifest = [
            'id'               => '/login',
            'name'             => $appName,
            'short_name'       => $company['portal_name'] ?: $company['trade_name'],
            'description'      => 'Acceso directo al panel administrativo — Sistema ERP ISP / WISP',
            'start_url'        => '/login',
            'scope'            => '/',
            'display'          => 'standalone',
            'orientation'      => 'portrait-primary',
            'background_color' => '#ffffff',
            'theme_color'      => $themeColor,
            'lang'             => $company['locale'] ?: 'es',
            'icons'            => $this->branding->buildManifestIcons(),
        ];

        return Response::json($manifest)->header('Content-Type', 'application/manifest+json');
    }

    public function updateSidebarCover(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cover' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $data = $this->branding->storeSidebarCover($validated['cover']);

        return response()->json([
            'message' => 'Mini portada del sidebar actualizada correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function removeSidebarCover(): JsonResponse
    {
        $data = $this->branding->removeSidebarCover();

        return response()->json([
            'message' => 'Mini portada del sidebar eliminada.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function updateLoginBranding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login_title'    => ['required', 'string', 'max:80'],
            'login_subtitle' => ['required', 'string', 'max:160'],
        ]);

        $data = $this->branding->updateLoginBranding(
            $validated['login_title'],
            $validated['login_subtitle'],
        );

        return response()->json([
            'message' => 'Pantalla de inicio de sesión actualizada correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function updateLoginLogo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ]);

        $data = $this->branding->storeLoginLogo($validated['logo']);

        return response()->json([
            'message' => 'Logo de inicio de sesión actualizado correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function removeLoginLogo(): JsonResponse
    {
        $data = $this->branding->removeLoginLogo();

        return response()->json([
            'message' => 'Logo del formulario de login eliminado.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function updateLoginBrandLogo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ]);

        $data = $this->branding->storeLoginBrandLogo($validated['logo']);

        return response()->json([
            'message' => 'Logo del panel de login actualizado correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function removeLoginBrandLogo(): JsonResponse
    {
        $data = $this->branding->removeLoginBrandLogo();

        return response()->json([
            'message' => 'Logo del panel de login eliminado.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function updateErpLogo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ]);

        $data = $this->branding->storeErpLogo($validated['logo']);

        return response()->json([
            'message' => 'Logo ERP actualizado correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function removeErpLogo(): JsonResponse
    {
        $data = $this->branding->removeErpLogo();

        return response()->json([
            'message' => 'Logo ERP eliminado.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function updatePortalLogo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ]);

        $data = $this->branding->storePortalLogo($validated['logo']);

        return response()->json([
            'message' => 'Logo del portal actualizado correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function removePortalLogo(): JsonResponse
    {
        $data = $this->branding->removePortalLogo();

        return response()->json([
            'message' => 'Logo del portal eliminado.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function updatePwaIcon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'icon' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $data = $this->branding->storePwaIcon($validated['icon']);

        return response()->json([
            'message' => 'Ícono PWA actualizado correctamente.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }

    public function removePwaIcon(): JsonResponse
    {
        $data = $this->branding->removePwaIcon();

        return response()->json([
            'message' => 'Ícono PWA eliminado.',
            'data'    => array_merge($data, $this->companyProfile->toPublicArray()),
        ]);
    }
}
