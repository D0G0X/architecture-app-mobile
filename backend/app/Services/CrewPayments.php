<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CrewPayments
{
    public function __construct(private ExpenseService $expenses, private SiteNoticeService $notices)
    {
    }

    public function apply(User $user, Project $project, string $id, string $name, string $today, array $data): void
    {
        $action = $data['action'];
        abort_unless($action === 'deliver' || $user->isArchitect(), 403);
        if ($action === 'prepare') {
            abort_if($today < $project->startDate->toDateString(), 422, 'Espera al inicio de la obra para preparar el pago.');
            $this->prepare($project, $id, $data);
            return;
        }
        $query = DB::table('crew_payments')->where('assignmentId', $id)->where('id', $data['paymentId']);
        $payment = $query->lockForUpdate()->first();
        abort_unless($payment && in_array($payment->status, ['prepared', 'reported'], true), 409, 'El pago ya se resolvió o no está disponible.');
        if ($action === 'deliver') {
            abort_unless($payment->status === 'prepared', 409, 'Entrega ya informada.');
            $query->update(['status' => 'reported', 'deliveredBy' => $user->id, 'deliveredOn' => $today]);
            $this->notices->add($project, 'delivery-'.$payment->id, 'crew', 'Entrega de pago por confirmar · '.$name);
        } elseif ($action === 'cancel') {
            $query->update(['status' => 'cancelled']);
        } elseif ($action === 'confirm') {
            $this->confirm($user, $project, $payment, $name, $today);
        }
    }

    private function prepare(Project $project, string $id, array $data): void
    {
        $category = DB::table('budget_categories as c')->join('budgets as b', 'b.id', '=', 'c.budgetId')
            ->where('b.projectId', $project->id)->where('c.id', $data['categoryId'])->first();
        abort_unless($category, 422, 'Selecciona una categoría de esta obra.');
        $open = DB::table('crew_payments')->where('assignmentId', $id)->whereIn('status', ['prepared', 'reported'])->exists();
        abort_if($open, 409, 'Resuelve primero el pago pendiente de esta persona.');
        abort_unless(DB::table('crew_payments')->insertOrIgnore(['id' => $data['id'], 'assignmentId' => $id,
            'amount' => $data['amount'], 'categoryId' => $data['categoryId'], 'createdAt' => now()]), 409, 'Pago ya registrado.');
    }

    private function confirm(User $user, Project $project, object $payment, string $name, string $today): void
    {
        $date = $payment->deliveredOn ?? $today;
        $expense = $this->expenses->create($user, $project->id, [
            'description' => 'Mano de obra · '.$name, 'categoryId' => $payment->categoryId,
            'amount' => $payment->amount, 'spentAt' => $date,
        ]);
        DB::table('crew_payments')->where('id', $payment->id)->update([
            'expenseId' => $expense['id'], 'status' => 'confirmed',
            'deliveredOn' => $date, 'deliveredBy' => $payment->deliveredBy ?? $user->id,
        ]);
    }
}
