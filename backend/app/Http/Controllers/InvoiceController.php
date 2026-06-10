<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['estado', 'search', 'client_id']);

        return response()->json([
            'data'  => $this->service->index($filters),
            'stats' => $this->service->stats(),
        ]);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return response()->json(['data' => $this->service->show($invoice)]);
    }

    public function pagar(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $data = $this->service->markPaid($invoice, $validated['observacion'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Factura marcada como pagada.',
            'data'    => $data,
        ]);
    }

    public function anular(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $data = $this->service->annul($invoice, $validated['observacion'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Factura anulada.',
            'data'    => $data,
        ]);
    }
}
