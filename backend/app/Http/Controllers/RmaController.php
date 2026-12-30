<?php

namespace App\Http\Controllers;

use App\Http\Resources\AssetRmaResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RmaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RmaController extends Controller
{
    public function __construct(
        private readonly RmaService $rmas,
        private readonly ActivityLogger $activity,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return AssetRmaResource::collection($this->rmas->history($user, $filters));
    }

    public function serials(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['required', 'integer', 'exists:subcategories,id'],
            'product_type_id' => ['nullable', 'integer', 'exists:product_types,id'],
            'model_id' => ['nullable', 'integer', 'exists:models,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $result = $this->rmas->availableSerials($user, $filters);

        return response()->json($result);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'new_serial_number' => ['required', 'string', 'max:255'],
            'rma_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            ...\App\Support\ValidationCopy::messages(),
            'asset_id.required' => 'Select a serial number to replace.',
            'new_serial_number.required' => 'Enter the new serial number.',
            'rma_date.required' => 'Enter the RMA date.',
            'rma_date.date' => 'Enter a valid RMA date.',
        ], \App\Support\ValidationCopy::attributes());

        /** @var User $user */
        $user = $request->user();
        $rma = $this->rmas->replaceSerial(
            $user,
            (int) $validated['asset_id'],
            $validated['new_serial_number'],
            $validated['reason'] ?? null,
            $validated['rma_date'] ?? null,
        );

        $this->activity->log('rma_replaced', 'rma', $rma->id, [
            'old_serial_number' => $rma->old_serial_number,
        ], [
            'new_serial_number' => $rma->new_serial_number,
            'asset_id' => $rma->asset_id,
        ]);

        return (new AssetRmaResource($rma))->response()->setStatusCode(201);
    }

    public function export(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
        ]);

        return $this->rmas->export($user, $filters);
    }
}
