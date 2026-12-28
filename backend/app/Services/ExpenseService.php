<?php

namespace App\Services;

use App\Models\BudgetCategory;
use App\Models\DocumentImport;
use App\Models\Expense;
use App\Models\ExpenseReview;
use App\Models\Project;
use App\Models\User;
use App\Support\Messages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ExpenseService
{
    public function __construct(private readonly ProjectService $projects, private readonly BudgetImportService $reader, private readonly SiteNoticeService $notices)
    {
    }

    public function scan(User $user, string $projectId, \Illuminate\Http\UploadedFile $photo): array
    {
        $this->projects->findForUser($user, $projectId);
        return $this->reader->read($photo->getRealPath(), 'receipt.'.$photo->extension(), [], 'receipt');
    }

    public function receipt(User $user, string $projectId, string $expenseId, string $receiptId): DocumentImport
    {
        $this->projects->findForUser($user, $projectId);
        $receipt = DocumentImport::where('projectId', $projectId)->where('expenseId', $expenseId)
            ->where('kind', DocumentImport::RECEIPT)
            ->when(! $user->isArchitect(), fn ($query) => $query->where('userId', $user->id))
            ->find($receiptId);
        abort_unless($receipt, 404, 'Comprobante no disponible.');
        return $receipt;
    }

    private function attachReceipts(Expense $expense, array $tokens): void
    {
        if (! $expense->wasRecentlyCreated) {
            $attached = $expense->receipts()->pluck('id')->sort()->values()->all();
            if ($attached !== collect($tokens)->sort()->values()->all()) {
                throw new ConflictHttpException('Esta compra ya se envió con otros comprobantes.');
            }
            return;
        }
        if (! $tokens) {
            return;
        }
        $drafts = DocumentImport::whereIn('id', $tokens)->where('userId', $expense->createdById)
            ->where('projectId', $expense->projectId)->whereNull('expenseId')
            ->where('kind', DocumentImport::RECEIPT)->where('state', 'ready')
            ->where('createdAt', '>', now()->subDay())->orderBy('id')->lockForUpdate()->pluck('id');
        abort_if($drafts->count() !== count($tokens), 422, 'Este comprobante ya se usó o caducó. Vuelve a adjuntarlo.');
        DocumentImport::whereIn('id', $drafts)->update(['expenseId' => $expense->id, 'result' => null]);
    }

    private function purchaseTotal(array $items): float
    {
        $cents = 0;
        foreach ($items as $item) {
            $price = (int) round($item['unitPrice'] * 100);
            $units = (int) round($item['quantity'] * 1000);
            $cents += intdiv($price * $units + 500, 1000);
            abort_if($cents > 99999999999999, 422, Messages::EXPENSE_AMOUNT_INVALID);
        }
        abort_if($cents < 1, 422, Messages::EXPENSE_AMOUNT_INVALID);
        return $cents / 100;
    }

    public function create(User $user, string $projectId, array $input): array
    {
        $project = $this->projects->findForUser($user, $projectId);
        $this->validateDate($project, $input['spentAt']);
        $category = BudgetCategory::query()->whereKey($input['categoryId'])
            ->whereHas('budget', fn ($query) => $query->where('projectId', $project->id))->first();
        if (! $category) {
            throw new NotFoundHttpException('Selecciona una categoría para el gasto.');
        }
        $isArchitect = $user->isArchitect();
        $items = array_map(fn ($line) => ['name' => trim($line['name']), 'quantity' => (float) $line['quantity'],
            'unitPrice' => (float) $line['unitPrice'],
            ...isset($line['unit']) ? ['unit' => trim($line['unit'])] : [],
        ], $input['items'] ?? []);
        $amount = $items ? $this->purchaseTotal($items) : round((float) $input['amount'], 2);
        return DB::transaction(function () use ($input, $user, $project, $category, $projectId, $isArchitect, $amount, $items) {
            $expense = Expense::query()->firstOrCreate(['id' => $input['id'] ?? (string) Str::uuid()], [
                'items' => $items,
                'projectId' => $project->id,
                'budgetCategoryId' => $category->id,
                'createdById' => $user->id,
                'reviewedById' => $isArchitect ? $user->id : null,
                'description' => trim($input['description']),
                'vendor' => $input['vendor'] ?? null,
                'amount' => $amount,
                'spentAt' => $input['spentAt'],
                'status' => $isArchitect ? 'approved' : 'pending',
                'reviewObservation' => null,
                'createdAt' => now(),
                'reviewedAt' => $isArchitect ? now() : null,
            ]);

            if (! $expense->wasRecentlyCreated && ($expense->createdById !== $user->id || $expense->projectId !== $projectId
                || $expense->budgetCategoryId !== $category->id || (float) $expense->amount !== $amount
                || $expense->description !== trim($input['description']) || $expense->items != $items
                || $expense->spentAt->toDateString() !== $input['spentAt'] || $expense->vendor !== ($input['vendor'] ?? null))) {
                throw new ConflictHttpException('Esta compra ya se envió con otros datos.');
            }
            $this->attachReceipts($expense, $input['receiptTokens'] ?? []);
            if ($isArchitect) {
                $this->notices->refresh($project);
            } else {
                $this->notices->add($project, $expense->id, 'expenses', 'Compra pendiente · '.$expense->description.' · $'.$expense->amount);
            }
            return $this->serialize($expense->load(['category', 'author', 'reviewer', 'receipts:id,expenseId']));
        });
    }

    public function list(User $user, string $projectId): array
    {
        $project = $this->projects->findForUser($user, $projectId);
        $query = Expense::query()->with(['category', 'author', 'reviewer', 'receipts:id,expenseId'])->where('projectId', $project->id);
        if (! $user->isArchitect()) {
            $query->where('createdById', $user->id);
        }

        return $query->orderByDesc('spentAt')->orderByDesc('createdAt')->limit(500)->get()
            ->map(fn (Expense $expense) => $this->serialize($expense))->all();
    }

    public function summary(User $user, string $projectId): array
    {
        $project = $this->projects->findOwnedProject($user, $projectId);
        $all = Expense::query()->where('projectId', $projectId);
        $approved = (clone $all)->where('status', 'approved');
        $pending = (clone $all)->where('status', 'pending');
        $groups = (clone $approved)->join('budget_categories as c', 'c.id', '=', 'expenses.budgetCategoryId')
            ->groupBy('c.id', 'c.name')->selectRaw('c.name AS category, SUM(amount) AS amount')->get()
            ->map(fn ($row) => ['category' => $row->category, 'amount' => (float) $row->amount]);
        $recent = $approved->with(['category', 'author', 'reviewer', 'receipts:id,expenseId'])->orderByDesc('spentAt')
            ->orderByDesc('createdAt')->limit(10)->get()->map(fn ($expense) => $this->serialize($expense));
        return [
            'approvedTotal' => round($groups->sum('amount'), 2),
            'pendingCount' => $pending->count(), 'pendingTotal' => (float) $pending->sum('amount'),
            'categories' => $groups->all(), 'recent' => $recent->all(),
        ];
    }

    public function review(User $user, string $projectId, string $expenseId, array $input): array
    {
        $project = $this->projects->findOwnedProject($user, $projectId);
        if ($input['decision'] === 'rejected' && trim($input['observation'] ?? '') === '') {
            abort(400, Messages::EXPENSE_REVIEW_REASON_REQUIRED);
        }

        $expense = DB::transaction(function () use ($user, $project, $expenseId, $input): Expense {
            $current = Expense::query()->where('projectId', $project->id)->whereKey($expenseId)->lockForUpdate()->first();
            if (! $current) {
                throw new NotFoundHttpException(Messages::EXPENSE_UNAVAILABLE);
            }
            if ($current->status !== 'pending') {
                throw new ConflictHttpException(Messages::EXPENSE_STATUS_INVALID);
            }
            $current->status = $input['decision'];
            $current->reviewObservation = trim($input['observation'] ?? '') ?: null;
            $current->reviewedById = $user->id;
            $current->reviewedAt = now();
            $current->save();
            ExpenseReview::query()->create([
                'id' => (string) Str::uuid(),
                'expenseId' => $current->id,
                'reviewerId' => $user->id,
                'decision' => $current->status,
                'observation' => $current->reviewObservation,
                'createdAt' => now(),
            ]);

            return $current;
        });

        $this->notices->refresh($project);
        return $this->serialize($expense->load(['category', 'author', 'reviewer', 'receipts:id,expenseId']));
    }

    private function validateDate(Project $project, string $date): void
    {
        if ($date < $project->startDate->format('Y-m-d') || $date > now()->toDateString()) {
            abort(400, 'Usa una fecha válida para el gasto.');
        }
    }

    private function serialize(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'category' => ['id' => $expense->category->id, 'name' => $expense->category->name],
            'description' => $expense->description,
            'vendor' => $expense->vendor,
            'amount' => (float) $expense->amount,
            'items' => $expense->items ?? [],
            'receipts' => $expense->receipts->map(fn (DocumentImport $receipt) => [
                'id' => $receipt->id,
                'url' => '/projects/'.$expense->projectId.'/expenses/'.$expense->id.'/receipts/'.$receipt->id,
            ])->all(),
            'spentAt' => $expense->spentAt->format('Y-m-d'),
            'status' => $expense->status,
            'reviewObservation' => $expense->reviewObservation,
            'createdBy' => $expense->author ? ['id' => $expense->author->id, 'fullName' => $expense->author->fullName] : null,
            'reviewedBy' => $expense->reviewer ? ['id' => $expense->reviewer->id, 'fullName' => $expense->reviewer->fullName] : null,
            'createdAt' => $expense->createdAt->toISOString(),
            'reviewedAt' => $expense->reviewedAt?->toISOString(),
        ];
    }
}
