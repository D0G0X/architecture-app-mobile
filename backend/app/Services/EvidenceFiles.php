<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EvidenceFiles
{
    public function __construct(private readonly PrivateFiles $files)
    {
    }

    public function stage(string $path): string
    {
        // Reserve before upload so a crash or a rolled-back transaction leaves a trace for files:prune.
        $key = 'evidence/'.Str::uuid();
        DB::table('private_evidence')->insert(['objectKey' => $key, 'createdAt' => now()]);
        $this->files->put($key, $path);

        return $key;
    }

    public function stagePhotos(array $photos): array
    {
        return array_map(fn (UploadedFile $photo) => [
            'id' => (string) Str::uuid(),
            'mimeType' => $photo->getMimeType(),
            'objectKey' => $this->stage($photo->getRealPath()),
        ], array_values($photos));
    }

    public function readBudget(object $source): string
    {
        if ($source->objectKey !== null) {
            return $this->files->read($source->objectKey);
        }

        $bytes = base64_decode($source->content, true);
        if ($bytes === false) {
            throw new \RuntimeException('No se pudo recuperar el documento original.');
        }

        return $bytes;
    }
}
