<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformanceReviewScore extends Model
{
    protected $fillable = [
        'performance_review_id', 'kpi_template_id', 'kpi_name',
        'weight_percent', 'max_score', 'score', 'weighted_score', 'note',
    ];

    protected function casts(): array
    {
        return [
            'weight_percent' => 'integer',
            'max_score' => 'integer',
            'score' => 'float',
            'weighted_score' => 'float',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function kpiTemplate(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class);
    }
}
