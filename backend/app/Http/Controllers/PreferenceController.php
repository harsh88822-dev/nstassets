<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use Illuminate\Http\JsonResponse;

class PreferenceController extends Controller
{
    public function show(): JsonResponse
    {
        $currency = Currency::query()
            ->where('status', 'active')
            ->where('is_default', true)
            ->first(['code', 'name', 'symbol']);

        return response()->json([
            'data' => [
                'currency' => [
                    'code' => $currency?->code ?? 'INR',
                    'name' => $currency?->name ?? 'Indian Rupee',
                    'symbol' => $currency?->symbol ?? '₹',
                ],
            ],
        ]);
    }
}
