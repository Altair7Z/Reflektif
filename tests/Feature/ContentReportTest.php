<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentReportTest extends TestCase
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

    private function createJournal(User $owner, array $overrides = []): JournalEntry
    {
        return JournalEntry::forceCreate(array_merge([
            'user_id' => $owner->id,
            'title' => 'Jurnal Komunitas',
            'content_encrypted' => 'Konten jurnal.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ], $overrides));
    }

    public function test_active_and_restricted_members_can_report_accessible_journal_or_comment(): void
    {
        $author = $this->createUser('rep_author', 'member');
        $activeReporter = $this->createUser('rep_active', 'member', 'active');
        $restrictedReporter = $this->createUser('rep_restricted', 'member', 'restricted');
        $moderator = $this->createUser('rep_mod', 'moderator');

        $publicJournal = $this->createJournal($author);
        $comment = Comment::forceCreate([
            'journal_entry_id' => $publicJournal->id,
            'user_id' => $author->id,
            'body' => 'Komentar bermasalah',
            'moderation_status' => 'visible',
        ]);

        // Active member melapor jurnal dengan nilai spoofing status/reporter/assignee
        $this->actingAs($activeReporter)
            ->post(route('reports.store'), [
                'journal_entry_id' => $publicJournal->id,
                'reason' => 'Konten tidak pantas',
                'description' => 'Mengandung ujaran kebencian.',
                'reporter_id' => $author->id,
                'status' => 'resolved',
                'assigned_moderator_id' => $moderator->id,
            ])
            ->assertRedirect();

        $report1 = ContentReport::where('journal_entry_id', $publicJournal->id)->firstOrFail();
        $this->assertSame($activeReporter->id, $report1->reporter_id);
        $this->assertSame('pending', $report1->status);
        $this->assertNull($report1->assigned_moderator_id);

        // Restricted member tetap boleh mengirim laporan komentar
        $this->actingAs($restrictedReporter)
            ->post(route('reports.store'), [
                'comment_id' => $comment->id,
                'reason' => 'Spam berulang',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('content_reports', [
            'reporter_id' => $restrictedReporter->id,
            'comment_id' => $comment->id,
            'journal_entry_id' => null,
            'status' => 'pending',
        ]);
    }

    public function test_xor_target_and_inaccessible_content_are_rejected(): void
    {
        $author = $this->createUser('xor_author', 'member');
        $reporter = $this->createUser('xor_reporter', 'member');

        $publicJournal = $this->createJournal($author);
        $privateJournal = $this->createJournal($author, ['visibility' => 'private']);
        $draftJournal = $this->createJournal($author, ['status' => 'draft']);
        $hiddenJournal = $this->createJournal($author, ['moderation_status' => 'hidden']);

        $publicComment = Comment::forceCreate([
            'journal_entry_id' => $publicJournal->id,
            'user_id' => $author->id,
            'body' => 'Komentar publik',
            'moderation_status' => 'visible',
        ]);
        $hiddenComment = Comment::forceCreate([
            'journal_entry_id' => $publicJournal->id,
            'user_id' => $author->id,
            'body' => 'Komentar tersembunyi',
            'moderation_status' => 'hidden',
        ]);

        // Kedua target kosong
        $this->actingAs($reporter)
            ->post(route('reports.store'), ['reason' => 'Kosong'])
            ->assertSessionHasErrors('journal_entry_id');

        // Kedua target terisi (melanggar XOR)
        $this->actingAs($reporter)
            ->post(route('reports.store'), [
                'journal_entry_id' => $publicJournal->id,
                'comment_id' => $publicComment->id,
                'reason' => 'Dobel target',
            ])
            ->assertSessionHasErrors('journal_entry_id');

        // Konten privat, draft, atau sudah disembunyikan ditolak 403
        $this->actingAs($reporter)->post(route('reports.store'), ['journal_entry_id' => $privateJournal->id, 'reason' => 'Privat'])->assertForbidden();
        $this->actingAs($reporter)->post(route('reports.store'), ['journal_entry_id' => $draftJournal->id, 'reason' => 'Draft'])->assertForbidden();
        $this->actingAs($reporter)->post(route('reports.store'), ['journal_entry_id' => $hiddenJournal->id, 'reason' => 'Hidden'])->assertForbidden();
        $this->actingAs($reporter)->post(route('reports.store'), ['comment_id' => $hiddenComment->id, 'reason' => 'Hidden comment'])->assertForbidden();

        // Banned author tidak tampil di Public Garden maupun profil penulis
        $bannedAuthor = $this->createUser('banned_public_author', 'member', 'banned');
        $bannedAuthorJournal = $this->createJournal($bannedAuthor);
        $this->get(route('public-garden.show', $bannedAuthorJournal))->assertNotFound();
        $this->get(route('profil-penulis-guest', ['username' => $bannedAuthor->username]))->assertNotFound();

        // Duplikat laporan aktif dari pelapor yang sama ditolak validasi
        $this->actingAs($reporter)
            ->post(route('reports.store'), [
                'journal_entry_id' => $publicJournal->id,
                'reason' => 'Spam',
            ])
            ->assertRedirect();
        $this->actingAs($reporter)
            ->post(route('reports.store'), [
                'journal_entry_id' => $publicJournal->id,
                'reason' => 'Spam lagi',
            ])
            ->assertSessionHasErrors('journal_entry_id');
        ContentReport::query()->delete();

        // Banned member dihentikan sesi aktifnya
        $banned = $this->createUser('xor_banned', 'member', 'banned');
        $this->actingAs($banned)
            ->post(route('reports.store'), ['journal_entry_id' => $publicJournal->id, 'reason' => 'Banned'])
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->assertDatabaseCount('content_reports', 0);
    }
}
