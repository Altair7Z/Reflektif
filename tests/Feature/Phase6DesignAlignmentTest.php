<?php

namespace Tests\Feature;

use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\ModerationAction;
use App\Models\ReflectionGoal;
use App\Models\ReflectionPrompt;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Phase6DesignAlignmentTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $username, string $roleName, string $status = 'active', array $overrides = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create(array_merge([
            'username' => $username,
            'account_status' => $status,
        ], $overrides));
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_public_garden_and_author_profile_enforce_visibility_and_escape_html(): void
    {
        $author = $this->createUserWithRole('pg_author', 'member', 'active', [
            'name' => '<script>alert("author")</script> Penulis',
            'bio' => 'Bio <b>penulis</b> publik.',
        ]);
        $viewer = $this->createUserWithRole('pg_viewer', 'member');

        $prompt = ReflectionPrompt::create([
            'title' => 'Kesadaran Harian',
            'question' => 'Apa pelajaran hari ini?',
            'topic' => 'mindfulness',
            'is_active' => true,
        ]);
        $tag = Tag::create(['name' => 'stoik', 'is_active' => true]);

        $publicJournal = JournalEntry::forceCreate([
            'user_id' => $author->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => '<b>Jurnal Publik XSS</b>',
            'content_encrypted' => 'Isi jurnal publik aman.',
            'status' => 'published',
            'visibility' => 'public',
            'energy_score' => 3,
            'published_at' => now()->subHour(),
            'moderation_status' => 'visible',
        ]);
        $publicJournal->tags()->attach($tag->id);

        $communityJournal = JournalEntry::forceCreate([
            'user_id' => $author->id,
            'title' => 'Jurnal Khusus Komunitas',
            'content_encrypted' => 'Hanya untuk member login.',
            'status' => 'published',
            'visibility' => 'community',
            'published_at' => now()->subHours(2),
            'moderation_status' => 'visible',
        ]);

        $privateJournal = JournalEntry::forceCreate([
            'user_id' => $author->id,
            'title' => 'Jurnal Privat Rahasia',
            'content_encrypted' => 'Tidak boleh bocor.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ]);

        $hiddenPublicJournal = JournalEntry::forceCreate([
            'user_id' => $author->id,
            'title' => 'Jurnal Publik Disembunyikan',
            'content_encrypted' => 'Disembunyikan moderator.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'hidden',
        ]);

        Model::preventLazyLoading();

        try {
            // Tamu hanya melihat public visible dan HTML di-escape
            $homeResponse = $this->get(route('home'))->assertOk()->assertViewIs('home');
            $homeResponse->assertSee('assets/css/reflektif.css', false);
            $homeResponse->assertDontSee('@vite', false);
            $homeResponse->assertDontSee('<b>Jurnal Publik XSS</b>', false);
            $homeResponse->assertDontSee('Jurnal Khusus Komunitas', false);

            $guestGarden = $this->get(route('public-garden', ['topik' => 'mindfulness', 'tag' => 'stoik']))->assertOk();
            $guestGarden->assertSee('&lt;b&gt;Jurnal Publik XSS&lt;/b&gt;', false);
            $guestGarden->assertDontSee('Jurnal Khusus Komunitas', false);
            $guestGarden->assertDontSee('Jurnal Privat Rahasia', false);
            $guestGarden->assertDontSee('Jurnal Publik Disembunyikan', false);

            $this->get(route('public-garden.show', $publicJournal))->assertOk();
            $this->get(route('public-garden.show', $communityJournal))->assertNotFound();
            $this->get(route('public-garden.show', $privateJournal))->assertNotFound();
            $this->get(route('public-garden.show', $hiddenPublicJournal))->assertNotFound();

            // Profil penulis hanya menampilkan public visible bagi tamu
            $profileGuest = $this->get(route('profil-penulis-guest', ['username' => $author->username]))->assertOk();
            $profileGuest->assertDontSee('<script>alert("author")</script>', false);
            $profileGuest->assertDontSee('Jurnal Khusus Komunitas', false);

            // Member terautentikasi dapat melihat jurnal community di Public Garden
            $memberGarden = $this->actingAs($viewer)->get(route('public-garden'))->assertOk();
            $memberGarden->assertSee('Jurnal Khusus Komunitas', false);
            $this->actingAs($viewer)->get(route('public-garden.show', $communityJournal))->assertOk();
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_member_can_update_password_and_link_multiple_goals_to_journal(): void
    {
        $member = $this->createUserWithRole('pw_goal_member', 'member', 'active', [
            'password' => 'OldPassword123!',
        ]);
        $otherMember = $this->createUserWithRole('pw_goal_other', 'member');

        // Ubah password dengan current_password salah ditolak
        $this->actingAs($member)
            ->put(route('settings.password.update'), [
                'current_password' => 'WrongPassword!',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertSessionHasErrors('current_password');

        // Ubah password dengan current_password valid berhasil
        $this->actingAs($member)
            ->put(route('settings.password.update'), [
                'current_password' => 'OldPassword123!',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertRedirect(route('settings.recall.edit'));

        $this->assertTrue(Hash::check('NewPassword123!', $member->fresh()->password));

        // Tautkan beberapa tujuan milik sendiri saat simpan/edit jurnal
        $goalA = ReflectionGoal::create(['user_id' => $member->id, 'title' => 'Tujuan A', 'status' => 'active']);
        $goalB = ReflectionGoal::create(['user_id' => $member->id, 'title' => 'Tujuan B', 'status' => 'completed']);
        $archivedGoal = ReflectionGoal::create(['user_id' => $member->id, 'title' => 'Tujuan Arsip', 'status' => 'archived']);
        $othersGoal = ReflectionGoal::create(['user_id' => $otherMember->id, 'title' => 'Tujuan Lain', 'status' => 'active']);

        $this->actingAs($member)
            ->post(route('journals.store'), [
                'title' => 'Jurnal Multi Tujuan',
                'content' => 'Isi jurnal.',
                'status' => 'draft',
                'visibility' => 'private',
                'goals' => [$archivedGoal->id],
            ])
            ->assertSessionHasErrors('goals.0');

        $this->actingAs($member)
            ->post(route('journals.store'), [
                'title' => 'Jurnal Multi Tujuan',
                'content' => 'Isi jurnal.',
                'status' => 'draft',
                'visibility' => 'private',
                'goals' => [$othersGoal->id],
            ])
            ->assertSessionHasErrors('goals.0');

        $this->actingAs($member)
            ->post(route('journals.store'), [
                'title' => 'Jurnal Multi Tujuan',
                'content' => 'Isi jurnal.',
                'status' => 'draft',
                'visibility' => 'private',
                'goals' => [$goalA->id, $goalB->id],
            ])
            ->assertRedirect();

        $entry = JournalEntry::where('user_id', $member->id)->firstOrFail();
        $this->assertEqualsCanonicalizing([$goalA->id, $goalB->id], $entry->goals()->pluck('reflection_goals.id')->all());
    }

    public function test_moderation_unassign_and_admin_purge_unused_inactive_enforce_safeguards(): void
    {
        $this->assertFalse(Route::has('admin.prompts.destroy'));
        $this->assertFalse(Route::has('admin.tags.destroy'));

        $admin = $this->createUserWithRole('p6_admin', 'admin');
        $modA = $this->createUserWithRole('p6_mod_a', 'moderator');
        $modB = $this->createUserWithRole('p6_mod_b', 'moderator');
        $member = $this->createUserWithRole('p6_member', 'member');

        $journal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'title' => 'Jurnal Moderasi P6',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ]);

        $report = ContentReport::create([
            'reporter_id' => $member->id,
            'journal_entry_id' => $journal->id,
            'reason' => 'Spam',
            'status' => 'in_review',
            'assigned_moderator_id' => $modA->id,
        ]);

        // Moderator B dilarang melepas penugasan laporan Moderator A
        $this->actingAs($modB)
            ->patch(route('moderation.reports.unassign', $report))
            ->assertForbidden();

        // Moderator A boleh melepas penugasan laporannya sendiri
        $this->actingAs($modA)
            ->patch(route('moderation.reports.unassign', $report))
            ->assertRedirect(route('moderation.reports.show', $report));

        $this->assertNull($report->fresh()->assigned_moderator_id);
        $this->assertSame(0, ModerationAction::count());

        // Purge prompt & tag hanya diizinkan bila nonaktif DAN belum dipakai jurnal
        $activePrompt = ReflectionPrompt::create(['title' => 'Aktif', 'question' => 'Q?', 'topic' => 'belajar', 'is_active' => true]);
        $usedInactivePrompt = ReflectionPrompt::create(['title' => 'Dipakai', 'question' => 'Q?', 'topic' => 'belajar', 'is_active' => false]);
        $unusedInactivePrompt = ReflectionPrompt::create(['title' => 'Kosong', 'question' => 'Q?', 'topic' => 'belajar', 'is_active' => false]);

        $journal->update(['reflection_prompt_id' => $usedInactivePrompt->id]);

        $this->actingAs($admin)->delete(route('admin.prompts.purge', $activePrompt))->assertSessionHasErrors('prompt');
        $this->actingAs($admin)->delete(route('admin.prompts.purge', $usedInactivePrompt))->assertSessionHasErrors('prompt');
        $this->actingAs($admin)->delete(route('admin.prompts.purge', $unusedInactivePrompt))->assertRedirect(route('admin.prompts.index'));
        $this->assertDatabaseMissing('reflection_prompts', ['id' => $unusedInactivePrompt->id]);

        $activeTag = Tag::create(['name' => 'tag-aktif', 'is_active' => true]);
        $usedInactiveTag = Tag::create(['name' => 'tag-dipakai', 'is_active' => false]);
        $unusedInactiveTag = Tag::create(['name' => 'tag-kosong', 'is_active' => false]);

        $journal->tags()->attach($usedInactiveTag->id);

        $this->actingAs($admin)->delete(route('admin.tags.purge', $activeTag))->assertSessionHasErrors('tag');
        $this->actingAs($admin)->delete(route('admin.tags.purge', $usedInactiveTag))->assertSessionHasErrors('tag');
        $this->actingAs($admin)->delete(route('admin.tags.purge', $unusedInactiveTag))->assertRedirect(route('admin.tags.index'));
        $this->assertDatabaseMissing('tags', ['id' => $unusedInactiveTag->id]);
    }

    public function test_all_bootstrap_views_render_without_tailwind_vite_or_lazy_loading_violations(): void
    {
        $admin = $this->createUserWithRole('render_admin', 'admin');
        $moderator = $this->createUserWithRole('render_mod', 'moderator');
        $member = $this->createUserWithRole('render_member', 'member');

        $prompt = ReflectionPrompt::create(['title' => 'Prompt Uji', 'question' => 'Pertanyaan?', 'topic' => 'syukur', 'is_active' => true]);
        $tag = Tag::create(['name' => 'uji-render', 'is_active' => true]);
        $journal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => 'Jurnal Uji Render',
            'content_encrypted' => 'Konten.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ]);
        $goal = ReflectionGoal::create(['user_id' => $member->id, 'title' => 'Goal Render', 'status' => 'active']);
        $report = ContentReport::create([
            'reporter_id' => $member->id,
            'journal_entry_id' => $journal->id,
            'reason' => 'Spam',
            'status' => 'pending',
        ]);

        Model::preventLazyLoading();

        try {
            $memberPages = [
                $this->actingAs($member)->get(route('dashboard')),
                $this->actingAs($member)->get(route('journals.index')),
                $this->actingAs($member)->get(route('goals.create')),
                $this->actingAs($member)->get(route('goals.show', $goal)),
                $this->actingAs($member)->get(route('goals.edit', $goal)),
                $this->actingAs($member)->get(route('settings.recall.edit')),
            ];

            foreach ($memberPages as $resp) {
                $resp->assertOk();
                $resp->assertSee('bootstrap@5.3.3', false);
                $resp->assertSee('assets/css/reflektif.css', false);
                $resp->assertDontSee('@vite', false);
            }

            $modPages = [
                $this->actingAs($moderator)->get(route('moderation.reports.index')),
                $this->actingAs($moderator)->get(route('moderation.reports.show', $report)),
                $this->actingAs($moderator)->get(route('moderation.actions.index')),
            ];
            foreach ($modPages as $resp) {
                $resp->assertOk();
                $resp->assertSee('bootstrap@5.3.3', false);
            }

            $adminPages = [
                $this->actingAs($admin)->get(route('admin.dashboard')),
                $this->actingAs($admin)->get(route('admin.users.index')),
                $this->actingAs($admin)->get(route('moderation.reports.index')),
                $this->actingAs($admin)->get(route('moderation.reports.index', ['target_type' => 'comment'])),
                $this->actingAs($admin)->get(route('admin.prompts.index')),
                $this->actingAs($admin)->get(route('admin.prompts.create')),
                $this->actingAs($admin)->get(route('admin.prompts.edit', $prompt)),
                $this->actingAs($admin)->get(route('admin.tags.index')),
                $this->actingAs($admin)->get(route('admin.tags.create')),
                $this->actingAs($admin)->get(route('admin.tags.edit', $tag)),
            ];
            foreach ($adminPages as $resp) {
                $resp->assertOk();
                $resp->assertSee('bootstrap@5.3.3', false);
                $resp->assertDontSee('@vite', false);
            }
        } finally {
            Model::preventLazyLoading(false);
        }
    }
}
