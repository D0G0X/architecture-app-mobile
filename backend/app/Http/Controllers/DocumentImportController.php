<?php

namespace App\Http\Controllers;

use App\Services\DocumentImportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DocumentImportController extends Controller
{
    public function show(Request $request, DocumentImportService $imports, string $projectId, string $importId): JsonResponse
    {
        return ApiResponse::success($imports->status($request->user(), $projectId, $importId))
            ->header('Cache-Control', 'private, no-store');
    }
}
