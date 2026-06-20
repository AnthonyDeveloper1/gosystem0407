<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\ClientActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientActionLogController extends Controller
{
    public function __construct(private readonly ClientActivityLogService $service) {}

    public function index(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $result = $this->service->listForClient($client, (int) ($validated['per_page'] ?? 30));

        return response()->json(['data' => $result['items'], 'meta' => $result['meta']]);
    }
}
