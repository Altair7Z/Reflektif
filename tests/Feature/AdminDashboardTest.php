<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_accessing_admin_dashboard(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertRedirect(route('login'));
    }

    public function test_non_admin_user_receives_forbidden_on_admin_dashboard(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $member = User::factory()->create(['username' => 'member_biasa']);
        $member->roles()->attach($memberRole->id);

        $response = $this->actingAs($member)->get(route('admin.dashboard'));

        $response->assertForbidden();
    }

    public function test_restricted_admin_receives_forbidden_on_admin_dashboard(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $restrictedAdmin = User::factory()->create([
            'username' => 'admin_restricted',
            'account_status' => 'restricted',
        ]);
        $restrictedAdmin->roles()->attach($adminRole->id);

        $this->actingAs($restrictedAdmin)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_dashboard_returns_schema_backed_stats_and_report_chart_aggregates(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $memberRole = Role::firstOrCreate(['name' => 'member']);

        $admin = User::factory()->create(['username' => 'admin_utama']);
        $admin->roles()->attach($adminRole->id);

        $member = User::factory()->create(['username' => 'member_penulis']);
        $member->roles()->attach($memberRole->id);

        $visibleJournal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'title' => 'Jurnal Publik',
            'content_encrypted' => 'Konten aman.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ]);

        $hiddenJournal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'title' => 'Jurnal Disembunyikan',
            'content_encrypted' => 'Konten disembunyikan.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'hidden',
        ]);

        $hiddenComment = Comment::forceCreate([
            'journal_entry_id' => $visibleJournal->id,
            'user_id' => $member->id,
            'body' => 'Komentar disembunyikan.',
            'moderation_status' => 'hidden',
        ]);

        ContentReport::create([
            'reporter_id' => $admin->id,
            'journal_entry_id' => $visibleJournal->id,
            'reason' => 'spam',
            'status' => 'pending',
        ]);

        ContentReport::create([
            'reporter_id' => $admin->id,
            'journal_entry_id' => $hiddenJournal->id,
            'reason' => 'inappropriate',
            'status' => 'in_review',
        ]);

        ContentReport::create([
            'reporter_id' => $admin->id,
            'comment_id' => $hiddenComment->id,
            'reason' => 'harassment',
            'status' => 'resolved',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertViewIs('admin.dashboard');

        $this->assertSame([
            'total_users' => 2,
            'pending_reports' => 1,
            'in_review_reports' => 1,
            'total_journals' => 2,
            'hidden_journals' => 1,
            'hidden_comments' => 1,
        ], $response->viewData('stats'));

        $this->assertSame([
            'labels' => ['Pending', 'In Review', 'Resolved', 'Rejected'],
            'series' => [1, 1, 1, 0],
        ], $response->viewData('reportStatusChart'));
    }
}
