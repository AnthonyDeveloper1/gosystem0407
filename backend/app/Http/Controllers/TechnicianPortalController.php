<?php

namespace App\Http\Controllers;

use App\Services\InstallationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicianPortalController extends Controller
{
    public function __construct(
        private readonly InstallationService $service,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->service->summaryForTechnician($request->user()),
        ]);
    }
}
