<?php

namespace App\Services;

use App\Jobs\ReadDocument;
use App\Models\DocumentImport;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class DocumentImportService
{
    public function __construct(private ProjectService $projects, private PrivateFiles $files)
    {
    }

    public function submit(User $user, string $projectId, UploadedFile $file, string $kind, array $options = []): array
    {
        $this->projects->findForUser($user, $projectId);
        abort_if(mb_strlen($file->getClientOriginalName()) > 255, 422, 'Acorta el nombre del archivo.');
        $budget = $kind === DocumentImport::BUDGET;
        abort_if($budget && ! $user->isArchitect(), 404);
        $import = DB::transaction(function () use ($projectId, $user, $file, $kind, $options, $budget) {
            if ($budget) {
                $this->checkBudgetSlot($projectId);
            }
            return DocumentImport::create([
                'id' => (string) Str::uuid(), 'projectId' => $projectId, 'userId' => $user->id,
                'kind' => $kind, 'options' => $options, 'createdAt' => now(),
                'filename' => $budget ? $file->getClientOriginalName() : 'receipt.'.$file->extension(),
                'mimeType' => $file->getMimeType() ?: 'application/octet-stream',
            ]);
        });
        try {
            $this->files->put($import->objectKey, $file->getRealPath());
            if ($kind === DocumentImport::RECEIPT && ($options['mode'] ?? null) === 'photo') {
                $import->update(['state' => 'ready', 'result' => ['items' => [], 'receiptToken' => $import->id]]);
            } else {
                Bus::dispatch(new ReadDocument($import->id));
            }
        } catch (Throwable $error) {
            DocumentImport::whereKey($import->id)->where('state', 'pending')->update(['state' => 'failed']);
            report($error);
            abort(503, 'No se pudo iniciar la lectura. Intenta de nuevo.');
        }
        return ['id' => $import->id];
    }

    private function checkBudgetSlot(string $projectId): void
    {
        // Each project has a single draft. An older worker must not overwrite a newer preview.
        Project::whereKey($projectId)->lockForUpdate()->firstOrFail();
        $pending = DocumentImport::where('projectId', $projectId)->where('kind', DocumentImport::BUDGET)
            ->where('state', 'pending')->where('createdAt', '>', now()->subMinutes(DocumentImport::MAX_WAIT_MINUTES))
            ->exists();
        abort_if($pending, 409, 'Ya se está analizando un presupuesto para esta obra.');
    }

    public function status(User $user, string $projectId, string $id): array
    {
        $this->projects->findForUser($user, $projectId);
        $import = DocumentImport::where('projectId', $projectId)->where('userId', $user->id)
            ->whereNull('expenseId')->where('createdAt', '>', now()->subDay())->find($id);
        abort_unless($import, 404, 'Importación no disponible.');
        abort_if($import->kind === DocumentImport::BUDGET && ! $user->isArchitect(), 404);
        if ($import->state === 'pending' && $import->createdAt->addMinutes(DocumentImport::MAX_WAIT_MINUTES)->isPast()) {
            return ['state' => 'failed', 'error' => 'La lectura caducó. Vuelve a cargar el archivo.'];
        }
        return $import->only(['state', 'result', 'error']);
    }

    public function prune(): void
    {
        $expired = DocumentImport::whereNull('expenseId')->where('createdAt', '<=', now()->subDay());
        foreach ($expired->select(['id'])->lazyById(100) as $import) {
            // Expired scans cannot be claimed. Lock against a purchase submitted at the cutoff.
            DB::transaction(function () use ($import): void {
                $draft = DocumentImport::whereNull('expenseId')->lockForUpdate()->find($import->id, ['id']);
                if ($draft) {
                    $this->files->delete($draft->objectKey);
                    $draft->delete();
                }
            });
        }
    }
}
