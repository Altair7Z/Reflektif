<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\JournalFollowup;
use App\Models\ModerationAction;
use App\Models\ReflectionGoal;
use App\Models\ReflectionPrompt;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Phase4IntegrationAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $username, string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create(['username' => $username]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_catatan_view_uses_registered_route_names_and_escapes_user_content(): void
    {
        $owner = $this->createUserWithRole('catatan_owner', 'member');
        $prompt = ReflectionPrompt::create([
            'title' => '<script>alert("prompt")</script>',
            'question' => 'Pertanyaan?',
            'topic' => 'cbt',
            'is_active' => true,
        ]);
        $tag = Tag::create([
            'name' => '<b>tag-xss</b>',
            'is_active' => true,
        ]);

        $journal = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => '<script>alert("xss")</script>',
            'content_encrypted' => 'Isi rahasia.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(31),
            'recall_pending_at' => now()->subHour(),
            'moderation_status' => 'visible',
        ]);
        $journal->tags()->attach($tag->id);

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee(route('goals.index'), false);
        $response->assertSee(route('journals.recall.index'), false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertDontSee('<script>alert("prompt")</script>', false);
        $response->assertDontSee('<b>tag-xss</b>', false);
    }

    public function test_laravel_13_redirect_to_route_attribute_works_on_google_callback_validation_failure(): void
    {
        $member = $this->createUserWithRole('oauth_attr_user', 'member');

        $this->actingAs($member)
            ->get(route('settings.google.callback'))
            ->assertRedirect(route('settings.recall.edit'))
            ->assertSessionHasErrors('state');
    }

    public function test_all_primary_member_moderation_and_admin_endpoints_run_without_lazy_loading_violations(): void
    {
        $member = $this->createUserWithRole('eager_member', 'member');
        $moderator = $this->createUserWithRole('eager_mod', 'moderator');
        $admin = $this->createUserWithRole('eager_admin', 'admin');

        $prompt = ReflectionPrompt::create([
            'title' => 'Prompt Stabil',
            'question' => 'Apa hal kecil yang berjalan baik hari ini?',
            'topic' => 'mindfulness',
            'is_active' => true,
        ]);
        $tag = Tag::create(['name' => 'stabil', 'is_active' => true]);

        $journal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => 'Jurnal Uji Eager Loading',
            'content_encrypted' => 'Konten aman.',
            'status' => 'published',
            'visibility' => 'public',
            'published_at' => now()->subDays(35),
            'last_owner_opened_at' => now()->subDays(35),
            'recall_pending_at' => now()->subDay(),
            'moderation_status' => 'visible',
        ]);
        $journal->tags()->attach($tag->id);

        JournalFollowup::create([
            'journal_entry_id' => $journal->id,
            'body' => 'Tindak lanjut stabil.',
            'energy_score' => 3,
        ]);

        Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $member->id,
            'body' => 'Komentar aman.',
            'moderation_status' => 'visible',
        ]);

        $goal = ReflectionGoal::create([
            'user_id' => $member->id,
            'title' => 'Tujuan Mingguan',
            'status' => 'active',
        ]);
        $goal->journalEntries()->attach($journal->id);

        $report = ContentReport::create([
            'reporter_id' => $member->id,
            'journal_entry_id' => $journal->id,
            'reason' => 'spam',
            'status' => 'in_review',
            'assigned_moderator_id' => $moderator->id,
        ]);

        ModerationAction::create([
            'report_id' => $report->id,
            'actor_user_id' => $moderator->id,
            'target_user_id' => $member->id,
            'action_type' => 'warn_user',
            'notes' => 'Peringatan uji.',
        ]);

        Model::preventLazyLoading();

        try {
            $this->actingAs($member)->get(route('dashboard'))->assertOk();
            $this->actingAs($member)->get(route('journals.index'))->assertOk();
            $this->actingAs($member)->get(route('journals.create'))->assertOk();
            $this->actingAs($member)->get(route('journals.show', $journal))->assertOk();
            $this->actingAs($member)->get(route('journals.edit', $journal))->assertOk();
            $this->actingAs($member)->get(route('journals.recall.index'))->assertOk();
            $this->actingAs($member)->get(route('journals.ai-interactions.index', $journal))->assertOk();
            $this->actingAs($member)->get(route('goals.index'))->assertOk();
            $this->actingAs($member)->get(route('goals.show', $goal))->assertOk();
            $this->actingAs($member)->get(route('goals.edit', $goal))->assertOk();
            $this->actingAs($member)->get(route('settings.recall.edit'))->assertOk();
            $this->actingAs($member)->get(route('settings.google.show'))->assertOk();

            $this->actingAs($moderator)->get(route('moderation.reports.index', ['draw' => 1]))->assertOk();
            $this->actingAs($moderator)->get(route('moderation.reports.show', $report))->assertOk();
            $this->actingAs($moderator)->get(route('moderation.actions.index'))->assertOk();

            $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
            $this->actingAs($admin)->get(route('admin.users.index', ['draw' => 1]))->assertOk();
            $this->actingAs($admin)->get(route('admin.users.show', $member))->assertOk();
            $this->actingAs($admin)->get(route('admin.prompts.index'))->assertOk();
            $this->actingAs($admin)->get(route('admin.tags.index'))->assertOk();
        } finally {
            Model::preventLazyLoading(false);
        }

        // Pastikan route publik dasar & tidak adanya delete route keras terverifikasi
        $this->assertTrue(Route::has('home'));
        $this->assertFalse(Route::has('journals.destroy'));
        $this->assertFalse(Route::has('comments.destroy'));
        $this->assertFalse(Route::has('goals.destroy'));
        $this->assertFalse(Route::has('moderation.actions.destroy'));
    }
}
