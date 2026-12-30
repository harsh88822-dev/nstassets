<?php

namespace App\Http\Controllers;

use App\Http\Resources\SaasSubscriptionResource;
use App\Models\SaasSubscription;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SaasSubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SaasSubscriptionController extends Controller
{
    public function __construct(
        private readonly SaasSubscriptionService $subscriptions,
        private readonly ActivityLogger $activity,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $query = $this->baseQuery()->visibleTo($user);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->where('subscription_id', 'like', $term)
                    ->orWhere('contract_number', 'like', $term)
                    ->orWhereHas('productType', fn (Builder $product) => $product->where('name', 'like', $term)->orWhere('product_number', 'like', $term))
                    ->orWhereHas('project', fn (Builder $project) => $project->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhereHas('category', fn (Builder $category) => $category->where('name', 'like', $term))
                    ->orWhereHas('location', fn (Builder $location) => $location->where('name', 'like', $term))
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $term));
            });
        }

        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        return SaasSubscriptionResource::collection(
            $query->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->subscriptions->create($this->validated($request), $user);
        $record->load($this->relations());
        $this->activity->log('created', 'saas', $record->id, null, [
            'subscription_id' => $record->subscription_id,
        ]);

        return (new SaasSubscriptionResource($record))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $subscription): SaasSubscriptionResource
    {
        return new SaasSubscriptionResource($this->find($request, $subscription));
    }

    public function update(Request $request, int $subscription): SaasSubscriptionResource
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->find($request, $subscription);
        $before = $record->subscription_id;
        $record = $this->subscriptions->update($record, $this->validated($request), $user);
        $record->load($this->relations());
        $this->activity->log('updated', 'saas', $record->id, ['subscription_id' => $before], [
            'subscription_id' => $record->subscription_id,
        ]);

        return new SaasSubscriptionResource($record);
    }

    public function destroy(Request $request, int $subscription): JsonResponse
    {
        $record = $this->find($request, $subscription);
        $code = $record->subscription_id;
        $record->delete();
        $this->activity->log('deleted', 'saas', $record->id, ['subscription_id' => $code], null);

        return response()->json(['message' => 'SAAS subscription removed. Its subscription ID stays reserved.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'product_type_id' => ['required', 'integer', 'exists:product_types,id'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'customer_id' => ['nullable', 'integer', 'exists:end_customers,id'],
            'contract_number' => ['nullable', 'string', 'max:255'],
            'license_start_date' => ['nullable', 'date'],
            'license_end_date' => array_values(array_filter([
                'nullable',
                'date',
                $request->filled('license_start_date') ? 'after_or_equal:license_start_date' : null,
            ])),
            'purchase_date' => ['nullable', 'date'],
            'installation_date' => array_values(array_filter([
                'nullable',
                'date',
                $request->filled('purchase_date') ? 'after_or_equal:purchase_date' : null,
            ])),
        ], [
            ...\App\Support\ValidationCopy::messages(),
            'product_type_id.required' => 'Select a product.',
            'project_id.required' => 'Select a project.',
            'category_id.required' => 'Select a category.',
            'location_id.required' => 'Select a location.',
            'license_end_date.after_or_equal' => 'License end cannot be before the license start.',
            'installation_date.after_or_equal' => 'Installation cannot be before the purchase date.',
        ], \App\Support\ValidationCopy::attributes());
    }

    private function find(Request $request, int $id): SaasSubscription
    {
        /** @var User $user */
        $user = $request->user();

        return $this->baseQuery()->visibleTo($user)->findOrFail($id);
    }

    /**
     * @return Builder<SaasSubscription>
     */
    private function baseQuery(): Builder
    {
        return SaasSubscription::query()->with($this->relations());
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return ['productType', 'project', 'category', 'location', 'customer', 'contract', 'creator', 'updater'];
    }
}
