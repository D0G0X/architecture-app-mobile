<?php

namespace App\Http\Controllers;

use App\Services\CrewDirectory;
use App\Services\CrewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrewController extends Controller
{
    public function index(Request $request, CrewDirectory $directory): JsonResponse
    {
        $data = $request->validate(['projectId' => 'sometimes|uuid']);
        return ApiResponse::success($directory->members($request->user(), $data['projectId'] ?? null));
    }

    public function show(Request $request, CrewDirectory $directory, string $memberId): JsonResponse
    {
        return ApiResponse::success($directory->detail($request->user(), $memberId));
    }

    public function store(Request $request, CrewService $service): JsonResponse
    {
        $action = $request->input('action');
        $architect = $request->user()->isArchitect();
        abort_unless($architect || in_array($action, ['request', 'deliver', 'entry'], true), 403, 'Acción reservada al arquitecto.');
        $rules = ['id' => 'required|uuid', 'action' => 'required|string'];
        if ($action !== 'member') $rules += ['memberId' => 'required|uuid', 'projectId' => 'required|uuid'];
        $data = $request->validate($rules + $this->rules($action), [
            'required' => 'Completa los campos obligatorios.',
            'endsOn.after_or_equal' => 'La fecha de fin debe ser igual o posterior al inicio.',
            'decimal' => 'Revisa los decimales de la cantidad.',
            'amount.min' => 'El pago debe ser mayor que cero.',
            'target.min' => 'La meta debe ser mayor que cero.',
        ]);
        $service->apply($request->user(), $data);
        return ApiResponse::success(['id' => $data['id']], 'Registro guardado.');
    }

    private function rules(mixed $action): array
    {
        return match ($action) {
            'member' => ['name' => 'required|string|max:100', 'trade' => 'required|string|max:80', 'projectId' => 'sometimes|uuid'],
            'assign' => [],
            'task' => ['itemId' => 'required|uuid', 'label' => 'required|string|max:160',
                'target' => 'required|numeric|decimal:0,4|min:0.0001|max:9999999999', 'dueOn' => 'required|date_format:Y-m-d'],
            'entry' => ['taskId' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,4|min:0|max:9999999999',
                'note' => 'nullable|string|max:360'],
            'request' => ['kind' => 'required|in:leave,suspend,dismiss', 'reason' => 'required|string|max:360',
                'startsOn' => 'required|date_format:Y-m-d', 'endsOn' => 'exclude_if:kind,dismiss|required|date_format:Y-m-d|after_or_equal:startsOn'],
            'review' => ['requestId' => 'required|uuid', 'decision' => 'required|in:approved,rejected'],
            'prepare' => ['categoryId' => 'required|uuid', 'amount' => 'required|numeric|decimal:0,2|min:0.01|max:999999999999'],
            'deliver', 'confirm', 'cancel' => ['paymentId' => 'required|uuid'],
            default => abort(422, 'Operación de personal inválida.'),
        };
    }
}
