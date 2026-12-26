<?php

namespace App\Support;

use App\Models\DocumentImport;
use App\Models\ProgressPhoto;
use App\Models\ProjectIncidentPhoto;
use App\Services\PrivateFiles;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PhotoResponse
{
    public function __construct(private readonly PrivateFiles $files)
    {
    }

    public function make(ProgressPhoto|ProjectIncidentPhoto|DocumentImport $photo): StreamedResponse
    {
        $content = $photo->objectKey === null ? $photo->data : $this->files->open($photo->objectKey);

        return response()->stream(static function () use ($content): void {
            if (! is_resource($content)) {
                echo $content;
                return;
            }
            try {
                fpassthru($content);
            } finally {
                fclose($content);
            }
        }, 200, [
            'Content-Type' => $photo->mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
