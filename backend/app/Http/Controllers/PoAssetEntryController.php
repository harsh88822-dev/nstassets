<?php

namespace App\Http\Controllers;

use App\Models\CustomerPo;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PoAssetEntryService;
use App\Services\PoAssetExcelService;
use App\Services\PoSpareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PoAssetEntryController extends Controller
{
    public function __construct(
        private readonly PoAssetEntryService $entries,
        private readonly PoAssetExcelService $excel,
        private readonly PoSpareService $spares,
        private readonly ActivityLogger $activity,
    ) {}

    public function orders(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
        ], [
            'project_id.required' => 'Select a project.',
        ]);

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->entries->orders($user, (int) $validated['project_id']),
        ]);
    }

    public function show(Request $request, int $customerPo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->entries->sheet($user, $this->find($request, $customerPo)),
        ]);
    }

    public function excel(Request $request, int $customerPo): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->excel->download($user, $this->find($request, $customerPo));
    }

    public function upload(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ], [
            'file.required' => 'Choose an Excel file to upload.',
            'file.max' => 'The Excel file may not be larger than 10 MB.',
        ]);

        $extension = strtolower($validated['file']->getClientOriginalExtension());
        if ($extension !== 'xlsx') {
            throw ValidationException::withMessages([
                'file' => 'Upload an Excel .xlsx file.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $result = $this->excel->upload($user, $po, $validated['file']);

        $this->activity->log('imported', 'assets', $po->id, null, [
            'customer_po_id' => $po->id,
            'filled' => $result['filled'],
            'filename' => $validated['file']->getClientOriginalName(),
        ]);

        return response()->json(['data' => $result]);
    }

    public function draft(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'rows' => ['present', 'array'],
            'rows.*.customer_po_item_id' => ['nullable', 'integer'],
            'rows.*.product_type_id' => ['nullable', 'integer'],
            'rows.*.unit_index' => ['required', 'integer', 'min:1'],
            'rows.*.active_passive' => ['nullable', 'in:active,passive'],
            'rows.*.location_id' => ['nullable', 'integer'],
            'rows.*.serial_number' => ['nullable', 'string', 'max:255'],
            'rows.*.mac_address' => ['nullable', 'string', 'max:17'],
            'rows.*.warranty_start' => ['nullable', 'date'],
            'rows.*.warranty_end' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $saved = $this->entries->saveDraft($user, $this->find($request, $customerPo), $validated['rows']);

        return response()->json(['data' => $saved]);
    }

    public function store(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.customer_po_item_id' => ['nullable', 'integer'],
            'rows.*.product_type_id' => ['nullable', 'integer'],
            'rows.*.unit_index' => ['required', 'integer', 'min:1'],
            'rows.*.active_passive' => ['nullable', 'in:active,passive'],
            'rows.*.location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'rows.*.serial_number' => ['nullable', 'string', 'max:255'],
            'rows.*.mac_address' => ['nullable', 'string', 'max:17'],
            'rows.*.warranty_start' => ['nullable', 'date'],
            'rows.*.warranty_end' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $result = $this->entries->saveAssets($user, $po, $validated['rows']);
        $this->spares->releaseExcess($user, $po);
        $result['sheet'] = $this->entries->sheet($user, $po->fresh());

        if ($result['created'] > 0) {
            $this->activity->log('created', 'assets', $po->id, null, [
                'customer_po_id' => $po->id,
                'created' => $result['created'],
            ]);
        }

        return response()->json(['data' => $result], 201);
    }

    public function spares(Request $request, int $customerPo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->spares->available($user, $this->find($request, $customerPo)),
        ]);
    }

    public function bindSpares(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'customer_po_item_id' => ['required', 'integer'],
            'asset_ids' => ['required', 'array', 'min:1'],
            'asset_ids.*' => ['integer'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ], [
            'customer_po_item_id.required' => 'Select a part code.',
            'asset_ids.required' => 'Select a spare serial number.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $summary = $this->spares->bind(
            $user,
            $po,
            (int) $validated['customer_po_item_id'],
            $validated['asset_ids'],
            isset($validated['location_id']) ? (int) $validated['location_id'] : null,
        );

        $this->activity->log('updated', 'assets', $po->id, null, [
            'customer_po_id' => $po->id,
            'bound_spares' => count($validated['asset_ids']),
        ]);

        return response()->json([
            'data' => [
                'reconciliation' => $summary,
                'sheet' => $this->entries->sheet($user, $po->fresh()),
            ],
        ]);
    }

    public function unbindSpare(Request $request, int $customerPo, int $asset): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $summary = $this->spares->unbind($user, $po, $asset);

        return response()->json([
            'data' => [
                'reconciliation' => $summary,
                'sheet' => $this->entries->sheet($user, $po->fresh()),
            ],
        ]);
    }

    public function usage(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.asset_id' => ['required', 'integer'],
            'rows.*.usage_status' => ['required', 'in:installed,spare'],
        ], [
            'rows.required' => 'Select installed or spare for a saved serial.',
            'rows.*.usage_status.in' => 'Mark the serial as installed or spare.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $this->spares->mark($user, $po, $validated['rows']);

        $this->activity->log('updated', 'assets', $po->id, null, [
            'customer_po_id' => $po->id,
            'usage_marked' => count($validated['rows']),
        ]);

        return response()->json([
            'data' => [
                'sheet' => $this->entries->sheet($user, $po->fresh()),
            ],
        ]);
    }

    private function find(Request $request, int $id): CustomerPo
    {
        /** @var User $user */
        $user = $request->user();

        return CustomerPo::query()->visibleTo($user)->with('items')->findOrFail($id);
    }
}
