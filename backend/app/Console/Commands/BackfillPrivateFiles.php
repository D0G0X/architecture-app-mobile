<?php

namespace App\Console\Commands;

use App\Services\EvidenceFiles;
use App\Services\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BackfillPrivateFiles extends Command
{
    protected $signature = 'files:backfill {--apply : Trasladar los archivos después de verificar la copia}';

    protected $description = 'Cuenta archivos guardados en PostgreSQL. Sin --apply no modifica datos.';

    private const SOURCES = [
        'budget_sources' => ['projectId', 'content'],
        'progress_photos' => ['id', 'data'],
        'project_incident_photos' => ['id', 'data'],
    ];

    public function handle(EvidenceFiles $evidence, PrivateFiles $files): int
    {
        if ($this->option('apply') && config('filesystems.default') === 'database') {
            $this->error('Configura primero un disco privado persistente local o S3.');
            return self::FAILURE;
        }
        $blobs = DB::table('private_file_blobs')->select('objectKey');
        $this->info('Archivos privados en PostgreSQL pendientes: '.$blobs->count());
        if ($this->option('apply')) {
            $moved = 0;
            foreach ($blobs->lazyById(100, 'objectKey') as $row) {
                $moved += $files->moveBlobToDisk($row->objectKey);
            }
            $this->info('Archivos privados verificados y trasladados: '.$moved);
        }
        $this->moveLegacyRows($evidence, $files);

        return self::SUCCESS;
    }

    private function moveLegacyRows(EvidenceFiles $evidence, PrivateFiles $files): void
    {
        foreach (self::SOURCES as $table => [$id, $column]) {
            $pending = DB::table($table)->whereNull('objectKey');
            $this->info($table.' pendientes: '.$pending->count());
            if (! $this->option('apply')) {
                continue;
            }

            $moved = 0;
            foreach ($pending->select($id)->lazyById(100, $id) as $row) {
                $query = DB::table($table)->where($id, $row->$id)->whereNull('objectKey');
                $source = $query->first();
                if (! $source) {
                    continue;
                }
                if ($table === 'budget_sources') {
                    // A newer preview may have replaced the file while it was uploading.
                    $query->where('token', $source->token);
                }
                $bytes = $column === 'content' ? $evidence->readBudget($source) : $this->photoBytes($source);
                $key = $this->verifiedCopy($bytes, $evidence, $files);
                $moved += $query->update(['objectKey' => $key, $column => null]);
            }
            $this->info($table.' verificados y trasladados: '.$moved);
        }
    }

    private function photoBytes(object $source): string
    {
        $bytes = is_resource($source->data) ? stream_get_contents($source->data) : $source->data;
        if (! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('No se pudo recuperar la fotografía original.');
        }

        return $bytes;
    }

    private function verifiedCopy(string $bytes, EvidenceFiles $evidence, PrivateFiles $files): string
    {
        $file = tmpfile();
        if (! $file) {
            throw new RuntimeException('No se pudo crear el archivo temporal.');
        }
        try {
            if (fwrite($file, $bytes) !== strlen($bytes) || ! fflush($file)) {
                throw new RuntimeException('No se pudo preparar el archivo temporal.');
            }
            $key = $evidence->stage(stream_get_meta_data($file)['uri']);
            if ($bytes !== $files->read($key)) {
                throw new RuntimeException('La copia no coincide. Se conserva el archivo en PostgreSQL.');
            }

            return $key;
        } finally {
            fclose($file);
        }
    }
}
