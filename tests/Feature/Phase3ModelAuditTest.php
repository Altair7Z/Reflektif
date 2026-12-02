<?php

namespace Tests\Feature;

use App\Models\AiInteraction;
use App\Models\Comment;
use App\Models\JournalEntry;
use App\Models\JournalEntryTag;
use App\Models\ModerationAction;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3ModelAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_factory_creates_complete_default_users_without_username_override(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->unverified()->create();

        $this->assertNotEmpty($first->username);
        $this->assertNotEmpty($second->username);
        $this->assertNotSame($first->username, $second->username);
        $this->assertSame('active', $first->account_status);
        $this->assertTrue($first->journal_recall_notifications_enabled);
        $this->assertNotNull($first->email_verified_at);
        $this->assertNull($second->email_verified_at);
    }

    public function test_user_has_role_automatically_loads_missing_roles_relation(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create();
        $user->roles()->attach($memberRole->id);

        $freshUser = User::findOrFail($user->id);

        $this->assertFalse($freshUser->relationLoaded('roles'));
        $this->assertTrue($freshUser->hasRole('member'));
        $this->assertFalse($freshUser->hasRole('admin'));
        $this->assertTrue($freshUser->relationLoaded('roles'));
    }

    public function test_sensitive_server_fields_are_excluded_from_fillable_on_user_journal_and_comment(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $futureSuspension = now()->addDays(7);

        // User tidak mengizinkan mass-assignment account_status dan suspended_until
        $owner->update([
            'name' => 'Nama Baru Aman',
            'account_status' => 'banned',
            'suspended_until' => $futureSuspension,
        ]);
        $owner->refresh();

        $this->assertSame('Nama Baru Aman', $owner->name);
        $this->assertSame('active', $owner->account_status);
        $this->assertNull($owner->suspended_until);

        // JournalEntry tidak mengizinkan mass-assignment user_id, moderation_status, atau timestamp internal
        $draftJournal = new JournalEntry([
            'user_id' => $intruder->id,
            'title' => 'Judul Aman',
            'content_encrypted' => 'Isi refleksi rahasia.',
            'status' => 'draft',
            'visibility' => 'private',
            'published_at' => now()->subDay(),
            'last_owner_opened_at' => now()->subDays(10),
            'recall_pending_at' => now()->subHour(),
            'moderation_status' => 'hidden',
        ]);
        $this->assertArrayNotHasKey('user_id', $draftJournal->getAttributes());
        $this->assertArrayNotHasKey('published_at', $draftJournal->getAttributes());
        $this->assertArrayNotHasKey('last_owner_opened_at', $draftJournal->getAttributes());
        $this->assertArrayNotHasKey('recall_pending_at', $draftJournal->getAttributes());
        $this->assertArrayNotHasKey('moderation_status', $draftJournal->getAttributes());

        $draftJournal->forceFill([
            'user_id' => $owner->id,
            'moderation_status' => 'visible',
        ])->save();

        $draftJournal->update([
            'user_id' => $intruder->id,
            'title' => 'Judul Terbarui',
            'published_at' => now(),
            'last_owner_opened_at' => now(),
            'recall_pending_at' => now(),
            'moderation_status' => 'hidden',
        ]);
        $draftJournal->refresh();

        $this->assertSame($owner->id, $draftJournal->user_id);
        $this->assertSame('Judul Terbarui', $draftJournal->title);
        $this->assertSame('visible', $draftJournal->moderation_status);
        $this->assertNull($draftJournal->published_at);
        $this->assertNull($draftJournal->last_owner_opened_at);
        $this->assertNull($draftJournal->recall_pending_at);

        // Comment tidak mengizinkan mass-assignment user_id dan moderation_status
        $comment = new Comment([
            'journal_entry_id' => $draftJournal->id,
            'user_id' => $intruder->id,
            'body' => 'Komentar awal aman.',
            'moderation_status' => 'hidden',
        ]);
        $this->assertArrayNotHasKey('user_id', $comment->getAttributes());
        $this->assertArrayNotHasKey('moderation_status', $comment->getAttributes());

        $comment->forceFill([
            'user_id' => $owner->id,
            'moderation_status' => 'visible',
        ])->save();

        $comment->update([
            'user_id' => $intruder->id,
            'body' => 'Komentar diperbarui.',
            'moderation_status' => 'hidden',
        ]);
        $comment->refresh();

        $this->assertSame($owner->id, $comment->user_id);
        $this->assertSame('Komentar diperbarui.', $comment->body);
        $this->assertSame('visible', $comment->moderation_status);
    }

    public function test_eligible_for_recall_scope_includes_recall_pending_and_enforces_published_visible_guards(): void
    {
        $owner = User::factory()->create();

        $eligibleOld = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Lama 30+ Hari',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(30),
            'recall_pending_at' => null,
            'moderation_status' => 'visible',
        ]);

        $eligiblePendingOnly = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Baru Dibuka Tapi Pending Recall',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now(),
            'recall_pending_at' => now()->subMinute(),
            'moderation_status' => 'visible',
        ]);

        $notYetDue = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Baru Dibuka Kemarin',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(29),
            'recall_pending_at' => null,
            'moderation_status' => 'visible',
        ]);

        $draftWithPending = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Draft Dengan Recall Pending',
            'content_encrypted' => 'Konten.',
            'status' => 'draft',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(45),
            'recall_pending_at' => now()->subDay(),
            'moderation_status' => 'visible',
        ]);

        $archivedWithPending = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Arsip Dengan Recall Pending',
            'content_encrypted' => 'Konten.',
            'status' => 'archived',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(45),
            'recall_pending_at' => now()->subDay(),
            'moderation_status' => 'visible',
        ]);

        $hiddenWithPending = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Hidden Dengan Recall Pending',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'public',
            'last_owner_opened_at' => now()->subDays(45),
            'recall_pending_at' => now()->subDay(),
            'moderation_status' => 'hidden',
        ]);

        $results = JournalEntry::query()
            ->where('user_id', $owner->id)
            ->eligibleForRecall()
            ->pluck('id');

        $this->assertTrue($results->contains($eligibleOld->id));
        $this->assertTrue($results->contains($eligiblePendingOnly->id));
        $this->assertFalse($results->contains($notYetDue->id));
        $this->assertFalse($results->contains($draftWithPending->id));
        $this->assertFalse($results->contains($archivedWithPending->id));
        $this->assertFalse($results->contains($hiddenWithPending->id));
    }

    public function test_pivot_and_append_only_model_attributes_match_schema_conventions(): void
    {
        $owner = User::factory()->create();
        $tag = Tag::create(['name' => 'audit-tag', 'is_active' => true]);
        $journal = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Uji Relasi',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ]);

        $pivot = JournalEntryTag::create([
            'journal_entry_id' => $journal->id,
            'tag_id' => $tag->id,
        ]);

        $this->assertSame('journal_entry_tags', $pivot->getTable());
        $this->assertFalse($pivot->usesTimestamps());
        $this->assertTrue($pivot->journalEntry->is($journal));
        $this->assertTrue($pivot->tag->is($tag));

        $aiInteraction = AiInteraction::create([
            'journal_entry_id' => $journal->id,
            'interaction_type' => 'journal_recap',
            'response' => 'Ringkasan terenkripsi.',
            'model' => 'model-test',
        ]);
        $this->assertNull(AiInteraction::UPDATED_AT);
        $this->assertNotNull($aiInteraction->created_at);

        $moderationAction = ModerationAction::create([
            'actor_user_id' => $owner->id,
            'journal_entry_id' => $journal->id,
            'action_type' => 'hide_content',
            'notes' => 'Catatan moderasi.',
        ]);
        $this->assertNull(ModerationAction::UPDATED_AT);
        $this->assertNotNull($moderationAction->created_at);
    }
}
