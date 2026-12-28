<?php

namespace App\Http\Controllers;

use App\Models\DocumentImport;
use App\Services\DocumentImportService;
use App\Services\ExpenseService;
use App\Services\MaterialPriceService;
use App\Support\PhotoResponse;
use App\Support\ApiResponse;
use App\Support\Messages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses)
    {
    }

    public function scan(Request $request, DocumentImportService $imports, string $projectId): JsonResponse
    {
        $request->validate([
            'photo' => 'required|file|max:10240|mimes:jpg,jpeg,png,webp',
            'options' => 'nullable|json|max:100',
        ], ['options.*' => 'Revisa las opciones de la fotografía.']);
        if ($request->boolean('async')) {
            $options = json_decode($request->input('options') ?? '{}', true);
            abort_unless($options === [] || $options === ['mode' => 'photo'], 422, 'Opción de fotografía inválida.');
            $ticket = $imports->submit($request->user(), $projectId, $request->file('photo'), DocumentImport::RECEIPT, $options);
            return ApiResponse::success($ticket, $options ? 'Foto guardada.' : 'Comprobante en cola.', 202);
        }
        return ApiResponse::success($this->expenses->scan($request->user(), $projectId, $request->file('photo')));
    }

    public function receipt(Request $request, PhotoResponse $response, string $projectId, string $expenseId, string $receiptId): \Symfony\Component\HttpFoundation\Response
    {
        return $response->make($this->expenses->receipt($request->user(), $projectId, $expenseId, $receiptId));
    }

    public function prices(Request $request, string $projectId, MaterialPriceService $prices): JsonResponse
    {
        $input = $request->validate([
            'name' => 'required|string|max:120',
            'unit' => 'required|string|max:40',
        ], [
            'name.*' => 'Ingresa el material con un máximo de 120 caracteres.',
            'unit.*' => 'Ingresa la unidad con un máximo de 40 caracteres.',
        ]);

        return ApiResponse::success($prices->compare($request->user(), $projectId, $input['name'], $input['unit']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $projectId): JsonResponse
    {
        $input = $request->validate([
            'categoryId' => ['required', 'uuid'],
            'description' => ['required', 'string', 'min:2', 'max:240'],
            'vendor' => [Rule::requiredIf(fn () => collect($request->input('items.*.unit'))
                ->contains(fn ($unit) => filled($unit))), 'nullable', 'string', 'max:180'],
            'id' => 'sometimes|uuid',
            'receiptTokens' => 'sometimes|array|list|max:6',
            'receiptTokens.*' => 'required|uuid|distinct',
            'items' => 'sometimes|array|list|min:1|max:100',
            'items.*.name' => 'required|string|max:120',
            'items.*.unit' => 'nullable|string|max:40',
            'items.*.quantity' => 'required|numeric|min:0.001|max:1000000|decimal:0,3',
            'items.*.unitPrice' => 'required|numeric|min:0.01|max:10000000|decimal:0,2',
            'amount' => ['required_without:items', 'numeric', 'min:0.01', 'decimal:0,2'],
            'spentAt' => ['required', 'date_format:Y-m-d'],
        ], [
            'categoryId.required' => 'Selecciona una categoría para el gasto.',
            'vendor.required' => 'Indica el local o proveedor de la compra.',
            'vendor.max' => 'El nombre del local admite hasta 180 caracteres.',
            'items.*.unit.*' => 'Ingresa una unidad de hasta 40 caracteres.',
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
