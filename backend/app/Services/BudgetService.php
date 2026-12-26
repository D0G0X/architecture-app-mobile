<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\BudgetItem;
use App\Models\Project;
use App\Models\User;
use App\Support\Messages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class BudgetService
{
    public function __construct(private readonly ProjectService $projects, private readonly BudgetImportService $importer)
    {
    }

    public function preview(User $user, string $projectId, ?string $path, ?string $originalName, int $size, array $options): array
    {
        $this->projects->findOwnedProject($user, $projectId);
        if (! $path || ! $originalName) {
            throw new HttpException(400, Messages::BUDGET_FILE_INVALID);
        }
        if ($size > 10 * 1024 * 1024) {
            throw new HttpException(413, Messages::BUDGET_FILE_TOO_LARGE);
        }

        return $this->importer->preview($projectId, $path, $originalName, $options);
    }

    public function source(User $user, string $projectId, ?string $sheet, int $offset): array
    {
        $this->projects->findOwnedProject($user, $projectId);
        return $this->importer->source($projectId, $sheet, $offset);
    }

    public function create(User $user, string $projectId, array $input): void
    {
        $project = $this->projects->findOwnedProject($user, $projectId);
        $this->validateUnits($input['categories']);

        DB::transaction(function () use ($project, $input): void {
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (Budget::query()->where('projectId', $project->id)->exists()) {
                throw new ConflictHttpException(Messages::BUDGET_EXISTS);
            }
            $id = $this->saveBudget($project, $input['categories']);
            if (isset($input['token'])) {
                $saved = DB::table('budget_sources')->where('projectId', $project->id)
                    ->where('token', $input['token'])->whereNull('budgetId')->update(['budgetId' => $id]);
                if (! $saved) {
                    throw new ConflictHttpException('El archivo cambió. Vuelve a revisar la importación.');
                }
            }
        });
    }

    public function delete(User $user, string $projectId): void
    {
        $project = $this->projects->findOwnedProject($user, $projectId);
        DB::transaction(function () use ($project) {
            $budget = Budget::query()->where('projectId', $project->id)->lockForUpdate()->first();
            if (! $budget) return;
            foreach (['expenses', 'progress_reports', 'project_incidents'] as $table) {
                if (DB::table($table)->where('projectId', $project->id)->exists()) {
                    throw new ConflictHttpException('No se puede eliminar un presupuesto con actividad registrada.');
                }
            }
            $assignments = DB::table('crew_assignments')->where('projectId', $project->id)->select('id');
            foreach (['crew_tasks', 'crew_payments'] as $table) {
                if (DB::table($table)->whereIn('assignmentId', $assignments)->exists()) {
                    throw new ConflictHttpException('Hay tareas o pagos vinculados al presupuesto.');
                }
            }
            $budget->delete();
        });
    }

    public function item(User $user, string $projectId, string $itemId): array
    {
        $project = $this->projects->findForUser($user, $projectId);
        $item = BudgetItem::query()
            ->with('category.budget')
            ->whereKey($itemId)
            ->whereHas('category.budget', fn ($query) => $query->where('projectId', $project->id))
            ->first();
        if (! $item) {
            throw new NotFoundHttpException('No se encontró el rubro.');
        }

        $data = ['id' => $item->id, 'code' => $item->code, 'description' => $item->description, 'unit' => $item->unit];
        if ($user->isArchitect()) {
            $data['budget'] = [
                'row' => $item->sourceRow, 'planRow' => $item->planRow,
                'unitPrice' => (float) $item->unitPrice, 'quantity' => (float) $item->quantity,
                'plan' => json_decode($item->plan ?? '[]', true), 'material' => $item->material,
            ];
        }
        return $data;
    }

    public function totals(Project $project): array
    {
        $budget = Budget::query()->with('categories.items')->where('projectId', $project->id)->first();
        $categories = $budget?->categories ?? collect();
        $total = 0.0;
        foreach ($categories as $category) {
            foreach ($category->items as $item) {
                $total += round((float) $item->quantity * (float) $item->unitPrice, 2);
            }
        }

        return ['hasBudget' => $budget !== null, 'total' => round($total, 2)];
    }

    private function saveBudget(Project $project, array $categories): string
    {
        $budget = Budget::query()->create(['id' => (string) Str::uuid(), 'projectId' => $project->id]);
        foreach ($categories as $categoryOrder => $categoryInput) {
            $category = BudgetCategory::query()->create([
                'id' => (string) Str::uuid(),
                'name' => trim($categoryInput['name']),
                'displayOrder' => $categoryOrder,
                'budgetId' => $budget->id,
            ]);
            $this->saveItems($category, $categoryInput['items']);
        }
        return $budget->id;
    }

    private function saveItems(BudgetCategory $category, array $items): void
    {
        $rows = [];
        foreach ($items as $order => $input) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'code' => trim($input['code'] ?? '') ?: null,
                'description' => trim($input['description']),
                'unit' => $this->normalizeUnit($input['unit']),
                'quantity' => round((float) $input['quantity'], 4),
                'unitPrice' => round((float) $input['unitPrice'], 4),
                'displayOrder' => $order,
                'categoryId' => $category->id,
                'sourceRow' => $input['row'] ?? null, 'planRow' => $input['planRow'] ?? null,
                'material' => $input['material'] ?? null,
                'plan' => json_encode($input['plan'] ?? [], JSON_THROW_ON_ERROR),
            ];
        }
        foreach (array_chunk($rows, 250) as $chunk) {
            BudgetItem::insert($chunk);
        }
    }

    private function validateUnits(array $categories): void
    {
        $valid = ['u', 'un', 'und', 'unidad', 'm', 'm2', 'm3', 'kg', 'g', 'lb', 'qq', 'ton', 'l', 'lt', 'gal', 'saco', 'h', 'hr', 'jornal', 'dia', 'mes', 'punto', 'viaje', 'global'];
        foreach ($categories as $category) {
            foreach ($category['items'] as $item) {
                if ((float) $item['quantity'] >= 10000000000 || (float) $item['unitPrice'] >= 10000000000) {
                    abort(422, 'La cantidad o el precio supera la capacidad de un rubro.');
                }
                if (! in_array($this->normalizeUnit($item['unit']), $valid, true)) {
                    abort(400, Messages::BUDGET_UNIT_INVALID);
                }
            }
        }
    }

    private function normalizeUnit(string $value): string
    {
        $normalized = mb_strtolower(trim($value));
        return ['m²' => 'm2', 'm³' => 'm3', 'unidad' => 'und', 'unidades' => 'und'][$normalized] ?? $normalized;
    }
}
