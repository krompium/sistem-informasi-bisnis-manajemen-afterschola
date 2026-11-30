<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentTemplate extends Model
{
    public const DOC_TYPES = ['report', 'certificate', 'receipt', 'payslip'];

    public const THEME_VARIANTS = ['classic_navy', 'yellobox_playful', 'minimal_clean'];

    protected $fillable = [
        'doc_type', 'use_global_logo', 'custom_logo_path', 'theme_variant',
        'title', 'subtitle', 'body_template',
        'signatory_1_name', 'signatory_1_role', 'signature_1_path',
        'signatory_2_name', 'signatory_2_role', 'signature_2_path',
        'stamp_path', 'show_stamp', 'show_qr',
        'show_attendance_section', 'show_sel_section', 'show_project_section',
        'footer_note', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'use_global_logo' => 'boolean',
            'show_stamp' => 'boolean',
            'show_qr' => 'boolean',
            'show_attendance_section' => 'boolean',
            'show_sel_section' => 'boolean',
            'show_project_section' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
