<?php

namespace App\Http\Controllers;

use App\Services\SalesRiskClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesRiskClientController extends Controller
{
    public function __construct(private readonly SalesRiskClientService $service) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->service->forVendedora($request->user()),
        ]);
    }
}
