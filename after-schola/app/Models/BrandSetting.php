<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandSetting extends Model
{
    protected $fillable = [
        'brand_name', 'tagline', 'primary_color', 'accent_color', 'global_logo_path',
        'office_address', 'whatsapp_number', 'support_email',
        'hero_badge', 'hero_headline', 'hero_description', 'hero_cta_text',
        'stat_students_override', 'stat_partners_count', 'stat_rating',
        'show_hero', 'show_promo_slider', 'show_stats', 'show_programs',
        'show_portfolio', 'show_branches', 'show_testimonials', 'show_faq',
        'partner_schools_text', 'testimonials_text', 'faqs_text', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'stat_students_override' => 'integer',
            'stat_partners_count' => 'integer',
            'stat_rating' => 'float',
            'show_hero' => 'boolean',
            'show_promo_slider' => 'boolean',
            'show_stats' => 'boolean',
            'show_programs' => 'boolean',
            'show_portfolio' => 'boolean',
            'show_branches' => 'boolean',
            'show_testimonials' => 'boolean',
            'show_faq' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
