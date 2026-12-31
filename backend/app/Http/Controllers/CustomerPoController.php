<?php

namespace App\Http\Controllers;

use App\Http\Resources\CustomerPoResource;
use App\Models\CustomerPo;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CustomerPoImportService;
use App\Services\CustomerPoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Support\ValidationCopy;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPoController extends Controller
{
    public function __construct(
        private readonly CustomerPoService $orders,
        private readonly CustomerPoImportService $imports,
        private readonly ActivityLogger $activity,
    ) {}

    public function template(): StreamedResponse
    {
        return $this->imports->template();
    }

    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
        ], [
            'file.required' => 'Choose an Excel file to upload.',
            'file.max' => 'The Excel file may not be larger than 5 MB.',
        ]);

        $extension = strtolower($validated['file']->getClientOriginalExtension());
        if ($extension !== 'xlsx') {
            throw ValidationException::withMessages([
                'file' => 'Upload an Excel .xlsx file.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        $result = $this->imports->import($validated['file'], $user);

        $this->activity->log('imported', 'customer-pos', $result['history']->id, null, [
            'filename' => $result['history']->filename,
            'success_rows' => $result['history']->success_rows,
            'error_rows' => $result['history']->error_rows,
            'imported_pos' => $result['imported_pos'],
        ]);

        return response()->json([
            'data' => [
                'id' => $result['history']->id,
                'filename' => $result['history']->filename,
                'status' => $result['history']->status,
                'total_rows' => $result['history']->total_rows,
                'success_rows' => $result['history']->success_rows,
                'error_rows' => $result['history']->error_rows,
                'imported_pos' => $result['imported_pos'],
                'errors' => array_slice($result['errors'], 0, 50),
            ],
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $query = $this->baseQuery()->visibleTo($user)->withCount('items');

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->integer('project_id'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->where('po_number', 'like', $term)
                    ->orWhere('purchase_order_number', 'like', $term)
                    ->orWhere('tender_no', 'like', $term)
                    ->orWhere('tender_description', 'like', $term)
                    ->orWhere('customer_contact_person', 'like', $term)
                    ->orWhere('end_customer_contact_person', 'like', $term)
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhereHas('endCustomer', fn (Builder $customer) => $customer->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhereHas('project', fn (Builder $project) => $project->where('name', 'like', $term)->orWhere('code', 'like', $term));
            });
        }

        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        return CustomerPoResource::collection(
            $query->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->orders->create($this->validated($request), $user);
        $record->load($this->relations());
        $this->activity->log('created', 'customer-pos', $record->id, null, [
            'po_number' => $record->po_number,
        ]);

        return (new CustomerPoResource($record))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $customerPo): CustomerPoResource
    {
        return new CustomerPoResource($this->find($request, $customerPo));
    }

    public function update(Request $request, int $customerPo): CustomerPoResource
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->find($request, $customerPo);
        $before = $record->po_number;
        $record = $this->orders->update($record, $this->validated($request, $record->id), $user);
        $record->load($this->relations());
        $this->activity->log('updated', 'customer-pos', $record->id, ['po_number' => $before], [
            'po_number' => $record->po_number,
        ]);

        return new CustomerPoResource($record);
    }

    public function destroy(Request $request, int $customerPo): JsonResponse
    {
        $record = $this->find($request, $customerPo);
        $code = $record->po_number;
        $record->delete();
        $this->activity->log('deleted', 'customer-pos', $record->id, ['po_number' => $code], null);

        return response()->json(['message' => 'Customer PO removed. Its reference stays reserved.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $customerPoId = null): array
    {
        $request->merge([
            'purchase_order_number' => trim((string) $request->input('purchase_order_number', '')),
            'tender_no' => trim((string) $request->input('tender_no', '')) ?: null,
            'tender_description' => trim((string) $request->input('tender_description', '')) ?: null,
        ]);

        return $request->validate([
            'purchase_order_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('customer_pos', 'purchase_order_number')
                    ->whereNull('deleted_at')
                    ->ignore($customerPoId),
            ],
            'purchase_order_date' => ['required', 'date'],
            'tender_no' => ['nullable', 'string', 'max:100'],
            'tender_description' => ['nullable', 'string', 'max:2000'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'customer_contact_person' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'end_customer_id' => ['required', 'integer', Rule::exists('end_customers', 'id')->whereNull('deleted_at')],
            'end_customer_contact_person' => ['nullable', 'string', 'max:255'],
            'end_customer_email' => ['nullable', 'email', 'max:255'],
            'end_customer_phone' => ['nullable', 'string', 'max:40'],
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'items.*.subcategory_id' => ['nullable', 'integer', Rule::exists('subcategories', 'id')->whereNull('deleted_at')],
            'items.*.product_type_id' => ['required', 'integer', Rule::exists('product_types', 'id')->whereNull('deleted_at')],
            'items.*.active_passive' => ['required', 'in:active,passive'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.qty' => ['bail', 'required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['bail', 'required', 'numeric', 'min:0'],
        ], [
            ...ValidationCopy::messages(),
            'customer_id.required' => 'Select a customer.',
            'customer_id.exists' => 'Select a valid customer.',
        ], [
            ...ValidationCopy::attributes(),
            'customer_id' => 'customer',
        ]);
    }

    private function find(Request $request, int $id): CustomerPo
    {
        /** @var User $user */
        $user = $request->user();

        return $this->baseQuery()->visibleTo($user)->findOrFail($id);
    }

    /**
     * @return Builder<CustomerPo>
     */
    private function baseQuery(): Builder
    {
        return CustomerPo::query()->with($this->relations());
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'customer',
            'endCustomer',
            'project',
            'items.category',
            'items.subcategory',
            'items.productType.manufacturer',
            'items.productType.equipmentModel',
            'creator',
            'updater',
        ];
    }
}
