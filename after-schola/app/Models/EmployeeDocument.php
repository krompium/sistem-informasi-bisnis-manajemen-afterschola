<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    public const CATEGORIES = ['ktp', 'npwp', 'ijazah', 'kontrak', 'sertifikat', 'lainnya'];

    protected $fillable = ['employee_profile_id', 'category', 'title', 'file_path', 'expires_at', 'uploaded_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'date'];
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
