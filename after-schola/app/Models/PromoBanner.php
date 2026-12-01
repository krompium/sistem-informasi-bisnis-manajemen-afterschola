<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoBanner extends Model
{
    public const PLACEMENTS = ['ribbon', 'slider', 'both'];

    protected $fillable = [
        'branch_id', 'placement', 'badge', 'title', 'subtitle', 'cta_text', 'cta_url',
        'voucher_code', 'bg_color', 'poster_path', 'attachment_path', 'attachment_name',
        'starts_at', 'ends_at', 'sort_order', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('promo_banners.branch_id')->orWhereIn('promo_banners.branch_id', $user->accessibleBranchIds()));
    }

    public function scopeCurrentlyActive(Builder $query): Builder
    {
        $today = now(config('app.display_timezone', 'Asia/Jakarta'))->toDateString();

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
            ->orderBy('sort_order')
            ->orderByDesc('id');
    }
}
