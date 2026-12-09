<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->reports->catalog(),
        ]);
    }

    public function show(Request $request, string $type): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->reports->run($type, $request, $user),
        ]);
    }

    public function export(Request $request, string $type): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->reports->export($type, $request, $user);
    }
}
