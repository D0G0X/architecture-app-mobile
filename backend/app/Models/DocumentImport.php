<?php

namespace App\Models;

class DocumentImport extends UuidModel
{
    public const BUDGET = 'budget';
    public const RECEIPT = 'receipt';
    public const MAX_WAIT_MINUTES = 10;

    protected function casts(): array
    {
        return ['options' => 'array', 'result' => 'array', 'createdAt' => 'immutable_datetime'];
    }

    public function getObjectKeyAttribute(): string
    {
        return 'imports/'.$this->id;
    }
}
