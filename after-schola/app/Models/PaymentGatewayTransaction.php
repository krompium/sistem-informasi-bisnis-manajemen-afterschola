<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewayTransaction extends Model
{
    public const CHANNELS = ['qris', 'va_bca', 'va_bni', 'va_mandiri', 'gopay'];

    protected $fillable = [
        'invoice_id', 'payment_bundle_id', 'payment_id', 'provider', 'mode', 'order_id', 'snap_token', 'redirect_url',
        'payment_type', 'channel_code', 'payment_code', 'gross_amount', 'transaction_status',
        'fraud_status', 'status_code', 'external_transaction_id', 'expires_at', 'settled_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'float',
            'expires_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereHas('invoice.registration', fn (Builder $r) => $r->inBranchesOf($user));
    }
}
