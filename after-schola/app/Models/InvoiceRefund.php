<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceRefund extends Model
{
    public const METHODS = ['transfer', 'tunai', 'midtrans'];

    protected $fillable = [
        'invoice_id', 'branch_id', 'amount', 'method', 'reference_no', 'reason', 'processed_by', 'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'refunded_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('invoice_refunds.branch_id', $user->accessibleBranchIds());
    }
}
