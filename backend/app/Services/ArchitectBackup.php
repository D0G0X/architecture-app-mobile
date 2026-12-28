<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final class ArchitectBackup
{
    public function __construct(private EvidenceFiles $evidence, private PrivateFiles $files)
    {
    }

    public function create(User $owner, #[\SensitiveParameter] string $key): string
    {
        abort_unless($owner->isArchitect(), 403);
        $root = sys_get_temp_dir().'/arsiden-'.Str::uuid();
        if (! mkdir($root, 0700)) throw new RuntimeException('No hay espacio para preparar el respaldo.');
        $path = $root.'.zip';
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true || ! $zip->setPassword($key)) {
                throw new RuntimeException('No se pudo proteger el respaldo.');
            }
            DB::transaction(function () use ($root, $zip, $owner) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                $manifest = ['version' => 1, 'fecha' => now()->toISOString(), 'registros' => []];
                foreach ($this->tables($owner) as $name => $query) {
                    $manifest['registros'][$name] = $this->exportTable($root, $zip, $name, $query);
                }
                $this->put($zip, $root, 'resumen.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            });
            if (! $zip->close()) throw new RuntimeException('No se pudo completar la copia.');
            return $path;
        } catch (\Throwable $e) {
            unset($zip);
            File::delete($path);
            throw $e;
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function tables(User $owner): array
    {
        $projects = DB::table('projects')->where('ownerId', $owner->id);
        $rows = fn ($table) => DB::table($table)->whereIn('projectId', (clone $projects)->select('id'));
        $linked = fn ($table, $field, $parent) => DB::table($table)->whereIn($field, (clone $parent)->select('id'));
        $categories = $linked('budget_categories', 'budgetId', $rows('budgets'));
        $reports = $rows('progress_reports');
        $versions = $linked('progress_report_versions', 'reportId', $reports);
        $tasks = $linked('crew_tasks', 'assignmentId', $rows('crew_assignments'));
        $users = DB::table('users')->where('id', $owner->id)->orWhere('createdById', $owner->id)
            ->select('id', 'fullName', 'email', 'roles', 'isActive', 'createdById', 'createdAt', 'updatedAt');
        return [
            'users' => $users, 'projects' => $projects, 'budgets' => $rows('budgets'),
            'budget_categories' => $categories, 'budget_items' => $linked('budget_items', 'categoryId', $categories),
            'budget_sources' => $rows('budget_sources')->whereNotNull('budgetId'),
            'progress_reports' => $reports, 'progress_report_versions' => $versions,
            'progress_worker_allocations' => $linked('progress_worker_allocations', 'versionId', $versions),
            'progress_reviews' => $linked('progress_reviews', 'reportId', $reports),
            'progress_photos' => $linked('progress_photos', 'versionId', $versions),
            'project_incidents' => $rows('project_incidents'),
            'project_incident_photos' => $linked('project_incident_photos', 'incidentId', $rows('project_incidents')),
            'expenses' => $rows('expenses'), 'expense_reviews' => $linked('expense_reviews', 'expenseId', $rows('expenses')),
            'document_imports' => $rows('document_imports')->whereNotNull('expenseId')->where('kind', 'receipt'),
            'site_notices' => $rows('site_notices'), 'crew_members' => DB::table('crew_members')->where('ownerId', $owner->id),
            'crew_assignments' => $rows('crew_assignments'), 'crew_tasks' => $tasks,
            'crew_entries' => $linked('crew_entries', 'taskId', $tasks),
            'crew_requests' => $linked('crew_requests', 'assignmentId', $rows('crew_assignments')),
            'crew_payments' => $linked('crew_payments', 'assignmentId', $rows('crew_assignments')),
        ];
    }

    private function exportTable(string $root, ZipArchive $zip, string $name, $query): int
    {
        $count = 0;
        $path = $root.'/'.$name.'.json';
        $handle = fopen($path, 'xb');
        if (! $handle) throw new RuntimeException('No se pudo escribir la copia.');
        try {
            $this->write($handle, "[\n");
            $binary = in_array($name, ['progress_photos', 'project_incident_photos', 'budget_sources'], true);
            foreach ($query->orderBy($name === 'budget_sources' ? 'projectId' : 'id')->lazy($binary ? 1 : 250) as $row) {
                if ($binary || $name === 'document_imports') {
                    $row->archivo = $this->attachment($root, $zip, $name, $row);
                }
                unset($row->token, $row->payloadHash, $row->data, $row->objectKey, $row->content);
                $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $this->write($handle, ($count++ ? ",\n" : '').$json);
            }
            $this->write($handle, "\n]\n");
        } finally {
            fclose($handle);
        }
        $this->add($zip, $path, 'datos/'.$name.'.json');
        return $count;
    }

    private function attachment(string $root, ZipArchive $zip, string $name, object $row): string
    {
        if ($name === 'budget_sources') {
            $content = $this->evidence->readBudget($row);
        } elseif ($name === 'document_imports') {
            $content = $this->files->read('imports/'.$row->id);
        } elseif ($row->objectKey) {
            $content = $this->files->read($row->objectKey);
        } else {
            $content = is_resource($row->data) ? stream_get_contents($row->data) : $row->data;
        }
        if (! is_string($content) || $content === '') throw new RuntimeException('Hay un archivo no disponible.');
        $ext = strtolower(pathinfo($row->filename ?? '', PATHINFO_EXTENSION));
        if (! in_array($ext, ['xls', 'xlsx', 'xlsm', 'csv', 'ods', 'pdf', 'jpeg', 'jpg', 'png', 'webp'], true)) {
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$row->mimeType ?? ''] ?? 'bin';
        }
        $path = 'archivos/'.$name.'/'.($row->id ?? $row->projectId).'.'.$ext;
        $this->put($zip, $root, $path, $content);
        return $path;
    }

    private function write($handle, string $text): void
    {
        if (fwrite($handle, $text) !== strlen($text)) throw new RuntimeException('Espacio temporal insuficiente.');
    }

    private function put(ZipArchive $zip, string $root, string $name, string $content): void
    {
        $file = $root.'/'.Str::uuid();
        if (file_put_contents($file, $content) !== strlen($content)) throw new RuntimeException('Espacio temporal insuficiente.');
        $this->add($zip, $file, $name);
    }

    private function add(ZipArchive $zip, string $file, string $name): void
    {
        if (! $zip->addFile($file, $name) || ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256)) {
            throw new RuntimeException('No se pudo proteger el contenido del respaldo.');
        }
        if (str_starts_with($name, 'archivos/')) $zip->setCompressionName($name, ZipArchive::CM_STORE);
    }
}
