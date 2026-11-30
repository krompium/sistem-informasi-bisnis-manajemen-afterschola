<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningModule extends Model
{
    protected $fillable = [
        'program_level_id', 'sort_order', 'title', 'summary', 'tools_used',
        'material_url', 'slide_pdf_path', 'starter_file_path', 'video_url',
        'assignment_prompt', 'estimated_minutes', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'estimated_minutes' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    public function programLevel(): BelongsTo
    {
        return $this->belongsTo(ProgramLevel::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ModuleSubmission::class);
    }
}
