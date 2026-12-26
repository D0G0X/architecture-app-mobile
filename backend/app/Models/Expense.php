<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends UuidModel
{
    protected $table = 'expenses';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'items' => 'array',
            'spentAt' => 'date:Y-m-d',
            'createdAt' => 'immutable_datetime',
            'reviewedAt' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'projectId');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(DocumentImport::class, 'expenseId')->orderBy('createdAt');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'budgetCategoryId');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'createdById');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewedById');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ExpenseReview::class, 'expenseId')->orderByDesc('createdAt');
    }
}
