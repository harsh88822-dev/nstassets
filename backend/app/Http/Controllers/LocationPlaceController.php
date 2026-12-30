<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Distributor;
use App\Models\EndCustomer;
use App\Models\Location;
use App\Support\IndiaCities;
use App\Support\IndiaStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user?->hasPermission('locations', 'view') && ! $user?->hasPermission('customers', 'view') && ! $user?->hasPermission('end-customers', 'view') && ! $user?->hasPermission('distributors', 'view')) {
            abort(403, 'You do not have permission to perform this action.');
        }

        $data = $request->validate([
            'kind' => ['required', 'in:state,city'],
            'state' => ['required_if:kind,city', 'nullable', 'string', 'max:255'],
        ]);

        $names = $data['kind'] === 'state'
            ? $this->states()
            : $this->cities(trim((string) $data['state']));

        return response()->json([
            'data' => $names->map(fn (string $name) => ['id' => $name, 'name' => $name])->values(),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function states()
    {
        $used = Location::query()
            ->whereNotNull('state')
            ->where('state', '!=', '')
            ->distinct()
            ->orderBy('state')
            ->pluck('state')
            ->merge($this->partyValues(Customer::class, 'billing_state'))
            ->merge($this->partyValues(Customer::class, 'shipping_state'))
            ->merge($this->partyValues(EndCustomer::class, 'billing_state'))
            ->merge($this->partyValues(EndCustomer::class, 'shipping_state'))
            ->merge($this->partyValues(Distributor::class, 'billing_state'));

        $names = collect(IndiaStates::all());

        foreach ($used as $state) {
            $state = trim((string) $state);
            if ($state === '') {
                continue;
            }
            $exists = $names->contains(fn (string $known) => strcasecmp($known, $state) === 0);
            if (! $exists) {
                $names->push($state);
            }
        }

        return $names->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function cities(string $state)
    {
        $names = collect(IndiaCities::forState($state));
        $used = Location::query()
            ->where('state', $state)
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city')
            ->merge($this->partyCities(Customer::class, 'billing_state', 'billing_city', $state))
            ->merge($this->partyCities(Customer::class, 'shipping_state', 'shipping_city', $state))
            ->merge($this->partyCities(EndCustomer::class, 'billing_state', 'billing_city', $state))
            ->merge($this->partyCities(EndCustomer::class, 'shipping_state', 'shipping_city', $state))
            ->merge($this->partyCities(Distributor::class, 'billing_state', 'billing_city', $state));

        foreach ($used as $city) {
            $city = trim((string) $city);
            if ($city === '') {
                continue;
            }
            $exists = $names->contains(fn (string $known) => strcasecmp($known, $city) === 0);
            if (! $exists) {
                $names->push($city);
            }
        }

        return $names->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * @param  class-string<Customer|Distributor|EndCustomer>  $model
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function partyValues(string $model, string $column)
    {
        return $model::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->pluck($column);
    }

    /**
     * @param  class-string<Customer|Distributor|EndCustomer>  $model
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function partyCities(string $model, string $stateColumn, string $cityColumn, string $state)
    {
        return $model::query()
            ->where($stateColumn, $state)
            ->whereNotNull($cityColumn)
            ->where($cityColumn, '!=', '')
            ->distinct()
            ->pluck($cityColumn);
    }
}
