<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Student;
use App\Support\QrCodeSvg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 15: Pure-PHP ISO 18004 QR SVG, Turnstile anti-bot, online session links, portfolio notes & child absence notices. */
class PublicReadinessPatch15Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_pure_php_qr_code_svg_generates_valid_iso_18004_matrix_and_data_uri(): void
    {
        $url = 'https://app.afterschola.id/verifikasi-sertifikat/AS-CERT-202611-42-XYZ99';
        $matrix = QrCodeSvg::encodeMatrix($url);
        $n = count($matrix);
        $this->assertGreaterThanOrEqual(29, $n);
        // Top-left 7x7 finder corners must be dark (1).
        $this->assertSame(1, $matrix[0][0]);
        $this->assertSame(1, $matrix[0][6]);
        $this->assertSame(1, $matrix[3][3]);
        // Fixed dark module at (n - 8, 8).
        $this->assertSame(1, $matrix[$n - 8][8]);

        $svg = QrCodeSvg::svg($url, 120);
        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('</svg>', $svg);

        $uri = QrCodeSvg::dataUri($url, 120);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
    }

    public function test_turnstile_verifier_blocks_missing_or_invalid_token_when_live_and_passes_when_valid(): void
    {
        config(['services.turnstile.mode' => 'live', 'services.turnstile.secret_key' => 'ts_secret']);
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push(['success' => false], 200)
                ->push(['success' => true], 200),
        ]);

        $payload = [
            'name' => 'Ibu Bot', 'email' => 'botcheck@gmail.com', 'phone' => '0812345678',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ];

        // Missing token -> 422.
        $this->postJson('/api/register', $payload)->assertUnprocessable()->assertJsonValidationErrors('cf_turnstile_response');
        // Failed verification -> 422.
        $this->postJson('/api/register', $payload + ['cf_turnstile_response' => 'bad'])->assertUnprocessable()->assertJsonValidationErrors('cf_turnstile_response');
        // Valid verification -> 201.
        $this->postJson('/api/register', $payload + ['cf_turnstile_response' => 'good-token'])->assertCreated();
    }

    public function test_online_meeting_links_portfolio_progress_notes_and_parent_absence_notice_with_isolation(): void
    {
        Storage::fake('public');
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $branch->id, 'name' => 'Coding Online A', 'capacity' => 10]);

        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');
        $otherParent = $this->makeUser('parent');
        $student = Student::create(['name' => 'Hana', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        Enrollment::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);

        $session = ClassSession::create([
            'class_group_id' => $group->id, 'trainer_id' => $trainer->id,
            'date' => now()->addDays(2)->toDateString(), 'start_time' => '15:00', 'end_time' => '16:30',
            'meeting_no' => 1, 'mode' => 'online',
        ]);

        // Trainer sets online meeting link and saves a progress note with project portfolio attachment.
        Sanctum::actingAs($trainer);
        $this->putJson("/api/class-sessions/{$session->id}/links", [
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'material_url' => 'https://scratch.mit.edu/projects/12345',
        ])->assertOk()->assertJsonPath('data.meeting_url', 'https://meet.google.com/abc-defg-hij');

        $this->post('/api/progress-notes', [
            'class_session_id' => $session->id, 'student_id' => $student->id, 'note' => 'Berhasil membuat game tangkap apel.',
            'project_title' => 'Apple Catcher Game', 'project_url' => 'https://scratch.mit.edu/projects/999',
            'portfolio_category' => 'game', 'is_featured_portfolio' => 1,
            'attachment' => UploadedFile::fake()->image('karya.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('portfolio.project_title', 'Apple Catcher Game');

        // Foreign parent cannot submit absence notice for Hana (404).
        Sanctum::actingAs($otherParent);
        $this->postJson('/api/parent/absence-notices', [
            'class_session_id' => $session->id, 'student_id' => $student->id, 'reason_type' => 'sakit', 'reason' => 'Demam',
        ])->assertNotFound();

        // Owner parent submits absence notice and sees meeting_url + absence_notice in /parent/schedule.
        Sanctum::actingAs($parent);
        $this->postJson('/api/parent/absence-notices', [
            'class_session_id' => $session->id, 'student_id' => $student->id, 'reason_type' => 'sakit', 'reason' => 'Demam ringan',
        ])->assertCreated();

        $key = $session->id.':'.$student->id;
        $this->getJson('/api/parent/schedule')->assertOk()
            ->assertJsonPath("meta.session_extras.{$key}.meeting_url", 'https://meet.google.com/abc-defg-hij')
            ->assertJsonPath("meta.session_extras.{$key}.absence_notice.reason_type", 'sakit');

        // Trainer views absence notices for the session.
        Sanctum::actingAs($trainer);
        $this->getJson("/api/class-sessions/{$session->id}/absence-notices")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_name', 'Hana');
    }
}
