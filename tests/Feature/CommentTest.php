<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $username, string $roleName, string $accountStatus = 'active'): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create([
            'username' => $username,
            'email' => "{$username}@example.com",
            'password' => 'SecretPass123',
            'account_status' => $accountStatus,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createCommentableJournal(User $author, string $visibility = 'public'): JournalEntry
    {
        return JournalEntry::forceCreate([
            'user_id' => $author->id,
            'title' => "Jurnal {$visibility}",
            'content_encrypted' => 'Konten jurnal dapat dikomentari.',
            'status' => 'published',
            'visibility' => $visibility,
            'published_at' => now()->subHour(),
            'moderation_status' => 'visible',
        ]);
    }

    public function test_guest_and_non_member_roles_cannot_store_or_update_comments(): void
    {
        $author = $this->createUserWithRole('comment_journal_author', 'member');
        $journal = $this->createCommentableJournal($author, 'public');
        $comment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $author->id,
            'body' => 'Komentar awal.',
            'moderation_status' => 'visible',
        ]);

        // Guest ditolak dan diarahkan ke halaman login
        $this->post(route('comments.store'), [
            'journal_entry_id' => $journal->id,
            'body' => 'Komentar guest.',
        ])->assertRedirect(route('login'));

        $this->put(route('comments.update', $comment), [
            'body' => 'Edit guest.',
        ])->assertRedirect(route('login'));

        // Admin dan moderator tanpa role member ditolak 403
        foreach (['admin', 'moderator'] as $nonMemberRole) {
            $nonMember = $this->createUserWithRole("non_member_{$nonMemberRole}", $nonMemberRole);

            $this->actingAs($nonMember)
                ->post(route('comments.store'), [
                    'journal_entry_id' => $journal->id,
                    'body' => 'Komentar non-member.',
                ])
                ->assertForbidden();

            $this->actingAs($nonMember)
                ->put(route('comments.update', $comment), [
                    'body' => 'Edit non-member.',
                ])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('comments', 1);
    }

    public function test_active_member_can_comment_on_published_visible_community_and_public_journals(): void
    {
        $author = $this->createUserWithRole('public_author', 'member');
        $commenter = $this->createUserWithRole('active_commenter', 'member');

        $communityJournal = $this->createCommentableJournal($author, 'community');
        $publicJournal = $this->createCommentableJournal($author, 'public');

        $this->actingAs($commenter)
            ->post(route('comments.store'), [
                'journal_entry_id' => $communityJournal->id,
                'body' => 'Semangat menjalani refleksi komunitas!',
            ])
            ->assertRedirect(route('journals.show', $communityJournal));

        $this->actingAs($author)
            ->post(route('comments.store'), [
                'journal_entry_id' => $publicJournal->id,
                'body' => 'Terima kasih sudah membaca jurnal publik ini.',
            ])
            ->assertRedirect(route('journals.show', $publicJournal));

        $this->assertDatabaseHas('comments', [
            'journal_entry_id' => $communityJournal->id,
            'user_id' => $commenter->id,
            'body' => 'Semangat menjalani refleksi komunitas!',
            'moderation_status' => 'visible',
        ]);
        $this->assertDatabaseHas('comments', [
            'journal_entry_id' => $publicJournal->id,
            'user_id' => $author->id,
            'moderation_status' => 'visible',
        ]);

        $visibleComment = Comment::where('journal_entry_id', $communityJournal->id)->firstOrFail();
        $hiddenComment = Comment::forceCreate([
            'journal_entry_id' => $communityJournal->id,
            'user_id' => $commenter->id,
            'body' => 'Komentar tersembunyi.',
            'moderation_status' => 'hidden',
        ]);

        $this->assertTrue($commenter->can('view', $visibleComment));
        $this->assertFalse($commenter->can('view', $hiddenComment));
    }

    public function test_cannot_comment_on_private_draft_archived_or_hidden_journals(): void
    {
        $owner = $this->createUserWithRole('blocked_journal_owner', 'member');
        $otherMember = $this->createUserWithRole('blocked_journal_reader', 'member');

        $blockedCases = [
            ['status' => 'published', 'visibility' => 'private', 'moderation_status' => 'visible'],
            ['status' => 'draft', 'visibility' => 'public', 'moderation_status' => 'visible'],
            ['status' => 'archived', 'visibility' => 'public', 'moderation_status' => 'visible'],
            ['status' => 'published', 'visibility' => 'public', 'moderation_status' => 'hidden'],
        ];

        foreach ($blockedCases as $index => $attrs) {
            $journal = JournalEntry::forceCreate(array_merge([
                'user_id' => $owner->id,
                'title' => "Tidak Bisa Dikomentari {$index}",
                'content_encrypted' => 'Konten.',
            ], $attrs));

            // Baik pembaca lain maupun pemilik jurnal tidak boleh mengomentari jurnal di luar syarat
            $this->actingAs($otherMember)
                ->post(route('comments.store'), [
                    'journal_entry_id' => $journal->id,
                    'body' => 'Komentar ditolak.',
                ])
                ->assertForbidden();

            $this->actingAs($owner)
                ->post(route('comments.store'), [
                    'journal_entry_id' => $journal->id,
                    'body' => 'Komentar pemilik juga ditolak.',
                ])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_comment_validation_and_server_enforced_fields_reject_invalid_or_forged_inputs(): void
    {
        $author = $this->createUserWithRole('validation_author', 'member');
        $commenter = $this->createUserWithRole('validation_commenter', 'member');
        $otherJournal = $this->createCommentableJournal($author, 'public');
        $targetJournal = $this->createCommentableJournal($author, 'community');

        // Input sasaran & isi komentar tidak valid ditolak validasi
        $this->actingAs($commenter)
            ->from(route('journals.show', $targetJournal))
            ->post(route('comments.store'), [
                'journal_entry_id' => 999999,
                'body' => '   ',
            ])
            ->assertRedirect(route('journals.show', $targetJournal))
            ->assertSessionHasErrors(['journal_entry_id', 'body']);

        // Field internal palsu (user_id & moderation_status) diabaikan dan diisi dari server
        $this->actingAs($commenter)
            ->post(route('comments.store'), [
                'journal_entry_id' => $targetJournal->id,
                'body' => 'Isi komentar sah.',
                'user_id' => $author->id,
                'moderation_status' => 'hidden',
            ])
            ->assertRedirect(route('journals.show', $targetJournal));

        $comment = Comment::firstOrFail();
        $this->assertSame($commenter->id, $comment->user_id);
        $this->assertSame('visible', $comment->moderation_status);
        $this->assertSame($targetJournal->id, $comment->journal_entry_id);

        // Pada update, mencoba memindahkan journal_entry_id atau mengubah moderation_status/user_id diabaikan
        $this->actingAs($commenter)
            ->patch(route('comments.update', $comment), [
                'body' => 'Komentar diperbarui aman.',
                'journal_entry_id' => $otherJournal->id,
                'user_id' => $author->id,
                'moderation_status' => 'hidden',
            ])
            ->assertRedirect(route('journals.show', $targetJournal));

        $fresh = $comment->fresh();
        $this->assertSame('Komentar diperbarui aman.', $fresh->body);
        $this->assertSame($targetJournal->id, $fresh->journal_entry_id);
        $this->assertSame($commenter->id, $fresh->user_id);
        $this->assertSame('visible', $fresh->moderation_status);
    }

    public function test_only_owner_can_update_visible_comment_while_parent_journal_remains_commentable(): void
    {
        $author = $this->createUserWithRole('thread_author', 'member');
        $commentOwner = $this->createUserWithRole('comment_owner', 'member');
        $intruder = $this->createUserWithRole('comment_intruder', 'member');

        $journal = $this->createCommentableJournal($author, 'public');
        $comment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $commentOwner->id,
            'body' => 'Komentar awal pemilik.',
            'moderation_status' => 'visible',
        ]);

        // Orang lain ditolak
        $this->actingAs($intruder)
            ->put(route('comments.update', $comment), ['body' => 'Dibajak!'])
            ->assertForbidden();
        $this->assertSame('Komentar awal pemilik.', $comment->fresh()->body);

        // Pemilik sah dapat memperbarui melalui PUT maupun PATCH
        $this->actingAs($commentOwner)
            ->put(route('comments.update', $comment), ['body' => 'Diperbarui via PUT.'])
            ->assertRedirect(route('journals.show', $journal));
        $this->assertSame('Diperbarui via PUT.', $comment->fresh()->body);

        $this->actingAs($commentOwner)
            ->patch(route('comments.update', $comment), ['body' => 'Diperbarui via PATCH.'])
            ->assertRedirect(route('journals.show', $journal));
        $this->assertSame('Diperbarui via PATCH.', $comment->fresh()->body);

        // Komentar yang disembunyikan moderator tidak dapat diedit lagi oleh pemiliknya
        $comment->forceFill(['moderation_status' => 'hidden'])->save();
        $this->actingAs($commentOwner)
            ->patch(route('comments.update', $comment), ['body' => 'Coba edit setelah hidden.'])
            ->assertForbidden();
        $this->assertSame('Diperbarui via PATCH.', $comment->fresh()->body);

        // Jika jurnal sasaran menjadi private/archived/hidden, komentar visible juga terkunci dari edit
        $comment->forceFill(['moderation_status' => 'visible'])->save();
        $journal->update(['visibility' => 'private']);

        $this->actingAs($commentOwner)
            ->patch(route('comments.update', $comment), ['body' => 'Coba edit di jurnal private.'])
            ->assertForbidden();
        $this->assertSame('Diperbarui via PATCH.', $comment->fresh()->body);
    }

    public function test_restricted_account_cannot_create_or_update_comments_but_can_view_visible_comments(): void
    {
        $author = $this->createUserWithRole('community_author', 'member');
        $restricted = $this->createUserWithRole('restricted_commenter', 'member', 'restricted');
        $journal = $this->createCommentableJournal($author, 'public');

        $existingOwnComment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $restricted->id,
            'body' => 'Komentar sebelum akun dibatasi.',
            'moderation_status' => 'visible',
        ]);

        $this->assertFalse($restricted->can('create', [Comment::class, $journal]));
        $this->assertFalse($restricted->can('update', $existingOwnComment));
        $this->assertTrue($restricted->can('view', $existingOwnComment));

        // Ditolak membuat komentar baru
        $this->actingAs($restricted)
            ->post(route('comments.store'), [
                'journal_entry_id' => $journal->id,
                'body' => 'Mencoba komentar saat restricted.',
            ])
            ->assertForbidden();

        // Ditolak mengubah komentar lamanya sendiri
        $this->actingAs($restricted)
            ->put(route('comments.update', $existingOwnComment), [
                'body' => 'Mencoba edit saat restricted.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('comments', 1);
        $this->assertSame('Komentar sebelum akun dibatasi.', $existingOwnComment->fresh()->body);
    }

    public function test_hard_delete_is_not_allowed_and_destroy_route_is_not_exposed(): void
    {
        $author = $this->createUserWithRole('no_delete_author', 'member');
        $journal = $this->createCommentableJournal($author, 'public');
        $comment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $author->id,
            'body' => 'Tidak boleh hard delete.',
            'moderation_status' => 'visible',
        ]);

        $this->assertFalse($author->can('delete', $comment));
        $this->assertFalse($author->can('restore', $comment));
        $this->assertFalse($author->can('forceDelete', $comment));

        $this->actingAs($author)
            ->delete("/comments/{$comment->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    public function test_active_session_turned_banned_or_suspended_cannot_store_or_update_comments(): void
    {
        $this->seed(RoleSeeder::class);
        $memberRole = Role::where('name', 'member')->firstOrFail();

        $author = $this->createUserWithRole('session_comment_author', 'member');
        $journal = $this->createCommentableJournal($author, 'public');

        $actor = User::factory()->create([
            'username' => 'session_comment_actor',
            'email' => 'session-comment@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'active',
        ]);
        $actor->roles()->attach($memberRole->id);

        // Login saat masih aktif dan buat komentar awal
        $this->post(route('login.store'), [
            'email' => 'session-comment@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        $this->post(route('comments.store'), [
            'journal_entry_id' => $journal->id,
            'body' => 'Komentar saat aktif.',
        ])->assertRedirect(route('journals.show', $journal));

        $comment = Comment::firstOrFail();

        // Status berubah menjadi banned saat sesi masih aktif -> store & update ditolak, sesi berakhir
        User::whereKey($actor->id)->update(['account_status' => 'banned']);

        $bannedStore = $this->post(route('comments.store'), [
            'journal_entry_id' => $journal->id,
            'body' => 'Komentar saat banned.',
        ]);
        $bannedStore->assertRedirect(route('login'));
        $bannedStore->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('url.intended'));
        $this->assertGuest();

        // Aktifkan kembali & login lagi lalu ubah status ke suspended
        User::whereKey($actor->id)->update(['account_status' => 'active']);
        $this->post(route('login.store'), [
            'email' => 'session-comment@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        User::whereKey($actor->id)->update([
            'account_status' => 'suspended',
            'suspended_until' => now()->addHours(2),
        ]);

        $suspendedUpdate = $this->patch(route('comments.update', $comment), [
            'body' => 'Edit saat suspended.',
        ]);
        $suspendedUpdate->assertRedirect(route('login'));
        $suspendedUpdate->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('url.intended'));
        $this->assertGuest();

        $this->assertDatabaseCount('comments', 1);
        $this->assertSame('Komentar saat aktif.', $comment->fresh()->body);
    }
}
