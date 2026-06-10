<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function __invoke(): JsonResponse
    {
        $user = Auth::user();

        $reniecConfigured = ! empty(Setting::get('reniec_token', ''))
            || ! empty(config('services.reniec.token', ''));

        return response()->json([
            'role'              => $user->role,
            'user_name'         => $user->name,
            'reniec_configured' => $reniecConfigured,
            'reniec_enabled'    => Setting::get('reniec_enabled', '0') === '1',
            'resumen'           => $this->dashboard->resumen(),
            'consulted_at'      => now()->toIso8601String(),
        ]);
    }
}
