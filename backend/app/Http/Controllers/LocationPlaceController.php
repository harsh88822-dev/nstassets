<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\IndiaCities;
use App\Support\IndiaStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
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
            ->pluck('state');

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
            ->pluck('city');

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
}
