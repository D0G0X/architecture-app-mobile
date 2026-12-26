<?php

namespace App\Jobs;

use App\Models\DocumentImport;
use App\Models\User;
use App\Services\BudgetImportService;
use App\Services\BudgetService;
use App\Services\PrivateFiles;
use App\Services\ProjectService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ReadDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 120;
    public int $backoff = 5;
    public bool $failOnTimeout = true;

    public function __construct(private readonly string $id)
    {
        $this->onQueue('imports');
    }

    public function handle(PrivateFiles $files, ProjectService $projects, BudgetImportService $reader, BudgetService $budgets): void
    {
        $import = DocumentImport::where('state', 'pending')->find($this->id);
        if (! $import) {
            return;
        }
        if ($import->createdAt->addMinutes(DocumentImport::MAX_WAIT_MINUTES)->subSeconds($this->timeout)->isPast()) {
            $this->failed(null);
            return;
        }
        $file = tmpfile();
        try {
            $user = User::where('isActive', true)->findOrFail($import->userId);
            $projects->findForUser($user, $import->projectId);
            $this->copyToTemporaryFile($files, $import, $file);
            $path = stream_get_meta_data($file)['uri'];
            $result = $import->kind === DocumentImport::BUDGET
                ? $budgets->preview($user, $import->projectId, $path, $import->filename, filesize($path), $import->options)
                : $reader->read($path, $import->filename, [], 'receipt') + ['receiptToken' => $import->id];
            $import->update(['state' => 'ready', 'result' => $result]);
            if ($import->kind === DocumentImport::BUDGET) {
                rescue(fn () => $files->delete($import->objectKey));
            }
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() >= 500) {
                throw $error;
            }
            $import->update(['state' => 'failed', 'error' => $error->getMessage() ?: 'Documento no disponible.']);
        } finally {
            fclose($file);
        }
    }

    /** @param resource $target */
    private function copyToTemporaryFile(PrivateFiles $files, DocumentImport $import, $target): void
    {
        $stream = $files->open($import->objectKey);
        try {
            if (! stream_copy_to_stream($stream, $target) || ! fflush($target)) {
                throw new \RuntimeException('No se pudo preparar el documento.');
            }
        } finally {
            fclose($stream);
        }
    }

    public function failed(?Throwable $error): void
    {
        DocumentImport::whereKey($this->id)->where('state', 'pending')->update([
            'state' => 'failed', 'error' => 'No se pudo analizar el documento. Vuelve a intentarlo.',
        ]);
    }
}
