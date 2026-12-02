<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\JournalFollowup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalFollowupTest extends TestCase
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

    public function test_owner_can_add_followup_with_valid_energy_score_between_minus_5_and_5(): void
    {
        $owner = $this->createMember('followup_owner');
        $journal = $this->createJournal($owner);

        $this->actingAs($owner)
            ->post(route('journals.followups.store', $journal), [
                'body' => 'Setelah istirahat, perasaan lebih stabil.',
                'energy_score' => -2,
            ])
            ->assertRedirect(route('journals.show', $journal));

        $followup = JournalFollowup::where('journal_entry_id', $journal->id)->firstOrFail();
        $this->assertSame(-2, $followup->energy_score);

        $this->actingAs($owner)
            ->post(route('journals.followups.store', $journal), [
                'body' => 'Lanjutan dengan energi positif.',
                'energy_score' => 5,
            ])
            ->assertRedirect(route('journals.show', $journal));

        $this->assertDatabaseCount('journal_followups', 2);
    }

    public function test_energy_score_outside_minus_5_to_5_is_rejected(): void
    {
        $owner = $this->createMember('followup_energy');
        $journal = $this->createJournal($owner);

        $this->actingAs($owner)
            ->post(route('journals.followups.store', $journal), [
                'body' => 'Skor di atas 5 tidak sah.',
                'energy_score' => 6,
            ])
            ->assertSessionHasErrors('energy_score');

        $this->actingAs($owner)
            ->post(route('journals.followups.store', $journal), [
                'body' => 'Skor di bawah -5 tidak sah.',
                'energy_score' => -6,
            ])
            ->assertSessionHasErrors('energy_score');
    }

    public function test_non_owner_cannot_create_or_view_followups_and_archived_journal_is_blocked(): void
    {
        $owner = $this->createMember('followup_real_owner');
        $other = $this->createMember('followup_intruder');
        $journal = $this->createJournal($owner, [
            'visibility' => 'public',
        ]);
        JournalFollowup::create([
            'journal_entry_id' => $journal->id,
            'body' => 'Refleksi tindak lanjut rahasia.',
            'energy_score' => 3,
        ]);

        $this->actingAs($other)
            ->post(route('journals.followups.store', $journal), ['body' => 'Menyusup'])
            ->assertForbidden();

        $otherViewResponse = $this->actingAs($other)
            ->get(route('journals.show', $journal))
            ->assertOk();
        $this->assertFalse($otherViewResponse->viewData('journalEntry')->relationLoaded('followups'));

        $archived = $this->createJournal($owner, ['status' => 'archived']);
        $this->actingAs($owner)
            ->post(route('journals.followups.store', $archived), ['body' => 'Tambah ke arsip'])
            ->assertForbidden();
    }
}
