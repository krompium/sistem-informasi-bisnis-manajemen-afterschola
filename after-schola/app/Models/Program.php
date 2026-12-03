<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Program extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'jenjang', 'cluster', 'age_range', 'tipe', 'description',
        'cover_image_path', 'syllabus_pdf_path', 'promo_video_url',
        'price', 'sessions_quota', 'duration_minutes', 'tools_used', 'capstone_project',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sessions_quota' => 'integer',
            'duration_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function levels()
    {
        return $this->hasMany(ProgramLevel::class)->orderBy('sort_order')->orderBy('id');
    }

    public function rubricCriteria()
    {
        return $this->hasMany(RubricCriterion::class)->orderBy('id');
    }

    /** MGT-13: program yang sudah dipakai tidak boleh dihapus, cukup dinonaktifkan. */
    public function isInUse(): bool
    {
        return Lead::where('program_id', $this->id)->exists()
            || TrialEvaluation::where('program_id', $this->id)->exists()
            || Registration::where('program_id', $this->id)->exists()
            || TrialSlot::where('program_id', $this->id)->exists();
    }

    /**
     * Strict education-level compatibility check (M-34): SD children cannot enroll in SMP/SMA programs.
     * Supports multi-level strings (e.g. "SD-SMP", "Semua Jenjang") while locking single-level ones.
     */
    public function matchesEducationLevel(?string $educationLevel): bool
    {
        $level = strtolower(trim((string) $educationLevel));
        if ($level === '') {
            return true;
        }

        $jenjang = strtolower(trim((string) $this->jenjang));
        if ($jenjang === '' || str_contains($jenjang, 'semua') || str_contains($jenjang, 'all') || str_contains($jenjang, 'umum')) {
            return true;
        }

        $allowed = [];
        if (preg_match('/\bsd\b|\bmi\b/', $jenjang)) {
            $allowed[] = 'sd';
        }
        if (preg_match('/\bsmp\b|\bmts\b/', $jenjang)) {
            $allowed[] = 'smp';
        }
        if (preg_match('/\bsma\b|\bsmk\b|\bma\b/', $jenjang)) {
            $allowed[] = 'sma';
        }

        return $allowed === [] || in_array($level, $allowed, true);
    }
}
