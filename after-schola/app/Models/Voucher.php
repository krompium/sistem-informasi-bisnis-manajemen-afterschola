<?php

namespace App\Models;

use App\Support\OperationalPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Voucher extends Model
{
    public const DISCOUNT_TYPES = ['percent', 'fixed'];

    protected $fillable = [
        'branch_id', 'program_id', 'code', 'name', 'discount_type', 'discount_value',
        'max_discount_amount', 'min_purchase_amount', 'is_sibling_only',
        'quota', 'used_count', 'starts_at', 'ends_at', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'float',
            'max_discount_amount' => 'float',
            'min_purchase_amount' => 'float',
            'is_sibling_only' => 'boolean',
            'quota' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('vouchers.branch_id')->orWhereIn('vouchers.branch_id', $user->accessibleBranchIds()));
    }

    public function calculateDiscount(float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }
        if ($this->discount_type === 'percent') {
            $raw = round($subtotal * ($this->discount_value / 100.0), 0);
            if ($this->max_discount_amount !== null && $this->max_discount_amount > 0) {
                $raw = min($raw, $this->max_discount_amount);
            }
        } else {
            $raw = round($this->discount_value, 0);
        }

        return min($subtotal, max(0.0, $raw));
    }

    public function assertApplicableTo(Invoice $invoice, User $parent, float $subtotal): void
    {
        if (! $this->is_active) {
            throw ValidationException::withMessages(['code' => ['Kode promo sudah tidak aktif.']]);
        }
        $today = now(config('app.display_timezone'))->toDateString();
        if ($this->starts_at && $today < $this->starts_at->toDateString()) {
            throw ValidationException::withMessages(['code' => ['Masa berlaku kode promo belum dimulai.']]);
        }
        if ($this->ends_at && $today > $this->ends_at->toDateString()) {
            throw ValidationException::withMessages(['code' => ['Kode promo sudah melewati masa berlaku.']]);
        }
        if ($this->quota !== null && $this->used_count >= $this->quota) {
            throw ValidationException::withMessages(['code' => ['Kuota kode promo sudah habis.']]);
        }
        if ($subtotal < (float) $this->min_purchase_amount) {
            throw ValidationException::withMessages(['code' => ['Nominal tagihan belum memenuhi batas minimum promo.']]);
        }

        $reg = $invoice->registration;
        if ($this->branch_id !== null && $reg && (int) $reg->branch_id !== (int) $this->branch_id) {
            throw ValidationException::withMessages(['code' => ['Kode promo tidak berlaku untuk cabang ini.']]);
        }
        if ($this->program_id !== null && $reg && (int) $reg->program_id !== (int) $this->program_id) {
            throw ValidationException::withMessages(['code' => ['Kode promo tidak berlaku untuk program ini.']]);
        }

        if ($this->is_sibling_only) {
            // Deduplicate: count distinct Students + ONLY Leads that have NOT been converted to a Student.
            // Prevents 1 child ("Hana" in Lead + "Hana Wijaya" in Student) from being counted as 2 children!
            $convertedLeadIds = Registration::whereNotNull('student_id')
                ->whereIn('lead_id', Lead::where('parent_id', $parent->id)->select('id'))
                ->pluck('lead_id')
                ->unique()
                ->all();

            $studentNames = Student::where('parent_id', $parent->id)->pluck('name');
            $unconvertedLeadNames = Lead::where('parent_id', $parent->id)
                ->where('status', '!=', 'not_continued')
                ->when($convertedLeadIds !== [], fn ($q) => $q->whereNotIn('id', $convertedLeadIds))
                ->pluck('name');

            $normalize = static fn ($n) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $n)));
            $studentNorms = $studentNames->map($normalize)->filter()->unique()->values();
            $extraLeadNorms = $unconvertedLeadNames->map($normalize)->filter()->unique()
                ->reject(fn ($ln) => $studentNorms->contains(fn ($sn) => $sn === $ln || str_starts_with($sn, $ln.' ') || str_starts_with($ln, $sn.' ')));

            $uniqueChildren = $studentNorms->count() + $extraLeadNorms->count();
            $minChildren = OperationalPolicy::siblingMinChildren();
            if ($uniqueChildren < $minChildren) {
                throw ValidationException::withMessages(['code' => ['Promo kakak-beradik hanya berlaku bagi keluarga dengan minimal '.$minChildren.' anak berbeda yang aktif/terdaftar.']]);
            }
        }
    }
}
