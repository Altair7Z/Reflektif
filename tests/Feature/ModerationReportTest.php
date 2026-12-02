<?php

namespace Tests\Feature;

use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModerationReportTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $username, string $roleName, string $accountStatus = 'active'): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createReport(User $reporter, User $author, array $overrides = []): ContentReport
    {
        $journal = JournalEntry::forceCreate([
            'user_id' => $author->id,
            'title' => '<script>alert(1)</script> Jurnal Dilaporkan',
            'content_encrypted' => 'Isi sensitif.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ]);

        return ContentReport::create(array_merge([
            'reporter_id' => $reporter->id,
            'journal_entry_id' => $journal->id,
            'reason' => '<b>Spam</b>',
            'status' => 'pending',
            'assigned_moderator_id' => null,
        ], $overrides));
    }

    public function test_role_scoped_datatables_visibility_and_html_escaping(): void
    {
        $admin = $this->createUser('mod_rep_admin', 'admin');
        $modA = $this->createUser('mod_rep_a', 'moderator');
        $modB = $this->createUser('mod_rep_b', 'moderator');
        $member = $this->createUser('mod_rep_member', 'member');

        $unassigned = $this->createReport($member, $member);
        $assignedA = $this->createReport($member, $member, ['assigned_moderator_id' => $modA->id]);
        $assignedB = $this->createReport($member, $member, ['assigned_moderator_id' => $modB->id]);

        // Member biasa ditolak
        $this->actingAs($member)->get(route('moderation.reports.index'))->assertForbidden();

        // Admin melihat seluruh laporan & view admin.laporan
        $this->actingAs($admin)
            ->get(route('moderation.reports.index'))
            ->assertOk()
            ->assertViewIs('admin.laporan');

        $adminJson = $this->actingAs($admin)
            ->getJson(route('moderation.reports.index', ['draw' => 1]))
            ->assertOk();
        $adminIds = collect($adminJson->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$unassigned->id, $assignedA->id, $assignedB->id], $adminIds);

        // Payload XSS di-escape pada output DataTables JSON
        $firstSummary = (string) ($adminJson->json('data.0.target_summary') ?? '');
        $this->assertStringNotContainsString('<script>', $firstSummary);

        // Moderator A hanya melihat laporan unassigned + milik dirinya sendiri (tidak melihat milik modB)
        $this->actingAs($modA)
            ->get(route('moderation.reports.index'))
            ->assertOk()
            ->assertViewIs('admin.moderator.workspace');

        $modAJson = $this->actingAs($modA)
            ->getJson(route('moderation.reports.index', ['draw' => 1]))
            ->assertOk();
        $modAIds = collect($modAJson->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$unassigned->id, $assignedA->id], $modAIds);

        $this->actingAs($modA)->get(route('moderation.reports.show', $assignedB))->assertForbidden();
    }

    public function test_assignment_and_strict_status_transitions_without_fake_audit_logs(): void
    {
        $admin = $this->createUser('assign_admin', 'admin');
        $modA = $this->createUser('assign_mod_a', 'moderator');
        $modB = $this->createUser('assign_mod_b', 'moderator');
        $restrictedMod = $this->createUser('assign_mod_res', 'moderator', 'restricted');
        $member = $this->createUser('assign_member', 'member');

        $report = $this->createReport($member, $member);

        // Admin tidak bisa menetapkan member biasa atau moderator restricted
        $this->actingAs($admin)
            ->patch(route('moderation.reports.assign', $report), ['assigned_moderator_id' => $member->id])
            ->assertSessionHasErrors('assigned_moderator_id');
        $this->actingAs($admin)
            ->patch(route('moderation.reports.assign', $report), ['assigned_moderator_id' => $restrictedMod->id])
            ->assertSessionHasErrors('assigned_moderator_id');

        // Unassigned report tidak dapat diubah statusnya oleh moderator sebelum diklaim
        $this->actingAs($modA)
            ->patch(route('moderation.reports.update-status', $report), ['status' => 'in_review'])
            ->assertForbidden();

        // Moderator A mengambil laporan unassigned untuk dirinya
        $this->actingAs($modA)
            ->patch(route('moderation.reports.assign', $report), ['assigned_moderator_id' => $modB->id])
            ->assertForbidden();

        $this->actingAs($modA)
            ->patch(route('moderation.reports.assign', $report), [])
            ->assertRedirect(route('moderation.reports.show', $report));
        $this->assertSame($modA->id, $report->fresh()->assigned_moderator_id);

        // Moderator B tidak bisa mengambil alih laporan moderator A
        $this->actingAs($modB)
            ->patch(route('moderation.reports.assign', $report), [])
            ->assertForbidden();

        // Transisi status tidak boleh melompat langsung pending -> resolved
        $this->actingAs($modA)
            ->patch(route('moderation.reports.update-status', $report), ['status' => 'resolved'])
            ->assertSessionHasErrors('status');

        // pending -> in_review -> rejected (terminal)
        $this->actingAs($modA)
            ->patch(route('moderation.reports.update-status', $report), ['status' => 'in_review'])
            ->assertRedirect();
        $this->actingAs($modA)
            ->patch(route('moderation.reports.update-status', $report), ['status' => 'rejected'])
            ->assertRedirect();

        $this->assertSame('rejected', $report->fresh()->status);

        // Status terminal tidak dapat dibuka kembali
        $this->actingAs($admin)
            ->patch(route('moderation.reports.update-status', $report), ['status' => 'in_review'])
            ->assertForbidden();

        // Penugasan & perubahan status tidak pernah menciptakan ModerationAction palsu
        $this->assertDatabaseCount('moderation_actions', 0);
    }
}
