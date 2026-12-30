<?php

namespace App\Http\Controllers;

use App\Models\CustomerPo;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PoAssetEntryService;
use App\Services\PoAssetExcelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PoAssetEntryController extends Controller
{
    public function __construct(
        private readonly PoAssetEntryService $entries,
        private readonly PoAssetExcelService $excel,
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
            'rows.*.customer_po_item_id' => ['required', 'integer'],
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
            'rows.*.customer_po_item_id' => ['required', 'integer'],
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

        if ($result['created'] > 0) {
            $this->activity->log('created', 'assets', $po->id, null, [
                'customer_po_id' => $po->id,
                'created' => $result['created'],
            ]);
        }

        return response()->json(['data' => $result], 201);
    }

    private function find(Request $request, int $id): CustomerPo
    {
        /** @var User $user */
        $user = $request->user();

        return CustomerPo::query()->visibleTo($user)->with('items')->findOrFail($id);
    }
}
