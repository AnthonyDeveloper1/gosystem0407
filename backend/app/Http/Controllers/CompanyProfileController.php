<?php

namespace App\Http\Controllers;

use App\Services\CompanyProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyProfileController extends Controller
{
    public function __construct(
        private readonly CompanyProfileService $companyProfile,
    ) {}

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trade_name'                  => ['sometimes', 'required', 'string', 'max:120'],
            'legal_name'                  => ['sometimes', 'nullable', 'string', 'max:160'],
            'ruc'                         => ['sometimes', 'nullable', 'string', 'max:20'],
            'address'                     => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone'                       => ['sometimes', 'nullable', 'string', 'max:32'],
            'email'                       => ['sometimes', 'nullable', 'email', 'max:120'],
            'portal_name'                 => ['sometimes', 'required', 'string', 'max:120'],
            'pwa_app_name'                => ['sometimes', 'required', 'string', 'max:120'],
            'pwa_theme_color'             => ['sometimes', 'required', 'string', 'max:16', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'messaging_include_corporate' => ['sometimes', 'boolean'],
            'messaging_include_personal'  => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['ruc']) && ! preg_match('/^\d{11}$/', $validated['ruc'])) {
            return response()->json([
                'message' => 'El RUC debe tener 11 dígitos.',
                'errors'  => ['ruc' => ['El RUC debe tener 11 dígitos.']],
            ], 422);
        }

        $data = $this->companyProfile->update($validated);

        return response()->json([
            'message' => 'Perfil de empresa actualizado correctamente.',
            'data'    => $data,
        ]);
    }
}
