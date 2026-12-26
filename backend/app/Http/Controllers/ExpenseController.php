<?php

namespace App\Http\Controllers;

use App\Models\DocumentImport;
use App\Services\DocumentImportService;
use App\Services\ExpenseService;
use App\Support\PhotoResponse;
use App\Support\ApiResponse;
use App\Support\Messages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses)
    {
    }

    public function scan(Request $request, DocumentImportService $imports, string $projectId): JsonResponse
    {
        $request->validate(['photo' => 'required|file|max:10240|mimes:jpg,jpeg,png,webp']);
        if ($request->boolean('async')) {
            $ticket = $imports->submit($request->user(), $projectId, $request->file('photo'), DocumentImport::RECEIPT);
            return ApiResponse::success($ticket, 'Comprobante en cola.', 202);
        }
        return ApiResponse::success($this->expenses->scan($request->user(), $projectId, $request->file('photo')));
    }

    public function receipt(Request $request, PhotoResponse $response, string $projectId, string $expenseId, string $receiptId): \Symfony\Component\HttpFoundation\Response
    {
        return $response->make($this->expenses->receipt($request->user(), $projectId, $expenseId, $receiptId));
    }

    public function store(Request $request, string $projectId): JsonResponse
    {
        $input = $request->validate([
            'categoryId' => ['required', 'uuid'],
            'description' => ['required', 'string', 'min:2', 'max:240'],
            'vendor' => ['nullable', 'string', 'max:180'],
            'id' => 'sometimes|uuid',
            'receiptTokens' => 'sometimes|array|list|max:6',
            'receiptTokens.*' => 'required|uuid|distinct',
            'items' => 'sometimes|array|list|min:1|max:100',
            'items.*.name' => 'required|string|max:120',
            'items.*.quantity' => 'required|numeric|min:0.001|max:1000000|decimal:0,3',
            'items.*.unitPrice' => 'required|numeric|min:0.01|max:10000000|decimal:0,2',
            'amount' => ['required_without:items', 'numeric', 'min:0.01', 'decimal:0,2'],
            'spentAt' => ['required', 'date_format:Y-m-d'],
        ], [
            'categoryId.required' => 'Selecciona una categoría para el gasto.',
            'description.required' => 'Ingresa una descripción del gasto.',
            'description.min' => 'Ingresa una descripción del gasto.',
            'description.max' => 'Ingresa una descripción del gasto.',
            'amount.required' => Messages::EXPENSE_AMOUNT_INVALID,
            'amount.numeric' => Messages::EXPENSE_AMOUNT_INVALID,
            'amount.min' => Messages::EXPENSE_AMOUNT_INVALID,
            'spentAt.date_format' => 'Usa una fecha válida para el gasto.',
        ]);

        return ApiResponse::success($this->expenses->create($request->user(), $projectId, $input), Messages::EXPENSE_CREATED, 201);
    }

    public function index(Request $request, string $projectId): JsonResponse
    {
        return ApiResponse::success($this->expenses->list($request->user(), $projectId));
    }

    public function summary(Request $request, string $projectId): JsonResponse
    {
        return ApiResponse::success($this->expenses->summary($request->user(), $projectId));
    }

    public function review(Request $request, string $projectId, string $expenseId): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ], [
            'decision.in' => Messages::EXPENSE_STATUS_INVALID,
        ]);

        return ApiResponse::success($this->expenses->review($request->user(), $projectId, $expenseId, $input), Messages::EXPENSE_REVIEWED, 201);
    }
}
