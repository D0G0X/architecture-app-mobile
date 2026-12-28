<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\Messages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CrewPayments
{
    private const OPEN = ['prepared', 'reported'];

    public function __construct(private readonly SiteNoticeService $notices)
    {
    }

    public function apply(User $user, Project $project, string $id, string $name, string $today, array $data): void
    {
        $row = ['assignmentId' => $id, 'name' => $name] + $data;
        $this->process($user, $project, [$row], ['date' => $today] + $data);
    }

    public function process(User $user, Project $project, array $rows, array $batch): void
    {
        $action = $batch['action'];
        $date = $batch['date'];
        abort_unless($user->isArchitect() || ($user->isResident() && $action === 'deliver'), 403, Messages::CREW_PAY_FORBIDDEN);
        if ($action !== 'cancel') {
            abort_if($date < $project->startDate->toDateString()
                || ($action !== 'prepare' && $date > now('America/Guayaquil')->toDateString()), 422, Messages::CREW_PAY_DATE);
        }
        if (in_array($action, ['prepare', 'pay'], true)) {
            $this->prepare($project, $rows, $batch['categoryId'], $date);
            if ($action === 'prepare') return;
            foreach ($rows as $i => $row) $rows[$i]['paymentId'] = $row['id'];
        }

        $payments = $this->resolve($rows, $action, $date);
        match ($action) {
            'deliver' => $this->deliver($user, $project, $payments, $batch),
            'cancel' => DB::table('crew_payments')->whereIn('id', $payments->pluck('id'))->update(['status' => 'cancelled']),
            'pay', 'confirm' => $this->confirm($user, $project, $payments, $date),
            default => abort(422, Messages::CREW_PAY_INVALID),
        };
    }

    private function prepare(Project $project, array $rows, string $categoryId, string $date): void
    {
        $category = DB::table('budget_categories as c')->join('budgets as b', 'b.id', '=', 'c.budgetId')
            ->where('b.projectId', $project->id)->where('c.id', $categoryId)->exists();
        abort_unless($category, 422, Messages::CREW_PAY_CATEGORY);

        $ids = array_column($rows, 'assignmentId');
        $open = DB::table('crew_payments')->whereIn('assignmentId', $ids)->whereIn('status', self::OPEN)->exists();
        abort_if($open, 409, Messages::CREW_PAY_PENDING);
        $this->rejectDuplicates(array_fill_keys($ids, $date));

        $payments = array_map(fn ($row) => [
            'id' => $row['id'], 'assignmentId' => $row['assignmentId'], 'categoryId' => $categoryId,
            'amount' => $row['amount'], 'createdAt' => now(), 'scheduledOn' => $date,
        ], $rows);
        $count = DB::table('crew_payments')->insertOrIgnore($payments);
        abort_if($count !== count($rows), 409, Messages::CREW_PAY_CONFLICT);
    }

    private function resolve(array $rows, string $action, string $date): Collection
    {
        $people = collect($rows)->keyBy('assignmentId');
        $payments = DB::table('crew_payments')->whereIn('assignmentId', $people->keys())
            ->whereIn('id', array_column($rows, 'paymentId'))->whereIn('status', self::OPEN)
            ->orderBy('id')->lockForUpdate()->get();
        abort_if($payments->count() !== count($rows), 409, Messages::CREW_PAY_UNAVAILABLE);

        $dates = [];
        foreach ($payments as $payment) {
            $person = $people[$payment->assignmentId];
            abort_if($payment->id !== strtolower($person['paymentId']), 409, Messages::CREW_PAY_UNAVAILABLE);
            $payment->name = $person['name'];
            if ($action === 'cancel') continue;
            abort_if($action === 'deliver' && $payment->status !== 'prepared', 409, Messages::CREW_PAY_UNAVAILABLE);
            abort_if($date < ($payment->deliveredOn ?? $payment->scheduledOn), 422, Messages::CREW_PAY_EARLY);
            $dates[$payment->assignmentId] = $payment->deliveredOn ?? $date;
        }
        if ($action !== 'pay' && $dates) $this->rejectDuplicates($dates);

        return $payments;
    }

    private function rejectDuplicates(array $dates): void
    {
        $paid = DB::table('crew_payments')->whereIn('assignmentId', array_keys($dates))->where('status', 'confirmed')
            ->whereIn('deliveredOn', array_unique($dates))->get(['assignmentId', 'deliveredOn']);
        abort_if($paid->contains(fn ($row) => $dates[$row->assignmentId] === $row->deliveredOn), 409, Messages::CREW_PAY_DUPLICATE);
    }

    private function deliver(User $user, Project $project, Collection $payments, array $batch): void
    {
        DB::table('crew_payments')->whereIn('id', $payments->pluck('id'))->update([
            'status' => 'reported', 'deliveredBy' => $user->id, 'deliveredOn' => $batch['date'],
        ]);
        $message = $payments->count() === 1
            ? sprintf(Messages::CREW_PAY_DELIVERY, $payments->first()->name)
            : sprintf(Messages::CREW_PAY_DELIVERIES, $payments->count());
        $this->notices->add($project, 'delivery-'.$batch['id'], 'crew', $message);
    }

    private function confirm(User $user, Project $project, Collection $payments, string $date): void
    {
        $expenses = [];
        $confirmed = [];
        foreach ($payments as $payment) {
            $payment->expenseId = (string) Str::uuid();
            $payment->status = 'confirmed';
            $payment->deliveredOn ??= $date;
            $payment->deliveredBy ??= $user->id;
            $expenses[] = [
                'id' => $payment->expenseId, 'projectId' => $project->id,
                'budgetCategoryId' => $payment->categoryId, 'createdById' => $user->id, 'reviewedById' => $user->id,
                'description' => sprintf(Messages::CREW_PAY_WAGES, $payment->name), 'amount' => $payment->amount,
                'spentAt' => $payment->deliveredOn, 'status' => 'approved', 'createdAt' => now(), 'reviewedAt' => now(),
            ];
            unset($payment->name);
            $confirmed[] = (array) $payment;
        }

        DB::table('expenses')->insert($expenses);
        DB::table('crew_payments')->upsert($confirmed, ['id'], ['expenseId', 'status', 'deliveredOn', 'deliveredBy']);
        $this->notices->refresh($project);
    }
}
