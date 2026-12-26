<?php

namespace App\Console\Commands;

use App\Services\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PrunePrivateFiles extends Command
{
    protected $signature = 'files:prune';

    protected $description = 'Elimina archivos de más de 24 horas sin vínculos con presupuestos, avances ni incidencias.';

    public function handle(PrivateFiles $files): int
    {
        $deleted = 0;
        foreach ($this->orphans()->lazyById(100, 'objectKey') as $row) {
            $deleted += DB::transaction(function () use ($row, $files): int {
                $query = DB::table('private_evidence')->where('objectKey', $row->objectKey);
                if (! $query->lockForUpdate()->first() || ! $this->orphans()->where('objectKey', $row->objectKey)->exists()) {
                    return 0;
                }

                $files->delete($row->objectKey);

                return $query->delete();
            });
        }
        $this->info('Archivos sin referencias eliminados: '.$deleted);

        return self::SUCCESS;
    }

    private function orphans(): Builder
    {
        $query = DB::table('private_evidence')->where('createdAt', '<', now()->subDay());
        foreach (['budget_sources', 'progress_photos', 'project_incident_photos'] as $table) {
            $query->whereNotExists(fn (Builder $reference) => $reference->from($table)
                ->whereColumn("$table.objectKey", 'private_evidence.objectKey'));
        }

        return $query;
    }
}
