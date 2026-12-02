<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\ReflectionGoal;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ReflectionGoalTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username, string $accountStatus = 'active'): User
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
        ]);
        $user->roles()->attach($memberRole->id);

        return $user;
    }

    private function createJournal(User $owner, array $overrides = []): JournalEntry
    {
        return JournalEntry::forceCreate(array_merge([
            'user_id' => $owner->id,
            'title' => 'Catatan Harian',
            'content_encrypted' => 'Isi refleksi harian.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ], $overrides));
    }

    public function test_member_can_crud_archive_reflection_goals_and_sync_pivots(): void
    {
        $this->assertFalse(Route::has('goals.destroy'));

        $member = $this->createMember('goal_owner');
        $otherMember = $this->createMember('goal_stranger');
        $ownJournal = $this->createJournal($member);

        $this->actingAs($member)
            ->get(route('goals.index'))
            ->assertOk()
            ->assertViewIs('users.tujuan-pertumbuhan');

        $this->actingAs($member)
            ->get(route('goals.create'))
            ->assertOk()
            ->assertViewIs('users.tujuan-baru');

        // Spoofing user_id atau status dari klien tetap menghasilkan milik pengguna login dan status active
        $storeResponse = $this->actingAs($member)->post(route('goals.store'), [
            'user_id' => $otherMember->id,
            'status' => 'completed',
            'title' => 'Menulis 3x seminggu',
            'description' => 'Fokus pada regulasi emosi.',
            'target_date' => '2026-12-31',
            'journal_entry_ids' => [$ownJournal->id],
        ]);

        $goal = ReflectionGoal::where('user_id', $member->id)->firstOrFail();
        $storeResponse->assertRedirect(route('goals.show', $goal));
        $this->assertSame($member->id, $goal->user_id);
        $this->assertSame('active', $goal->status);
        $this->assertTrue($goal->journalEntries->contains($ownJournal));

        $this->actingAs($member)
            ->get(route('goals.show', $goal))
            ->assertOk()
            ->assertViewIs('users.tujuan-detail');

        $this->actingAs($member)
            ->get(route('goals.edit', $goal))
            ->assertOk()
            ->assertViewIs('users.tujuan-edit');

        // PATCH tanpa journal_entry_ids mempertahankan relasi jurnal yang sudah terhubung
        $this->actingAs($member)
            ->patch(route('goals.update', $goal), [
                'status' => 'completed',
            ])
            ->assertRedirect(route('goals.show', $goal));

        $goal->refresh();
        $this->assertSame('completed', $goal->status);
        $this->assertSame('Menulis 3x seminggu', $goal->title);
        $this->assertCount(1, $goal->journalEntries);

        // PATCH dengan array kosong eksplisit melepaskan relasi jurnal
        $this->actingAs($member)
            ->patch(route('goals.update', $goal), [
                'journal_entry_ids' => [],
            ])
            ->assertRedirect(route('goals.show', $goal));

        $this->assertCount(0, $goal->fresh()->journalEntries);

        // Arsipkan goal (tanpa hard-delete)
        $this->actingAs($member)
            ->patch(route('goals.archive', $goal))
            ->assertRedirect(route('goals.index'));

        $this->assertSame('archived', $goal->fresh()->status);
    }

    public function test_invalid_status_and_other_user_resources_are_rejected(): void
    {
        $owner = $this->createMember('owner_goal');
        $other = $this->createMember('other_goal');

        $goal = ReflectionGoal::create([
            'user_id' => $owner->id,
            'title' => 'Target Pribadi',
            'status' => 'active',
        ]);
        $ownerJournal = $this->createJournal($owner);

        $this->actingAs($owner)
            ->patch(route('goals.update', $goal), ['status' => 'paused'])
            ->assertSessionHasErrors('status');

        $this->actingAs($other)->get(route('goals.show', $goal))->assertForbidden();
        $this->actingAs($other)->get(route('goals.edit', $goal))->assertForbidden();
        $this->actingAs($other)->patch(route('goals.update', $goal), ['status' => 'completed'])->assertForbidden();
        $this->actingAs($other)->patch(route('goals.archive', $goal))->assertForbidden();

        $this->actingAs($other)
            ->post(route('goals.store'), [
                'title' => 'Coba kaitkan jurnal orang lain',
                'journal_entry_ids' => [$ownerJournal->id],
            ])
            ->assertSessionHasErrors('journal_entry_ids.0');
    }

    public function test_restricted_member_can_manage_own_goals_while_banned_is_blocked(): void
    {
        $restricted = $this->createMember('restricted_goal', 'restricted');
        $this->actingAs($restricted)
            ->post(route('goals.store'), ['title' => 'Tetap refleksi mandiri'])
            ->assertRedirect();

        $banned = $this->createMember('banned_goal', 'banned');
        $this->actingAs($banned)
            ->get(route('goals.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
