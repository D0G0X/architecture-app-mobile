<?php

namespace App\Http\Controllers;

use App\Services\ArchitectBackup;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class BackupController extends Controller
{
    public function __invoke(Request $request, ArchitectBackup $backup): BinaryFileResponse
    {
        abort_unless($request->user()->isArchitect(), 403);
        $password = $request->header('X-Backup-Key', '');
        abort_unless(preg_match('/^[!-~]{12,96}$/D', $password), 422, 'La clave del ZIP debe tener entre 12 y 96 caracteres.');
        $path = $backup->create($request->user(), $password);
        clearstatcache(true, $path);
        return response()->download($path, 'ARSIDEN.zip', [
            'Content-Type' => 'application/zip', 'X-Backup-Size' => (string) filesize($path),
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->setMaxAge(0)->deleteFileAfterSend(true);
    }
}
