<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\ReflectionGoal;
use App\Models\ReflectionPrompt;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function createMemberUser(string $username, bool $recallEnabled = true): User
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => $username,
            'journal_recall_notifications_enabled' => $recallEnabled,
        ]);
        $user->roles()->attach($memberRole->id);

        return $user;
    }

    public function test_guest_is_redirected_to_login_when_accessing_dashboard(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_user_without_member_role_cannot_access_member_dashboard(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminOnlyUser = User::factory()->create([
            'username' => 'admin_only',
        ]);
        $adminOnlyUser->roles()->attach($adminRole->id);

        $response = $this->actingAs($adminOnlyUser)->get(route('dashboard'));

        $response->assertForbidden();
    }

    public function test_member_dashboard_displays_only_owned_journals_eligible_recall_and_accurate_stats(): void
    {
        $owner = $this->createMemberUser('owner_user', true);
        $otherUser = $this->createMemberUser('other_user', true);

        $prompt = ReflectionPrompt::create([
            'title' => 'Refleksi Harian',
            'question' => 'Apa hal kecil yang Anda syukuri hari ini?',
            'topic' => 'gratitude',
            'is_active' => true,
        ]);

        $inactiveTag = Tag::create([
            'name' => 'arsip-tag',
            'is_active' => false,
        ]);

        // 1. Jurnal published & visible yang 35 hari tidak dibuka (bulan lalu)
        $eligibleJournal = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => 'Jurnal Lama Layak Recall',
            'content_encrypted' => 'Isi jurnal pribadi yang terenkripsi.',
            'status' => 'published',
            'visibility' => 'private',
            'energy_score' => 2,
            'published_at' => now()->subDays(45),
            'last_owner_opened_at' => now()->subDays(35),
            'moderation_status' => 'visible',
        ]);
        $eligibleJournal->forceFill(['created_at' => now()->subMonth()])->save();
        $eligibleJournal->tags()->attach($inactiveTag->id);

        // 2. Jurnal baru dibuka kemarin (tidak masuk recall)
        $recentJournal = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Baru Dibuka Kemarin',
            'content_encrypted' => 'Isi jurnal baru.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDay(),
            'moderation_status' => 'visible',
        ]);

        // 3. Jurnal published & visible dengan recall_pending_at aktif meski baru dibuka pemilik
        $pendingRecallOpenedRecently = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Dalam Siklus Recall Pending',
            'content_encrypted' => 'Isi jurnal pending recall.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now(),
            'recall_pending_at' => now()->subDays(2),
            'moderation_status' => 'visible',
        ]);

        // 4. Draft yang memiliki recall_pending_at (TIDAK boleh lolos ke daftar recall)
        $draftWithPendingRecall = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Draft Dengan Recall Pending',
            'content_encrypted' => 'Draft.',
            'status' => 'draft',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(40),
            'recall_pending_at' => now()->subDays(1),
            'moderation_status' => 'visible',
        ]);

        // 5. Jurnal hidden yang memiliki recall_pending_at (TIDAK boleh lolos ke daftar recall)
        $hiddenWithPendingRecall = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Hidden Dengan Recall Pending',
            'content_encrypted' => 'Hidden.',
            'status' => 'published',
            'visibility' => 'public',
            'last_owner_opened_at' => now()->subDays(40),
            'recall_pending_at' => now()->subDays(1),
            'moderation_status' => 'hidden',
        ]);

        // 6. Jurnal milik pengguna lain (TIDAK boleh bocor)
        $otherUsersJournal = JournalEntry::forceCreate([
            'user_id' => $otherUser->id,
            'title' => 'Jurnal Rahasia Pengguna Lain',
            'content_encrypted' => 'Rahasia orang lain.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(40),
            'recall_pending_at' => now()->subDays(1),
            'moderation_status' => 'visible',
        ]);

        ReflectionGoal::create([
            'user_id' => $owner->id,
            'title' => 'Menulis Konsisten',
            'status' => 'active',
        ]);

        ReflectionGoal::create([
            'user_id' => $owner->id,
            'title' => 'Tujuan Selesai',
            'status' => 'completed',
        ]);

        ReflectionGoal::create([
            'user_id' => $otherUser->id,
            'title' => 'Tujuan Orang Lain',
            'status' => 'active',
        ]);

        $originalOpenedAt = $eligibleJournal->last_owner_opened_at->toDateTimeString();

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewIs('users.beranda');

        $journals = $response->viewData('journals');
        $this->assertTrue($journals->contains('id', $eligibleJournal->id));
        $this->assertTrue($journals->contains('id', $recentJournal->id));
        $this->assertFalse($journals->contains('id', $otherUsersJournal->id));

        $recallCollection = $response->viewData('recallEligibleJournals');
        $this->assertTrue($recallCollection->contains('id', $eligibleJournal->id));
        $this->assertTrue($recallCollection->contains('id', $pendingRecallOpenedRecently->id));
        $this->assertFalse($recallCollection->contains('id', $recentJournal->id));
        $this->assertFalse($recallCollection->contains('id', $draftWithPendingRecall->id));
        $this->assertFalse($recallCollection->contains('id', $hiddenWithPendingRecall->id));
        $this->assertFalse($recallCollection->contains('id', $otherUsersJournal->id));

        // Pastikan statistik konsisten dengan definisi server dan terisolasi per pemilik
        $this->assertSame([
            'total_journals' => 5,
            'journals_this_month' => 4,
            'active_goals' => 1,
        ], $response->viewData('stats'));

        // Pastikan membuka dashboard tidak memperbarui last_owner_opened_at
        $this->assertSame(
            $originalOpenedAt,
            $eligibleJournal->fresh()->last_owner_opened_at->toDateTimeString()
        );
    }

    public function test_recall_list_is_hidden_when_notifications_disabled(): void
    {
        $owner = $this->createMemberUser('silent_user', false);

        JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Lama Tidak Ditampilkan di Recall',
            'content_encrypted' => 'Konten jurnal.',
            'status' => 'published',
            'visibility' => 'private',
            'last_owner_opened_at' => now()->subDays(45),
            'recall_pending_at' => now()->subDays(1),
            'moderation_status' => 'visible',
        ]);

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('recallNotificationsEnabled', false);
        $this->assertCount(0, $response->viewData('recallEligibleJournals'));
    }
}
