<?php

namespace Tests\Feature;

use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\ReflectionGoal;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2ValidationAuditTest extends TestCase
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
            'title' => 'Jurnal Uji Fase 2',
            'content_encrypted' => 'Isi refleksi uji.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ], $overrides));
    }

    public function test_update_visibility_uses_form_request_validation_and_ownership_checks(): void
    {
        $owner = $this->createUser('vis_owner', 'member');
        $other = $this->createUser('vis_other', 'member');
        $restricted = $this->createUser('vis_restricted', 'member', 'restricted');

        $journal = $this->createJournal($owner, ['visibility' => 'private']);
        $archived = $this->createJournal($owner, ['status' => 'archived']);
        $restrictedJournal = $this->createJournal($restricted, ['visibility' => 'private']);

        // Nilai visibility tidak valid ditolak dengan pesan validasi Indonesia
        $this->actingAs($owner)
            ->patch(route('journals.visibility', $journal), ['visibility' => 'hidden'])
            ->assertSessionHasErrors('visibility');

        // Non-pemilik dan jurnal arsip ditolak 403
        $this->actingAs($other)
            ->patch(route('journals.visibility', $journal), ['visibility' => 'public'])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('journals.visibility', $archived), ['visibility' => 'public'])
            ->assertForbidden();

        // Restricted user ditolak menaikkan ke public, tetap boleh mengatur private
        $this->actingAs($restricted)
            ->patch(route('journals.visibility', $restrictedJournal), ['visibility' => 'public'])
            ->assertForbidden();

        $this->actingAs($restricted)
            ->patch(route('journals.visibility', $restrictedJournal), ['visibility' => 'private'])
            ->assertRedirect(route('journals.show', $restrictedJournal));
    }

    public function test_duplicate_array_ids_and_whitespace_inputs_are_rejected(): void
    {
        $admin = $this->createUser('p2_admin', 'admin');
        $member = $this->createUser('p2_member', 'member');
        $memberRole = Role::firstOrCreate(['name' => 'member']);

        $tag = Tag::create(['name' => 'tenang', 'is_active' => true]);
        $journal = $this->createJournal($member);
        $goal = ReflectionGoal::create([
            'user_id' => $member->id,
            'title' => 'Tujuan Awal',
            'status' => 'active',
        ]);

        // Duplikat tag ID & journal_entry_ids dide-duplikasi aman tanpa melanggar unique constraint pivot
        $this->actingAs($member)
            ->post(route('journals.store'), [
                'title' => 'Jurnal Duplikat Tag',
                'content' => 'Konten valid.',
                'status' => 'draft',
                'visibility' => 'private',
                'tags' => [$tag->id, $tag->id],
            ])
            ->assertRedirect();
        $this->assertCount(1, JournalEntry::latest('id')->firstOrFail()->tags);

        $this->actingAs($member)
            ->post(route('goals.store'), [
                'title' => 'Tujuan Duplikat Jurnal',
                'journal_entry_ids' => [$journal->id, $journal->id],
            ])
            ->assertRedirect();
        $latestGoal = ReflectionGoal::latest('id')->firstOrFail();
        $this->assertCount(1, $latestGoal->journalEntries);

        $this->actingAs($member)
            ->patch(route('goals.update', $goal), [
                'journal_entry_ids' => [$journal->id, $journal->id],
            ])
            ->assertRedirect();
        $this->assertCount(1, $goal->fresh()->journalEntries);

        // Duplikat role_ids ditolak pada admin user role assignment
        $this->actingAs($admin)
            ->patch(route('admin.users.roles.update', $member), [
                'role_ids' => [$memberRole->id, $memberRole->id],
            ])
            ->assertSessionHasErrors('role_ids.1');

        // Input whitespace saja pada field required ditolak
        $this->actingAs($member)
            ->post(route('journals.store'), [
                'title' => '   ',
                'content' => '   ',
                'status' => 'draft',
                'visibility' => 'private',
            ])
            ->assertSessionHasErrors(['title', 'content']);

        $this->actingAs($admin)
            ->post(route('admin.tags.store'), ['name' => '   '])
            ->assertSessionHasErrors('name');
    }

    public function test_long_text_descriptions_and_moderation_edge_cases_are_handled_safely(): void
    {
        $admin = $this->createUser('p2_mod_admin', 'admin');
        $member = $this->createUser('p2_rep_member', 'member');
        $publicJournal = $this->createJournal($member, ['visibility' => 'public']);

        $longText = str_repeat('Deskripsi panjang laporan dan catatan moderasi. ', 60);

        // Kolom TEXT description menerima teks panjang sesuai skema
        $this->actingAs($member)
            ->post(route('reports.store'), [
                'journal_entry_id' => $publicJournal->id,
                'reason' => 'Pelanggaran pedoman',
                'description' => $longText,
            ])
            ->assertRedirect();

        $report = ContentReport::where('journal_entry_id', $publicJournal->id)->firstOrFail();
        $this->assertSame(trim($longText), $report->description);

        // Tanggal kedaluwarsa suspend di masa lalu ditolak; action_type tidak valid ditolak
        $this->actingAs($admin)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'suspend_user',
                'target_user_id' => $member->id,
                'expires_at' => now()->subMinute()->toDateTimeString(),
            ])
            ->assertSessionHasErrors('expires_at');

        $this->actingAs($admin)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'delete_user',
                'target_user_id' => $member->id,
            ])
            ->assertSessionHasErrors('action_type');

        // Self-moderation ditolak
        $this->actingAs($admin)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'warn_user',
                'target_user_id' => $admin->id,
            ])
            ->assertSessionHasErrors('target_user_id');

        // Notes panjang pada moderation action diterima bila valid, bersama empty target fields null
        $this->actingAs($admin)
            ->post(route('moderation.actions.store'), [
                'action_type' => 'warn_user',
                'target_user_id' => $member->id,
                'journal_entry_id' => null,
                'comment_id' => null,
                'expires_at' => null,
                'notes' => $longText,
            ])
            ->assertRedirect(route('moderation.actions.index'));
    }

    public function test_datatables_search_escapes_sql_like_wildcards(): void
    {
        $admin = $this->createUser('like_admin', 'admin');
        $this->createUser('normal_user', 'member', 'active');

        $response = $this->actingAs($admin)
            ->getJson(route('admin.users.index', [
                'draw' => 1,
                'columns' => [
                    ['data' => 'roles_list', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '%']],
                ],
            ]))
            ->assertOk();

        // Pencarian literal '%' pada roles_list tidak boleh cocok dengan role 'member' atau 'admin'
        $this->assertCount(0, $response->json('data'));
    }

    public function test_settings_allows_clearing_bio_and_rejects_empty_payload_and_google_callback_redirects_safely(): void
    {
        $member = $this->createUser('p2_settings_user', 'member');
        $member->update(['bio' => 'Bio lama.']);

        // Payload kosong ditolak
        $this->actingAs($member)
            ->patch(route('settings.recall.update'), [])
            ->assertSessionHasErrors('journal_recall_notifications_enabled');

        // Mengosongkan bio menjadi null diterima tanpa error required_without_all
        $this->actingAs($member)
            ->patch(route('settings.recall.update'), ['bio' => null])
            ->assertRedirect(route('settings.recall.edit'));
        $this->assertNull($member->fresh()->bio);

        // Callback Google tanpa state diarahkan aman kembali ke settings.recall.edit
        $this->actingAs($member)
            ->get(route('settings.google.callback', ['code' => 'only-code']))
            ->assertRedirect(route('settings.recall.edit'))
            ->assertSessionHasErrors('state');
    }
}
