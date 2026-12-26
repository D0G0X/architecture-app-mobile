<?php

namespace App\Services;

use App\Support\Messages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

class BudgetImportService
{
    private const EXTENSIONS = ['xls', 'xlsm', 'xlsx', 'xlsb', 'ods', 'csv', 'tsv', 'txt', 'pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private readonly EvidenceFiles $evidence)
    {
    }

    public function read(string $path, string $filename, array $options, string $mode = 'budget'): array
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (! in_array($ext, self::EXTENSIONS, true)) {
            throw new HttpException(422, Messages::BUDGET_FILE_INVALID);
        }
        $process = new Process([PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3', '-B', '-X', 'utf8',
            base_path('imports/budget.py'), $path, $ext, $mode]);
        $process->setTimeout(80)->setInput(json_encode($options ?: (object) [], JSON_THROW_ON_ERROR));
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            throw new HttpException(422, 'La lectura demoró demasiado. Divide el documento en secciones.');
        }
        if (! $process->isSuccessful() || strlen($process->getOutput()) > 8000000) {
            throw new HttpException(422, Messages::BUDGET_FILE_INVALID);
        }
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function preview(string $projectId, string $path, string $filename, array $options): array
    {
        foreach ($options as $value) {
            abort_unless(is_string($value), 422, 'Revisa los campos de la importación.');
        }
        $preview = $this->read($path, $filename, $options);
        $preview['token'] = (string) Str::uuid();
        $objectKey = $this->evidence->stage($path);
        DB::transaction(function () use ($projectId, $objectKey, $filename, $preview): void {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->first();
            if (DB::table('budgets')->where('projectId', $projectId)->exists()) {
                throw new ConflictHttpException(Messages::BUDGET_EXISTS);
            }
            DB::table('budget_sources')->updateOrInsert(['projectId' => $projectId], [
                'token' => $preview['token'], 'filename' => basename($filename),
                'content' => null, 'objectKey' => $objectKey,
                'mapping' => json_encode($preview['mapping'], JSON_THROW_ON_ERROR), 'createdAt' => now(),
            ]);
        });
        return $preview;
    }

    public function source(string $projectId, ?string $sheet, int $offset): array
    {
        $source = DB::table('budget_sources')->where('projectId', $projectId)->whereNotNull('budgetId')->first();
        abort_unless($source, 404, 'Esta obra no tiene archivo original.');
        $bytes = $this->evidence->readBudget($source);
        if ($sheet === null) {
            return ['filename' => $source->filename, 'content' => base64_encode($bytes)];
        }
        $file = tmpfile();
        try {
            if (fwrite($file, $bytes) !== strlen($bytes)) {
                throw new \RuntimeException('No se pudo preparar el documento original.');
            }
            fflush($file);
            return $this->read(stream_get_meta_data($file)['uri'], $source->filename, compact('sheet', 'offset'), 'sheet');
        } finally {
            fclose($file);
        }
    }
}
