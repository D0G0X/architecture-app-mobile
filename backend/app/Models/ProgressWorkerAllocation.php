<?php

namespace App\Models;

final class ProgressWorkerAllocation extends UuidModel
{
    protected $table = 'progress_worker_allocations';

    protected $visible = ['memberId', 'fullName', 'quantity', 'taskId'];

    protected function casts(): array
    {
        return ['quantity' => 'float'];
    }
}
