<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PrivateFiles
{
    public function put(string $key, string $path): void
    {
        $stream = fopen($path, 'rb');
        if (! is_resource($stream)) {
            throw new RuntimeException('No se pudo abrir el archivo temporal.');
        }
        try {
            if (config('filesystems.default') === 'database') {
                DB::table('private_file_blobs')->insert(['objectKey' => $key, 'data' => $stream]);
                return;
            }
            if (! $this->disk()->put($key, $stream)) {
                throw new RuntimeException('No se pudo guardar el archivo privado.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function read(string $key): string
    {
        $stream = $this->open($key);
        try {
            $content = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
        if (! is_string($content)) {
            throw new RuntimeException('No se pudo leer el archivo privado.');
        }

        return $content;
    }

    /** @return resource */
    public function open(string $key)
    {
        // Previously stored files remain readable throughout an incremental move to S3.
        $stream = DB::table('private_file_blobs')->where('objectKey', $key)->value('data')
            ?? $this->disk()->readStream($key);
        if (! is_resource($stream)) {
            throw new RuntimeException('No se pudo abrir el archivo privado.');
        }

        return $stream;
    }

    public function delete(string $key): void
    {
        $local = DB::table('private_file_blobs')->where('objectKey', $key)->delete();
        if ($local || config('filesystems.default') === 'database') {
            return;
        }
        if (! $this->disk()->delete($key)) {
            throw new RuntimeException('No se pudo eliminar el archivo privado.');
        }
    }

    public function moveBlobToDisk(string $key): int
    {
        return DB::transaction(function () use ($key): int {
            $query = DB::table('private_file_blobs')->where('objectKey', $key);
            $row = $query->lockForUpdate()->first();
            if (! $row) {
                return 0;
            }

            $bytes = stream_get_contents($row->data);
            $disk = $this->disk();
            if ($bytes === false || ! $disk->put($key, $bytes) || $disk->get($key) !== $bytes) {
                throw new RuntimeException('No se pudo verificar la copia. Se conserva el archivo en PostgreSQL.');
            }

            return $query->delete();
        });
    }

    private function disk(): Filesystem
    {
        $disk = config('filesystems.default');
        if (! in_array($disk, ['local', 's3'], true)) {
            throw new RuntimeException('Elige un disco privado para los archivos de obra.');
        }

        return Storage::disk($disk);
    }
}
