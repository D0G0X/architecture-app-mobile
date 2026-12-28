<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgressReportVersion extends UuidModel
{
    protected $table = 'progress_report_versions';

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'recordedAt' => 'immutable_datetime',
            'reviewedAt' => 'immutable_datetime',
            'createdAt' => 'immutable_datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ProgressReport::class, 'reportId');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'createdById');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewedById');
    }

    public function workers(): HasMany
    {
        return $this->hasMany(ProgressWorkerAllocation::class, 'versionId')
            ->join('crew_assignments as a', 'a.id', '=', 'progress_worker_allocations.assignmentId')
            ->join('crew_members as m', 'm.id', '=', 'a.memberId')
            ->select(['versionId', 'a.memberId', 'm.name as fullName', 'quantity', 'taskId'])
            ->orderBy('m.name')->orderBy('a.memberId');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class, 'versionId')->orderBy('displayOrder');
    }
}
