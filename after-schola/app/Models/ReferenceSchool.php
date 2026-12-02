<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ReferenceSchool extends Model
{
    public const LEVELS = ['sd', 'smp', 'sma'];

    protected $fillable = [
        'name',
        'normalized_name',
        'education_level',
        'city',
        'district',
        'is_verified',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);

        return Str::lower($collapsed);
    }
}
