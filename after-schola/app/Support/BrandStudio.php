<?php

namespace App\Support;

use App\Models\BrandSetting;
use App\Models\DocumentTemplate;
use App\Models\PromoBanner;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Global Brand, Landing CMS, Promo Banners & Role-Owned Document Template resolver (including DomPDF base64 assets). */
class BrandStudio
{
    public static function brand(): BrandSetting
    {
        if (! Schema::hasTable('brand_settings')) {
            return new BrandSetting(self::defaultBrand());
        }

        return BrandSetting::query()->first() ?? BrandSetting::create(self::defaultBrand());
    }

    /** @return array<string, mixed> */
    public static function defaultBrand(): array
    {
        return [
            'brand_name' => 'AfterSchola',
            'tagline' => 'Brain-Based Learning Academy',
            'primary_color' => '#0B2A5B',
            'accent_color' => '#F8B21B',
            'office_address' => 'Jl. Cisaranten Wetan No.167 A, Kec. Cinambo, Kota Bandung, Jawa Barat 40294',
            'whatsapp_number' => '6282338089915',
            'support_email' => 'halo@afterschola.id',
            'hero_badge' => 'Metode Brain-Based Learning • Akademi Afterschool',
            'hero_headline' => 'Belajar Hari Ini, Berkarya untuk Indonesia Emas 2045',
            'hero_description' => 'Kelas Coding, Robotik, Creativor, Public Speaking, Bahasa Inggris & Tahfidz untuk SD, SMP, dan SMA — dilengkapi Jurnal Karya Mingguan, Raport 6-Bagian, dan Sertifikat QR Resmi.',
            'hero_cta_text' => 'Daftar Trial Gratis',
            'stat_students_override' => 1000,
            'stat_partners_count' => 26,
            'stat_rating' => 4.9,
            'show_hero' => true,
            'show_promo_slider' => true,
            'show_stats' => true,
            'show_programs' => true,
            'show_portfolio' => true,
            'show_branches' => true,
            'show_testimonials' => true,
            'show_faq' => true,
            'partner_schools_text' => "SD Salman Al Farisi\nSDIT Al-Irshad\nSMPN 5 Bandung\nSD Harapan Cendekia\nSMP Taruna Bakti",
            'testimonials_text' => "Ibu Dewi Wijaya|Orang tua Hana (SD 4 • Coding)|Dulu Hana hanya main game, sekarang tiap Sabtu pulang bawa game buatan sendiri dan berani presentasi.\nPak Hendra|Orang tua Naufal (SMP 8 • Robotik)|Raport perkembangannya detail banget—ada foto proyek, sikap belajar, dan saran latihan di rumah.",
            'faqs_text' => "Apakah anak yang belum pernah belajar coding bisa ikut?|Bisa sekali! Setiap peserta memulai dari sesi trial gratis agar trainer memetakan level awal yang paling pas.\nBagaimana orang tua memantau progres tiap minggu?|Lewat Portal Orang Tua: jadwal kelas, kehadiran 4 status (Streak Freeze), foto karya mingguan, raport 6-bagian, dan sertifikat digital ber-QR.\nApakah anak harus login memakai akun orang tua?|Tidak! Orang tua cukup aktifkan PIN 6 angka agar anak bisa masuk ke Portal Belajar Siswa (/masuk-siswa) tanpa akses menu tagihan.",
        ];
    }

    public static function template(string $docType): DocumentTemplate
    {
        $defaults = self::defaultTemplate($docType);
        if (! Schema::hasTable('document_templates')) {
            return new DocumentTemplate($defaults);
        }

        return DocumentTemplate::firstOrCreate(['doc_type' => $docType], $defaults);
    }

    /** @return array<string, mixed> */
    public static function defaultTemplate(string $docType): array
    {
        return match ($docType) {
            'certificate' => [
                'doc_type' => 'certificate',
                'use_global_logo' => true,
                'theme_variant' => 'classic_navy',
                'title' => 'SERTIFIKAT PENCAPAIAN',
                'subtitle' => 'Diberikan dengan bangga atas prestasi pembelajaran',
                'body_template' => 'Diberikan kepada {{student.name}} atas keberhasilan menyelesaikan program {{program.name}} tingkat {{level.name}} ({{class_group}}) periode {{period}} di {{branch.name}}.',
                'signatory_1_name' => 'Pengajar Pembimbing',
                'signatory_1_role' => 'Trainer AfterSchola',
                'signatory_2_name' => 'Koordinator Akademik',
                'signatory_2_role' => 'AfterSchola Indonesia',
                'show_stamp' => true,
                'show_qr' => true,
                'footer_note' => 'Verifikasi keaslian sertifikat dengan memindai QR Code atau mengunjungi halaman verifikasi resmi.',
            ],
            'receipt' => [
                'doc_type' => 'receipt',
                'use_global_logo' => true,
                'theme_variant' => 'classic_navy',
                'title' => 'KUITANSI PEMBAYARAN RESMI',
                'subtitle' => 'Bukti Pelunasan Biaya Pendidikan',
                'signatory_1_name' => 'Tim Keuangan',
                'signatory_1_role' => 'Finance AfterSchola',
                'show_stamp' => true,
                'show_qr' => false,
                'footer_note' => 'Kuitansi ini diterbitkan otomatis oleh sistem AfterSchola dan sah sebagai bukti pelunasan.',
            ],
            'payslip' => [
                'doc_type' => 'payslip',
                'use_global_logo' => true,
                'theme_variant' => 'classic_navy',
                'title' => 'SLIP GAJI & HONOR MENGAJAR',
                'subtitle' => 'Dokumen Rahasia Karyawan & Mitra Trainer',
                'signatory_1_name' => 'HR & Payroll Manager',
                'signatory_1_role' => 'Human Resources AfterSchola',
                'show_stamp' => true,
                'show_qr' => false,
                'footer_note' => 'Dokumen ini bersifat rahasia. Perhitungan PPh 21 sesuai PP 58/2023 & PMK 168/2023.',
            ],
            default => [
                'doc_type' => 'report',
                'use_global_logo' => true,
                'theme_variant' => 'classic_navy',
                'title' => 'RAPORT PERKEMBANGAN PESERTA DIDIK',
                'subtitle' => 'Evaluasi Kompetensi Teknis, Sikap Brain-Based & Proyek Karya',
                'signatory_1_name' => 'Trainer Pembimbing',
                'signatory_1_role' => 'Pengajar Kelas',
                'signatory_2_name' => 'Koordinator Akademik',
                'signatory_2_role' => 'AfterSchola Indonesia',
                'show_stamp' => true,
                'show_qr' => true,
                'show_attendance_section' => true,
                'show_sel_section' => true,
                'show_project_section' => true,
                'footer_note' => 'Raport ini diterbitkan otomatis setelah ditinjau oleh Koordinator Program AfterSchola.',
            ],
        };
    }

    /** Convert a stored image into a DomPDF-safe inline data URI (normalizes WebP/alpha/interlaced PNG via GD). */
    public static function imageDataUri(?string $path, string $disk = 'public'): ?string
    {
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            return null;
        }
        $bytes = Storage::disk($disk)->get($path);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            return 'data:image/svg+xml;base64,'.base64_encode($bytes);
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
            $src = @imagecreatefromstring($bytes);
            if ($src !== false) {
                $w = imagesx($src);
                $h = imagesy($src);
                if ($w > 0 && $h > 0) {
                    $canvas = imagecreatetruecolor($w, $h);
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
                    imagealphablending($canvas, true);
                    imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
                    imageinterlace($canvas, false);
                    ob_start();
                    imagepng($canvas);
                    $pngBytes = (string) ob_get_clean();
                    imagedestroy($canvas);
                    imagedestroy($src);
                    if ($pngBytes !== '') {
                        return 'data:image/png;base64,'.base64_encode($pngBytes);
                    }
                }
                imagedestroy($src);
            }
        }

        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /** Resolve active logo path for a document template (Global Logo by default unless overridden). */
    public static function resolvedLogoPath(DocumentTemplate $tpl, ?BrandSetting $brand = null): ?string
    {
        $brand ??= self::brand();
        if ($tpl->use_global_logo) {
            return $brand->global_logo_path;
        }

        return $tpl->custom_logo_path ?: $brand->global_logo_path;
    }

    /** @return array<string, mixed> */
    public static function pdfContext(string $docType): array
    {
        $brand = self::brand();
        $tpl = self::template($docType);
        $logoPath = self::resolvedLogoPath($tpl, $brand);

        return [
            'brand' => $brand,
            'template' => $tpl,
            'logoDataUri' => self::imageDataUri($logoPath, 'public'),
            'sig1DataUri' => self::imageDataUri($tpl->signature_1_path, 'public'),
            'sig2DataUri' => self::imageDataUri($tpl->signature_2_path, 'public'),
            'stampDataUri' => self::imageDataUri($tpl->stamp_path, 'public'),
        ];
    }

    /** Replace {{key}} placeholders safely in customizable document body templates. */
    public static function interpolate(string $template, array $vars): string
    {
        $out = $template;
        foreach ($vars as $k => $v) {
            $out = str_replace('{{'.$k.'}}', (string) $v, $out);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function serializeBrand(BrandSetting $b): array
    {
        $splitLines = static fn (?string $t) => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $t) ?: [])));

        $testimonials = [];
        foreach ($splitLines($b->testimonials_text) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) >= 3) {
                $testimonials[] = ['parent' => $parts[0], 'child' => $parts[1], 'quote' => $parts[2]];
            }
        }

        $faqs = [];
        foreach ($splitLines($b->faqs_text) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) >= 2) {
                $faqs[] = ['q' => $parts[0], 'a' => $parts[1]];
            }
        }

        return [
            'brand_name' => $b->brand_name,
            'tagline' => $b->tagline,
            'primary_color' => $b->primary_color,
            'accent_color' => $b->accent_color,
            'global_logo_url' => $b->global_logo_path ? Storage::disk('public')->url($b->global_logo_path) : null,
            'office_address' => $b->office_address,
            'whatsapp_number' => $b->whatsapp_number,
            'support_email' => $b->support_email,
            'hero_badge' => $b->hero_badge,
            'hero_headline' => $b->hero_headline,
            'hero_description' => $b->hero_description,
            'hero_cta_text' => $b->hero_cta_text,
            'stat_students_override' => $b->stat_students_override,
            'stat_partners_count' => $b->stat_partners_count,
            'stat_rating' => $b->stat_rating,
            'show_hero' => (bool) $b->show_hero,
            'show_promo_slider' => (bool) $b->show_promo_slider,
            'show_stats' => (bool) $b->show_stats,
            'show_programs' => (bool) $b->show_programs,
            'show_portfolio' => (bool) $b->show_portfolio,
            'show_branches' => (bool) $b->show_branches,
            'show_testimonials' => (bool) $b->show_testimonials,
            'show_faq' => (bool) $b->show_faq,
            'partner_schools_text' => $b->partner_schools_text,
            'partner_schools' => $splitLines($b->partner_schools_text),
            'testimonials_text' => $b->testimonials_text,
            'testimonials' => $testimonials,
            'faqs_text' => $b->faqs_text,
            'faqs' => $faqs,
        ];
    }

    /** @return array<string, mixed> */
    public static function serializeBanner(PromoBanner $bn): array
    {
        return [
            'id' => $bn->id,
            'branch_id' => $bn->branch_id,
            'branch' => $bn->relationLoaded('branch') && $bn->branch ? ['id' => $bn->branch->id, 'name' => $bn->branch->name] : null,
            'placement' => $bn->placement,
            'badge' => $bn->badge,
            'title' => $bn->title,
            'subtitle' => $bn->subtitle,
            'cta_text' => $bn->cta_text,
            'cta_url' => $bn->cta_url,
            'voucher_code' => $bn->voucher_code,
            'bg_color' => $bn->bg_color,
            'poster_url' => $bn->poster_path ? Storage::disk('public')->url($bn->poster_path) : null,
            'attachment_url' => $bn->attachment_path ? Storage::disk('public')->url($bn->attachment_path) : null,
            'attachment_name' => $bn->attachment_name,
            'starts_at' => $bn->starts_at?->toDateString(),
            'ends_at' => $bn->ends_at?->toDateString(),
            'sort_order' => (int) $bn->sort_order,
            'is_active' => (bool) $bn->is_active,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function activePublicBanners(): array
    {
        if (! Schema::hasTable('promo_banners')) {
            return [];
        }

        return PromoBanner::currentlyActive()
            ->with('branch:id,name')
            ->limit(10)
            ->get()
            ->map(fn (PromoBanner $bn) => self::serializeBanner($bn))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public static function serializeTemplate(DocumentTemplate $tpl, ?BrandSetting $brand = null): array
    {
        $brand ??= self::brand();
        $resolvedLogo = self::resolvedLogoPath($tpl, $brand);

        return [
            'id' => $tpl->id,
            'doc_type' => $tpl->doc_type,
            'use_global_logo' => (bool) $tpl->use_global_logo,
            'custom_logo_url' => $tpl->custom_logo_path ? Storage::disk('public')->url($tpl->custom_logo_path) : null,
            'resolved_logo_url' => $resolvedLogo ? Storage::disk('public')->url($resolvedLogo) : null,
            'theme_variant' => $tpl->theme_variant,
            'title' => $tpl->title,
            'subtitle' => $tpl->subtitle,
            'body_template' => $tpl->body_template,
            'signatory_1_name' => $tpl->signatory_1_name,
            'signatory_1_role' => $tpl->signatory_1_role,
            'signature_1_url' => $tpl->signature_1_path ? Storage::disk('public')->url($tpl->signature_1_path) : null,
            'signatory_2_name' => $tpl->signatory_2_name,
            'signatory_2_role' => $tpl->signatory_2_role,
            'signature_2_url' => $tpl->signature_2_path ? Storage::disk('public')->url($tpl->signature_2_path) : null,
            'stamp_url' => $tpl->stamp_path ? Storage::disk('public')->url($tpl->stamp_path) : null,
            'show_stamp' => (bool) $tpl->show_stamp,
            'show_qr' => (bool) $tpl->show_qr,
            'show_attendance_section' => (bool) $tpl->show_attendance_section,
            'show_sel_section' => (bool) $tpl->show_sel_section,
            'show_project_section' => (bool) $tpl->show_project_section,
            'footer_note' => $tpl->footer_note,
        ];
    }
}
