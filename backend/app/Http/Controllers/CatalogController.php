<?php

namespace App\Http\Controllers;

use App\Catalog\CatalogRegistry;
use App\Http\Resources\CatalogResource;
use App\Models\Currency;
use App\Models\CurrencyHistory;
use App\Services\ActivityLogger;
use App\Support\ReferenceGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $definition = $this->definition($request);
        $query = $this->query($definition);
        $this->applyFilters($query, $request, $definition);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function (Builder $inner) use ($term, $definition) {
                foreach ($definition['search'] as $column) {
                    if (str_contains($column, '.')) {
                        [$relation, $field] = explode('.', $column, 2);
                        $inner->orWhereHas($relation, fn (Builder $related) => $related->where($field, 'like', $term));

                        continue;
                    }

                    $inner->orWhere($column, 'like', $term);
                }
            });
        }

        if ($request->boolean('dropdown')) {
            $this->applyActive($query, $definition);
            $order = $definition['defaultSort'] ?? 'name';
            $records = $query->orderBy($order)->limit(300)->get();

            return CatalogResource::collection($records);
        }

        if ($request->filled('status') && ($definition['activeColumn'] ?? 'status') === 'status') {
            $query->where('status', $request->string('status')->toString());
        }

        $sortable = $definition['sortable'] ?? ['name', 'created_at'];
        $sort = in_array($request->input('sort'), $sortable, true)
            ? $request->string('sort')->toString()
            : ($definition['defaultSort'] ?? 'name');
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        return CatalogResource::collection(
            $query->orderBy($sort, $direction)->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $definition = $this->definition($request);
        $data = $this->validated($request, $definition, null);

        $actorId = $request->user()?->id;

        try {
            $record = DB::transaction(function () use ($definition, $data, $actorId) {
                if (isset($definition['creating'])) {
                    $data = $definition['creating']($data);
                }

                /** @var Model $record */
                $record = new $definition['model'];
                $record->fill(collect($data)->only($record->getFillable())->all());
                if (\Illuminate\Support\Facades\Schema::hasColumn($record->getTable(), 'created_by')) {
                    $record->setAttribute('created_by', $actorId);
                    $record->setAttribute('updated_by', $actorId);
                }
                $record->save();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'record' => 'This record could not be saved because a matching value is already in use.',
            ]);
        }

        $record->load(array_values(array_unique([...$definition['with'], 'creator', 'updater'])));
        $created = $record->catalogArray();
        $this->activity->log('created', $definition['permission'], $record->id, null, $created);

        if ($record instanceof Currency) {
            CurrencyHistory::query()->create([
                'currency_id' => $record->id,
                'changed_by' => $actorId,
                'old_values' => null,
                'new_values' => self::currencySnapshot($created),
            ]);
        }

        return (new CatalogResource($record))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): CatalogResource
    {
        return new CatalogResource($this->find($request, $id));
    }

    public function update(Request $request, int $id): CatalogResource
    {
        $definition = $this->definition($request);
        $record = $this->find($request, $id);
        $data = $this->validated($request, $definition, $record);

        if (isset($definition['updating'])) {
            $data = $definition['updating']($data, $record);
        }

        $before = $record->catalogArray();
        $record->fill(collect($data)->only($record->getFillable())->all());
        if (\Illuminate\Support\Facades\Schema::hasColumn($record->getTable(), 'updated_by')) {
            $record->setAttribute('updated_by', $request->user()?->id);
        }
        $record->save();
        $record->load(array_values(array_unique([...$definition['with'], 'creator', 'updater'])));
        $after = $record->catalogArray();
        $this->activity->log('updated', $definition['permission'], $record->id, $before, $after);

        if ($record instanceof Currency) {
            $oldSnapshot = self::currencySnapshot($before);
            $newSnapshot = self::currencySnapshot($after);
            if ($oldSnapshot !== $newSnapshot) {
                CurrencyHistory::query()->create([
                    'currency_id' => $record->id,
                    'changed_by' => $request->user()?->id,
                    'old_values' => $oldSnapshot,
                    'new_values' => $newSnapshot,
                ]);
            }
        }

        return new CatalogResource($record);
    }

    public function currencyHistory(int $id): JsonResponse
    {
        Currency::query()->findOrFail($id);

        return response()->json([
            'data' => CurrencyHistory::query()
                ->with('changer')
                ->where('currency_id', $id)
                ->latest('id')
                ->get()
                ->map(fn (CurrencyHistory $row) => [
                    'id' => $row->id,
                    'old_values' => $row->old_values,
                    'new_values' => $row->new_values,
                    'changed_by' => $row->changer?->name,
                    'changed_at' => $row->created_at?->toDateTimeString(),
                ])
                ->values(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function currencySnapshot(array $values): array
    {
        return [
            'code' => $values['code'] ?? null,
            'name' => $values['name'] ?? null,
            'symbol' => $values['symbol'] ?? null,
            'is_default' => (bool) ($values['is_default'] ?? false),
            'status' => $values['status'] ?? null,
        ];
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $definition = $this->definition($request);
        $record = $this->find($request, $id);

        if (isset($definition['deleting'])) {
            $definition['deleting']($record);
        }

        $counts = [];
        foreach ($definition['references'] as $label => $counter) {
            $counts[$label] = $counter($record);
        }
        ReferenceGuard::assertNone($counts);

        $before = $record->catalogArray();
        $record->delete();
        $this->activity->log('deleted', $definition['permission'], $record->id, $before, null);

        return response()->json(['message' => 'Record deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(Request $request): array
    {
        return CatalogRegistry::get((string) $request->route('catalog'));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function query(array $definition): Builder
    {
        return $definition['model']::query()->with(array_values(array_unique([...$definition['with'], 'creator', 'updater'])));
    }

    private function find(Request $request, int $id): Model
    {
        $definition = $this->definition($request);

        return $this->query($definition)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function applyFilters(Builder $query, Request $request, array $definition): void
    {
        foreach ($definition['filters'] as $key => $kind) {
            if (! $request->filled($key)) {
                continue;
            }

            $value = $kind === 'int'
                ? $request->integer($key)
                : $request->string($key)->toString();
            $query->where($key, $value);
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function applyActive(Builder $query, array $definition): void
    {
        $column = $definition['activeColumn'] ?? 'status';
        $query->where($column, $column === 'is_active' ? true : 'active');
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $definition, ?Model $record): array
    {
        $rules = $definition['rules']($request, $record);
        $attributes = \App\Support\ValidationCopy::attributes();
        $messages = \App\Support\ValidationCopy::messages();
        if ((string) $request->route('catalog') === 'contracts') {
            $attributes['customer_id'] = 'customer';
            $messages['customer_id.required'] = 'Select a customer.';
        }
        $data = $request->validate(
            $rules,
            $messages,
            $attributes,
        );

        if (isset($definition['prepare'])) {
            $data = $definition['prepare']($data, $record);
        }

        return $data;
    }
}
