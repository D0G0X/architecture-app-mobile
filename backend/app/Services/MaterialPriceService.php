<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MaterialPriceService
{
    public function __construct(private readonly ProjectService $projects)
    {
    }

    public function compare(User $owner, string $projectId, string $name, string $unit): array
    {
        $project = $this->projects->findOwnedProject($owner, $projectId);
        $rows = DB::select($this->query(), [$project->id, $name, $unit]);
        $vendors = array_map(static fn (object $row) => [
            'vendor' => $row->vendor,
            'unitPrice' => (float) $row->unitPrice,
            'spentAt' => $row->spentAt,
            'expenseId' => $row->expenseId,
            'observations' => (int) $row->observations,
        ], $rows);

        return ['name' => $name, 'unit' => $unit, 'vendors' => $vendors];
    }

    private function query(): string
    {
        // Only SQL expressions are interpolated. The lookup values are always bound.
        $vendor = $this->labelKey('e.vendor');
        $name = $this->labelKey("item->>'name'");
        $unit = $this->normalized("item->>'unit'");
        $wantedName = $this->labelKey('?');
        $wantedUnit = $this->normalized('?');

        return <<<SQL
            WITH ranked AS (
                SELECT e.vendor, e.id AS "expenseId", e."spentAt", (item->>'unitPrice')::numeric AS "unitPrice",
                       count(*) OVER (PARTITION BY $vendor) AS observations,
                       row_number() OVER (PARTITION BY $vendor
                           ORDER BY e."spentAt" DESC, e."createdAt" DESC, e.id DESC, position DESC) AS recency
                FROM expenses e
                CROSS JOIN LATERAL json_array_elements(e.items) WITH ORDINALITY AS lines(item, position)
                WHERE e."projectId" = ? AND e.status = 'approved' AND $vendor <> ''
                    AND $name = $wantedName AND $unit = $wantedUnit
            )
            SELECT vendor, "expenseId", "spentAt", "unitPrice", observations
            FROM ranked WHERE recency = 1 ORDER BY "unitPrice", vendor
            SQL;
    }

    private function normalized(string $expression): string
    {
        return "lower(btrim(regexp_replace(normalize($expression), '[[:space:]]+', ' ', 'g')))";
    }

    private function labelKey(string $expression): string
    {
        // Keep punctuation, digits and model codes. Never infer or convert a unit.
        return "translate(".$this->normalized($expression).", 'áéíóúü', 'aeiouu')";
    }
}
