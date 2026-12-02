<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\ModerationAction;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModerationActionTest extends TestCase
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

    private function createJournal(User $owner, string $visibility = 'community'): JournalEntry
    {
        return JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Moderasi',
            'content_encrypted' => 'Konten komunitas.',
            'status' => 'published',
            'visibility' => $visibility,
            'moderation_status' => 'visible',
        ]);
    }

    public function test_content_hide_and_restore_preserves_visibility_and_resolves_report_atomically(): void
    {
        $this->assertFalse(Route::has('moderation.actions.edit'));
        $this->assertFalse(Route::has('moderation.actions.update'));
        $this->assertFalse(Route::has('moderation.actions.destroy'));

        $moderator = $this->createUser('act_mod', 'moderator');
        $author = $this->createUser('act_author', 'member');
        $reporter = $this->createUser('act_reporter', 'member');

        $journal = $this->createJournal($author, 'community');
        $report = ContentReport::create([
            'reporter_id' => $reporter->id,
            'journal_entry_id' => $journal->id,
            'reason' => 'Bahasa kasar',
            'status' => 'in_review',
            'assigned_moderator_id' => $moderator->id,
        ]);

        // hide_content pada jurnal + resolves report dalam 1 transaksi
        $this->actingAs($moderator)
            ->post(route('moderation.actions.store'), [
                'report_id' => $report->id,
                'action_type' => 'hide_content',
                'journal_entry_id' => $journal->id,
                'actor_user_id' => $author->id, // spoofing actor diabaikan
                'notes' => 'Disembunyikan sesuai pedoman.',
            ])
            ->assertRedirect(route('moderation.reports.show', $report));

        $journal->refresh();
        $report->refresh();
        $action = ModerationAction::firstOrFail();

        $this->assertSame('hidden', $journal->moderation_status);
        $this->assertSame('community', $journal->visibility);
        $this->assertSame('resolved', $report->status);
        $this->assertSame($moderator->id, $action->actor_user_id);

        // restore_content proaktif (tanpa report_id) memulihkan visible dan tetap mempertahankan visibility
        $this->actingAs($moderator)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'restore_content',
                'journal_entry_id' => $journal->id,
            ])
            ->assertRedirect(route('moderation.actions.index'));

        $journal->refresh();
        $this->assertSame('visible', $journal->moderation_status);
        $this->assertSame('community', $journal->visibility);
    }

    public function test_user_sanctions_and_strict_target_and_expiry_validation(): void
    {
        $admin = $this->createUser('sanction_admin', 'admin');
        $moderator = $this->createUser('sanction_mod', 'moderator');
        $otherModerator = $this->createUser('sanction_other_mod', 'moderator');
        $offender = $this->createUser('sanction_offender', 'member');
        $bystander = $this->createUser('sanction_bystander', 'member');

        $journal = $this->createJournal($offender);
        $comment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $offender->id,
            'body' => 'Komentar melanggar',
            'moderation_status' => 'visible',
        ]);
        $report = ContentReport::create([
            'reporter_id' => $bystander->id,
            'comment_id' => $comment->id,
            'reason' => 'Pelecehan',
            'status' => 'in_review',
            'assigned_moderator_id' => $moderator->id,
        ]);

        // target_user_id salah pada report ditolak
        $this->actingAs($moderator)
            ->post(route('moderation.actions.store'), [
                'report_id' => $report->id,
                'action_type' => 'warn_user',
                'target_user_id' => $bystander->id,
            ])
            ->assertSessionHasErrors('target_user_id');

        // expires_at dilarang pada restrict_user / warn_user / ban_user / hide_content
        $this->actingAs($moderator)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'restrict_user',
                'target_user_id' => $offender->id,
                'expires_at' => now()->addDay()->toDateTimeString(),
            ])
            ->assertSessionHasErrors('expires_at');

        // Moderator tidak boleh mengeksekusi report yang ditugaskan ke moderator lain
        $this->actingAs($otherModerator)
            ->post(route('moderation.actions.store'), [
                'report_id' => $report->id,
                'action_type' => 'warn_user',
                'target_user_id' => $offender->id,
            ])
            ->assertForbidden();

        // Moderator lain tidak boleh melewati penugasan laporan dengan mengosongkan report_id
        $this->actingAs($otherModerator)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'hide_content',
                'comment_id' => $comment->id,
            ])
            ->assertForbidden();

        // suspend_user dengan future expires_at -> mengubah users.account_status & suspended_until serta menutup report
        $futureDate = now()->addDays(7)->startOfMinute();
        $this->actingAs($moderator)
            ->post(route('moderation.actions.store'), [
                'report_id' => $report->id,
                'action_type' => 'suspend_user',
                'target_user_id' => $offender->id,
                'expires_at' => $futureDate->toDateTimeString(),
            ])
            ->assertRedirect(route('moderation.reports.show', $report));

        $offender->refresh();
        $this->assertSame('suspended', $offender->account_status);
        $this->assertTrue($offender->suspended_until->equalTo($futureDate));
        $this->assertSame('resolved', $report->fresh()->status);

        // ban_user oleh admin mengosongkan suspended_until & men-ban user
        $this->actingAs($admin)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'ban_user',
                'target_user_id' => $offender->id,
                'notes' => 'Pelanggaran berulang.',
            ])
            ->assertRedirect(route('moderation.actions.index'));

        $offender->refresh();
        $this->assertSame('banned', $offender->account_status);
        $this->assertNull($offender->suspended_until);

        $this->actingAs($admin)
            ->get(route('moderation.actions.index'))
            ->assertOk()
            ->assertViewIs('admin.audit-moderasi');
    }

    public function test_moderation_action_rolls_back_all_changes_when_audit_insert_fails(): void
    {
        $admin = $this->createUser('rb_admin', 'admin');
        $offender = $this->createUser('rb_offender', 'member');
        $report = ContentReport::create([
            'reporter_id' => $admin->id,
            'journal_entry_id' => $this->createJournal($offender)->id,
            'reason' => 'Rollback test',
            'status' => 'in_review',
        ]);

        ModerationAction::creating(function (): bool {
            throw new \RuntimeException('Simulated audit failure');
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($admin)
                ->post(route('moderation.actions.store'), [
                    'report_id' => $report->id,
                    'action_type' => 'ban_user',
                    'target_user_id' => $offender->id,
                ]);
            $this->fail('Expected simulated audit exception.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated audit failure', $exception->getMessage());
        } finally {
            ModerationAction::flushEventListeners();
        }

        // Perubahan status akun dan laporan ikut rollback bersama
        $this->assertSame('active', $offender->fresh()->account_status);
        $this->assertSame('in_review', $report->fresh()->status);
        $this->assertDatabaseCount('moderation_actions', 0);
    }
}
