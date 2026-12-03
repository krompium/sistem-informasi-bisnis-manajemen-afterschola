<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Registration;
use App\Models\TrialSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Slice4GuidedWizardsTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_trial_wizard_stores_optional_origin_class_into_lead_note(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $program->update(['jenjang' => 'SMP']);
        $trainer = $this->makeUser('trainer');
        $slot = TrialSlot::create([
            'branch_id' => $branch->id,
            'program_id' => $program->id,
            'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(2),
            'capacity' => 6,
            'is_open' => true,
        ]);

        $res = $this->postJson('/api/public/trial-registrations', [
            'parent_name' => 'Ibu Rina',
            'parent_email' => 'rina.wizard@gmail.com',
            'parent_phone' => '+6281234567890',
            'name' => 'Nadia',
            'education_level' => 'smp',
            'origin_class' => 'Kelas 8 SMP',
            'origin_school' => 'SMP Negeri 5 Bandung',
            'trial_slot_id' => $slot->id,
            'consent' => true,
        ])->assertCreated();

        $lead = Lead::findOrFail($res->json('data.id'));
        $this->assertSame('Kelas: Kelas 8 SMP', $lead->note);
    }

    public function test_direct_enrollment_wizard_persists_origin_class_and_returns_midtrans_gateway_meta(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(750000);
        $parent = $this->makeUser('parent');
        $parent->update(['phone' => '+6281234567890']);

        Sanctum::actingAs($parent);

        $res = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Bima Pratama',
            'education_level' => 'sd',
            'origin_class' => 'Kelas 5 SD',
            'origin_school' => 'SDN 035 Soka',
            'program_id' => $program->id,
            'branch_id' => $branch->id,
            'consent' => true,
        ])->assertCreated()
            ->assertJsonPath('data.gateway.provider', 'midtrans')
            ->assertJsonStructure(['data' => ['lead_id', 'registration_id', 'invoice' => ['id', 'number', 'amount'], 'gateway' => ['provider', 'mode', 'client_key', 'is_production']]]);

        $reg = Registration::findOrFail($res->json('data.registration_id'));
        $this->assertSame('Kelas 5 SD', $reg->origin_class);
        $this->assertSame('SDN 035 Soka', $reg->origin_school);

        // Immediately start checkout on the issued invoice.
        $invId = $res->json('data.invoice.id');
        $this->postJson("/api/parent/invoices/{$invId}/checkout", ['channel' => 'qris'])
            ->assertCreated()
            ->assertJsonPath('data.payment_type', 'qris');
    }
}
