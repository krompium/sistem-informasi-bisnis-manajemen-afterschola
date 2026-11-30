<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\PromoBanner;
use App\Support\AuditLogger;
use App\Support\BrandStudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Global Brand Identity, Landing Page CMS & Promo Banner CRUD (poster image + PDF brochure upload). */
class BrandCmsController extends Controller
{
    public function publicBrand(): JsonResponse
    {
        $brand = BrandStudio::brand();

        return response()->json([
            'data' => [
                'brand' => BrandStudio::serializeBrand($brand),
                'banners' => BrandStudio::activePublicBanners(),
            ],
        ]);
    }

    public function showBrand(): JsonResponse
    {
        return response()->json([
            'data' => BrandStudio::serializeBrand(BrandStudio::brand()),
        ]);
    }

    public function updateBrand(Request $request): JsonResponse
    {
        $brand = BrandStudio::brand();

        $data = $request->validate([
            'brand_name' => ['sometimes', 'required', 'string', 'max:120'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:180'],
            'primary_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'office_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'support_email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'hero_badge' => ['sometimes', 'nullable', 'string', 'max:180'],
            'hero_headline' => ['sometimes', 'required', 'string', 'max:255'],
            'hero_description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'hero_cta_text' => ['sometimes', 'nullable', 'string', 'max:80'],
            'stat_students_override' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'stat_partners_count' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'stat_rating' => ['sometimes', 'numeric', 'min:1', 'max:5'],
            'show_hero' => ['sometimes', 'boolean'],
            'show_promo_slider' => ['sometimes', 'boolean'],
            'show_stats' => ['sometimes', 'boolean'],
            'show_programs' => ['sometimes', 'boolean'],
            'show_portfolio' => ['sometimes', 'boolean'],
            'show_branches' => ['sometimes', 'boolean'],
            'show_testimonials' => ['sometimes', 'boolean'],
            'show_faq' => ['sometimes', 'boolean'],
            'partner_schools_text' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'testimonials_text' => ['sometimes', 'nullable', 'string', 'max:6000'],
            'faqs_text' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'global_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:3072'],
            'remove_global_logo' => ['sometimes', 'boolean'],
        ]);

        if ($request->boolean('remove_global_logo')) {
            if ($brand->global_logo_path && Storage::disk('public')->exists($brand->global_logo_path)) {
                Storage::disk('public')->delete($brand->global_logo_path);
            }
            $data['global_logo_path'] = null;
        } elseif ($file = $request->file('global_logo')) {
            if ($brand->global_logo_path && Storage::disk('public')->exists($brand->global_logo_path)) {
                Storage::disk('public')->delete($brand->global_logo_path);
            }
            $data['global_logo_path'] = $file->storeAs('brand-assets', 'logo-'.Str::uuid().'.'.$file->extension(), 'public');
        }

        unset($data['global_logo'], $data['remove_global_logo']);
        $data['updated_by'] = $request->user()->id;
        $brand->update($data);

        AuditLogger::record($request, 'brand_settings.updated', 'BrandSetting', $brand->id, "Memperbarui identitas brand & CMS Landing Page ({$brand->brand_name})");

        return response()->json(['data' => BrandStudio::serializeBrand($brand->fresh())]);
    }

    public function banners(Request $request): JsonResponse
    {
        $items = PromoBanner::visibleTo($request->user())
            ->with('branch:id,name')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PromoBanner $bn) => BrandStudio::serializeBanner($bn))
            ->values();

        return response()->json(['data' => $items]);
    }

    public function storeBanner(Request $request): JsonResponse
    {
        $actor = $request->user();
        $rawBranch = $request->input('branch_id');
        if (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
            abort(404);
        }

        $data = $this->validateBanner($request, false);
        $branchId = $data['branch_id'] ?? null;
        if ($branchId === null && ! $actor->hasAllBranches()) {
            $branches = $actor->accessibleBranchIds();
            if (count($branches) === 1) {
                $branchId = $branches[0];
            } else {
                throw ValidationException::withMessages(['branch_id' => ['Pilih cabang untuk banner promosi ini.']]);
            }
        }

        $posterPath = null;
        if ($poster = $request->file('poster')) {
            $posterPath = $poster->storeAs('promo-banners', 'poster-'.Str::uuid().'.'.$poster->extension(), 'public');
        }

        $attachmentPath = null;
        $attachmentName = null;
        if ($att = $request->file('attachment')) {
            $attachmentPath = $att->storeAs('promo-banners', 'doc-'.Str::uuid().'.'.$att->extension(), 'public');
            $attachmentName = mb_substr($att->getClientOriginalName(), 0, 160);
        }

        $banner = PromoBanner::create([
            ...$data,
            'branch_id' => $branchId,
            'voucher_code' => ! empty($data['voucher_code']) ? Str::upper(trim($data['voucher_code'])) : null,
            'poster_path' => $posterPath,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
            'created_by' => $actor->id,
        ]);

        AuditLogger::record($request, 'promo_banner.created', 'PromoBanner', $banner->id, "Membuat banner promosi: {$banner->title}", $banner->branch_id);

        return response()->json(['data' => BrandStudio::serializeBanner($banner->load('branch:id,name'))], 201);
    }

    public function updateBanner(Request $request, PromoBanner $banner): JsonResponse
    {
        $actor = $request->user();
        $this->ensureBannerAccess($actor, $banner);

        if ($request->exists('branch_id')) {
            $rawBranch = $request->input('branch_id');
            if ($rawBranch === null || $rawBranch === '') {
                if (! $actor->hasAllBranches()) {
                    abort(404);
                }
            } elseif (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
                abort(404);
            }
        }

        $data = $this->validateBanner($request, true);
        if (array_key_exists('voucher_code', $data)) {
            $data['voucher_code'] = ! empty($data['voucher_code']) ? Str::upper(trim((string) $data['voucher_code'])) : null;
        }

        $posterPath = $banner->poster_path;
        if ($poster = $request->file('poster')) {
            if ($posterPath && Storage::disk('public')->exists($posterPath)) {
                Storage::disk('public')->delete($posterPath);
            }
            $posterPath = $poster->storeAs('promo-banners', 'poster-'.Str::uuid().'.'.$poster->extension(), 'public');
        }

        $attachmentPath = $banner->attachment_path;
        $attachmentName = $banner->attachment_name;
        if ($att = $request->file('attachment')) {
            if ($attachmentPath && Storage::disk('public')->exists($attachmentPath)) {
                Storage::disk('public')->delete($attachmentPath);
            }
            $attachmentPath = $att->storeAs('promo-banners', 'doc-'.Str::uuid().'.'.$att->extension(), 'public');
            $attachmentName = mb_substr($att->getClientOriginalName(), 0, 160);
        }

        $banner->update([
            ...$data,
            'poster_path' => $posterPath,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        AuditLogger::record($request, 'promo_banner.updated', 'PromoBanner', $banner->id, "Memperbarui banner promosi: {$banner->title}", $banner->branch_id);

        return response()->json(['data' => BrandStudio::serializeBanner($banner->fresh()->load('branch:id,name'))]);
    }

    public function destroyBanner(Request $request, PromoBanner $banner)
    {
        $this->ensureBannerAccess($request->user(), $banner);
        foreach ([$banner->poster_path, $banner->attachment_path] as $p) {
            if ($p && Storage::disk('public')->exists($p)) {
                Storage::disk('public')->delete($p);
            }
        }
        $id = $banner->id;
        $title = $banner->title;
        $branchId = $banner->branch_id;
        $banner->delete();

        AuditLogger::record($request, 'promo_banner.deleted', 'PromoBanner', $id, "Menghapus banner promosi: {$title}", $branchId);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validateBanner(Request $request, bool $isUpdate): array
    {
        $req = $isUpdate ? ['sometimes', 'required'] : ['required'];
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'placement' => ['sometimes', Rule::in(PromoBanner::PLACEMENTS)],
            'badge' => ['sometimes', 'string', 'max:60'],
            'title' => [...$req, 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:1000'],
            'cta_text' => ['sometimes', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'max:255'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
            'bg_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d'],
            'sort_order' => ['sometimes', 'integer', 'min:1', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
            'poster' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'attachment' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
        ]);

        unset($data['poster'], $data['attachment']);

        return $data;
    }

    private function ensureBannerAccess($actor, PromoBanner $banner): void
    {
        if ($actor->hasAllBranches()) {
            return;
        }
        if ($banner->branch_id === null || ! $actor->handlesBranch($banner->branch_id)) {
            abort(404);
        }
    }
}
