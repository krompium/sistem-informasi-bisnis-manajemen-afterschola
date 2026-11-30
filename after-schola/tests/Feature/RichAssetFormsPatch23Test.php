<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 23: Verifies rich asset uploads (Program, Branch, LMS Module, Article) & Voucher manual edit. */
class RichAssetFormsPatch23Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_rich_asset_uploads_for_program_branch_lms_article_and_voucher_edit(): void
    {
        Storage::fake('public');
        $admin = $this->makeUser('management', ['manage programs', 'manage branches', 'manage invoices']);
        Sanctum::actingAs($admin);

        // 1. Program with cover image + syllabus PDF + rich metadata
        $progRes = $this->post('/api/programs', [
            'name' => 'Coding & Game Dev',
            'jenjang' => 'SD',
            'cluster' => 'Coding',
            'age_range' => '7-12 thn',
            'tipe' => 'offline',
            'description' => 'Belajar Scratch & logika game.',
            'price' => 500000,
            'sessions_quota' => 8,
            'duration_minutes' => 90,
            'tools_used' => 'Scratch 3.0',
            'capstone_project' => 'Mini Game 2D',
            'promo_video_url' => 'https://youtu.be/demo123',
            'is_active' => 1,
            'cover_image' => UploadedFile::fake()->image('cover.png', 640, 360),
            'syllabus_pdf' => UploadedFile::fake()->create('silabus.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.cluster', 'Coding')
            ->assertJsonPath('data.capstone_project', 'Mini Game 2D');
        $this->assertNotNull($progRes->json('data.cover_image_url'));
        $this->assertNotNull($progRes->json('data.syllabus_pdf_url'));

        $progId = $progRes->json('data.id');
        $levelRes = $this->postJson("/api/programs/{$progId}/levels", ['name' => 'Explorer', 'sort_order' => 1])->assertCreated();
        $levelId = $levelRes->json('data.id');

        // 2. LMS Module with slide PDF + starter file + video URL
        $modRes = $this->post('/api/lms/modules', [
            'program_level_id' => $levelId,
            'sort_order' => 1,
            'title' => 'Modul 1: Roket Scratch',
            'video_url' => 'https://youtu.be/m1',
            'slide_pdf' => UploadedFile::fake()->create('slide.pdf', 100, 'application/pdf'),
            'starter_file' => UploadedFile::fake()->create('starter.pdf', 50, 'application/pdf'),
            'is_published' => 1,
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertNotNull($modRes->json('data.slide_pdf_url'));
        $this->assertNotNull($modRes->json('data.starter_file_url'));

        // 3. Branch with photo + operating hours + maps URL
        $brRes = $this->post('/api/branches', [
            'name' => 'Cabang Cisaranten',
            'code' => 'BDGCW',
            'address' => 'Jl. Cisaranten Wetan 167 A',
            'operating_hours' => 'Selasa-Minggu 09:00-18:00',
            'maps_url' => 'https://maps.google.com/?q=-6.92,107.69',
            'whatsapp_number' => '6282338089915',
            'photo' => UploadedFile::fake()->image('cabang.jpg', 640, 360),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.operating_hours', 'Selasa-Minggu 09:00-18:00');
        $this->assertNotNull($brRes->json('data.photo_url'));

        // 4. Article with uploaded cover image
        $artRes = $this->post('/api/articles', [
            'title' => 'Brain-Based Learning untuk Anak',
            'category' => 'parenting',
            'excerpt' => 'Ringkasan metode belajar.',
            'content' => 'Isi artikel edukatif lengkap.',
            'status' => 'published',
            'cover_image' => UploadedFile::fake()->image('blog.png', 640, 360),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertNotNull($artRes->json('data.cover_image_url'));

        // 5. Manual voucher edit
        $v = Voucher::create(['code' => 'EDIT10', 'name' => 'Promo Lama', 'discount_type' => 'percent', 'discount_value' => 10, 'is_active' => true]);
        $this->putJson("/api/vouchers/{$v->id}", ['name' => 'Promo Baru 15%', 'discount_value' => 15, 'quota' => 50])
            ->assertOk()
            ->assertJsonPath('data.name', 'Promo Baru 15%')
            ->assertJsonPath('data.discount_value', 15);
    }
}
