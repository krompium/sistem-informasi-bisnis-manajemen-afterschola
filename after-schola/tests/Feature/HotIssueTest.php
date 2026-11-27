<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\HotIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

class HotIssueTest extends TestCase
{
    use MakesBranchFixtures, RefreshDatabase;

    private Branch $bdg;

    private Branch $jkt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->bdg = $this->makeBranch('Cabang Bandung', 'BDG');
        $this->jkt = $this->makeBranch('Cabang Jakarta', 'JKT');
    }

    public function test_branch_isolation_for_managing_and_viewing_hot_issues(): void
    {
        $hq = $this->makeStaff('management', 'all', [], ['manage hot issues']);
        $bdgMgr = $this->makeStaff('management', 'assigned', [$this->bdg->id], ['manage hot issues']);
        $bdgTrainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);

        $global = HotIssue::create(['title' => 'Global', 'message' => 'Info pusat', 'severity' => 'info', 'is_active' => true, 'branch_id' => null, 'created_by' => $hq->id]);
        $jktIssue = HotIssue::create(['title' => 'JKT Only', 'message' => 'Info JKT', 'severity' => 'warning', 'is_active' => true, 'branch_id' => $this->jkt->id, 'created_by' => $hq->id]);

        Sanctum::actingAs($bdgMgr);
        $res = $this->postJson('/api/hot-issues', ['title' => 'BDG Info', 'message' => 'Khusus BDG', 'severity' => 'critical'])->assertCreated();
        $bdgId = $res->json('data.id');
        $this->assertDatabaseHas('hot_issues', ['id' => $bdgId, 'branch_id' => $this->bdg->id]);

        // Branch manager only sees and manages own branch hot issues; foreign branch or global returns 404.
        $this->getJson('/api/hot-issues')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $bdgId);
        $this->postJson('/api/hot-issues', ['title' => 'Hack', 'message' => 'x', 'severity' => 'info', 'branch_id' => $this->jkt->id])->assertNotFound();
        $this->putJson("/api/hot-issues/{$jktIssue->id}", ['title' => 'Hack'])->assertNotFound();
        $this->deleteJson("/api/hot-issues/{$jktIssue->id}")->assertNotFound();
        $this->putJson("/api/hot-issues/{$global->id}", ['title' => 'Hack'])->assertNotFound();
        $this->deleteJson("/api/hot-issues/{$global->id}")->assertNotFound();

        // Branch trainer sees global + own branch active issues, never foreign branch.
        Sanctum::actingAs($bdgTrainer);
        $activeIds = collect($this->getJson('/api/hot-issues/active')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$global->id, $bdgId], $activeIds);

        // Dismiss foreign branch returns 404; dismiss own branch hides it from /active.
        $this->postJson("/api/hot-issues/{$jktIssue->id}/dismiss")->assertNotFound();
        $this->postJson("/api/hot-issues/{$bdgId}/dismiss")->assertOk();
        $afterIds = collect($this->getJson('/api/hot-issues/active')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$global->id], $afterIds);
    }

    public function test_users_without_permission_cannot_manage_hot_issues(): void
    {
        $hq = $this->makeStaff('management', 'all', [], ['manage hot issues']);
        $issue = HotIssue::create(['title' => 'Global', 'message' => 'Info', 'severity' => 'info', 'is_active' => true, 'created_by' => $hq->id]);

        foreach (['trainer', 'parent', 'finance'] as $role) {
            Sanctum::actingAs($this->makeStaff($role));
            $this->getJson('/api/hot-issues')->assertForbidden();
            $this->postJson('/api/hot-issues', ['title' => 'X', 'message' => 'Y', 'severity' => 'info'])->assertForbidden();
            $this->putJson("/api/hot-issues/{$issue->id}", ['title' => 'X'])->assertForbidden();
            $this->deleteJson("/api/hot-issues/{$issue->id}")->assertForbidden();
        }
    }
}
