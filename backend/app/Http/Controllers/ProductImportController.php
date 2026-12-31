<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ProductImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function __construct(
        private readonly ProductImportService $imports,
        private readonly ActivityLogger $activity,
    ) {}

    public function template(): StreamedResponse
    {
        return $this->imports->template();
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ], [
            'file.required' => 'Choose a CSV file to import.',
            'file.mimes' => 'Upload a CSV file.',
            'file.max' => 'The CSV may not be larger than 5 MB.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $result = $this->imports->import($validated['file'], $user);

        $this->activity->log('imported', 'products', $result['history']->id, null, [
            'filename' => $result['history']->filename,
            'success_rows' => $result['history']->success_rows,
            'error_rows' => $result['history']->error_rows,
        ]);

        return response()->json([
            'data' => [
                'id' => $result['history']->id,
                'filename' => $result['history']->filename,
                'status' => $result['history']->status,
                'total_rows' => $result['history']->total_rows,
                'success_rows' => $result['history']->success_rows,
                'error_rows' => $result['history']->error_rows,
                'errors' => array_slice($result['errors'], 0, 50),
            ],
        ]);
    }
}
