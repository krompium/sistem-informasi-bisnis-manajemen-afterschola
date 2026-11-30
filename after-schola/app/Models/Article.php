<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Article extends Model
{
    public const CATEGORIES = ['coding', 'robotik', 'parenting', 'prestasi', 'pengumuman'];

    public const STATUSES = ['draft', 'published'];

    protected $fillable = [
        'slug', 'title', 'category', 'excerpt', 'content', 'cover_image_url', 'cover_image_path',
        'read_minutes', 'status', 'published_at', 'author_id',
    ];

    protected function casts(): array
    {
        return [
            'read_minutes' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
