<?php

namespace App\Http\Controllers;

use App\Models\MessageTemplate;
use App\Services\MessageTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class MessageTemplateController extends Controller
{
    public function __construct(
        private readonly MessageTemplateService $templateService,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->templateService->list(),
            'meta' => $this->templateService->meta(),
        ]);
    }

    public function show(MessageTemplate $messageTemplate): JsonResponse
    {
        return response()->json([
            'data' => $this->templateService->format($messageTemplate),
            'meta' => $this->templateService->meta(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code'                => ['required', 'string', 'max:80'],
            'name'                => ['required', 'string', 'max:160'],
            'event'               => ['nullable', 'string', 'max:80'],
            'content'             => ['required', 'string'],
            'active'              => ['sometimes', 'boolean'],
            'description'         => ['nullable', 'string', 'max:500'],
            'available_variables' => ['sometimes', 'nullable', 'array'],
            'sort_order'          => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);

        try {
            $template = $this->templateService->create($validated);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Plantilla creada correctamente.',
            'data'    => $this->templateService->format($template),
        ], 201);
    }

    public function update(Request $request, MessageTemplate $messageTemplate): JsonResponse
    {
        $validated = $request->validate([
            'code'                => ['sometimes', 'string', 'max:80'],
            'name'                => ['sometimes', 'string', 'max:160'],
            'event'               => ['sometimes', 'nullable', 'string', 'max:80'],
            'content'             => ['sometimes', 'string'],
            'active'              => ['sometimes', 'boolean'],
            'description'         => ['sometimes', 'nullable', 'string', 'max:500'],
            'available_variables' => ['sometimes', 'nullable', 'array'],
            'sort_order'          => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);

        try {
            $template = $this->templateService->update($messageTemplate, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Plantilla actualizada correctamente.',
            'data'    => $this->templateService->format($template),
        ]);
    }

    public function toggleActive(Request $request, MessageTemplate $messageTemplate): JsonResponse
    {
        $validated = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $template = $this->templateService->setActive($messageTemplate, (bool) $validated['active']);

        return response()->json([
            'success' => true,
            'message' => $template->active
                ? 'Plantilla activada correctamente.'
                : 'Plantilla desactivada correctamente.',
            'data'    => $this->templateService->format($template),
        ]);
    }

    public function preview(Request $request, MessageTemplate $messageTemplate): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['sometimes', 'nullable', 'string'],
        ]);

        try {
            $preview = $this->templateService->preview(
                $messageTemplate,
                $validated['content'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data'    => $preview,
        ]);
    }

    public function sendTest(Request $request, MessageTemplate $messageTemplate): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['sometimes', 'nullable', 'string'],
        ]);

        $result = $this->templateService->sendTest(
            $messageTemplate,
            $validated['content'] ?? null,
        );

        $status = $result['success'] ? 200 : 422;

        return response()->json($result, $status);
    }
}
