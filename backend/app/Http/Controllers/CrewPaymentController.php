<?php

namespace App\Http\Controllers;

use App\Http\Requests\CrewPaymentRequest;
use App\Services\CrewPaymentBatch;
use App\Support\ApiResponse;
use App\Support\Messages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CrewPaymentController extends Controller
{
    public function index(Request $request, string $projectId, CrewPaymentBatch $service): JsonResponse
    {
        return ApiResponse::success($service->calendar($request->user(), $projectId));
    }

    public function store(CrewPaymentRequest $request, string $projectId, CrewPaymentBatch $service): JsonResponse
    {
        $batch = $request->validated();
        $service->save($request->user(), $projectId, $batch);

        return ApiResponse::success(['id' => $batch['id']], Messages::CREW_PAY_SAVED);
    }
}
