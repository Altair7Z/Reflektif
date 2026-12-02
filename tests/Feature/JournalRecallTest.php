<?php

namespace Tests\Feature;

use App\Models\AiInteraction;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JournalRecallTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username, string $accountStatus = 'active', bool $notifications = true): User
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
            'journal_recall_notifications_enabled' => $notifications,
        ]);
        $user->roles()->attach($memberRole->id);

        return $user;
    }

    private function createJournal(User $owner, array $overrides = []): JournalEntry
    {
        return JournalEntry::forceCreate(array_merge([
            'user_id' => $owner->id,
            'title' => 'Jurnal Recall Uji',
            'content_encrypted' => 'Refleksi mendalam empat minggu lalu.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
            'last_owner_opened_at' => now()->subDays(31),
        ], $overrides));
    }

    public function test_opening_recall_page_never_calls_ai_provider_and_lists_only_eligible_published_visible_journals(): void
    {
        Http::fake();
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/completions',
            'api_key' => 'test-ai-key',
            'model' => 'server-recap-model',
        ]);

        $owner = $this->createMember('recall_viewer');
        $other = $this->createMember('recall_other');

        $eligibleByAge = $this->createJournal($owner, ['title' => 'Layak 30 Hari']);
        $eligibleByPending = $this->createJournal($owner, [
            'title' => 'Layak Pending',
            'last_owner_opened_at' => now()->subDays(2),
            'recall_pending_at' => now()->subHour(),
        ]);
        $draftPending = $this->createJournal($owner, [
            'title' => 'Draft Pending',
            'status' => 'draft',
            'recall_pending_at' => now()->subHour(),
        ]);
        $hiddenJournal = $this->createJournal($owner, [
            'title' => 'Hidden Pending',
            'moderation_status' => 'hidden',
            'recall_pending_at' => now()->subHour(),
        ]);
        $otherEligible = $this->createJournal($other, ['title' => 'Milik Orang Lain']);

        $response = $this->actingAs($owner)
            ->get(route('journals.recall.index'))
            ->assertOk()
            ->assertViewIs('users.recall-jurnal');

        $list = $response->viewData('recallJournals');
        $this->assertTrue($list->contains('id', $eligibleByAge->id));
        $this->assertTrue($list->contains('id', $eligibleByPending->id));
        $this->assertFalse($list->contains('id', $draftPending->id));
        $this->assertFalse($list->contains('id', $hiddenJournal->id));
        $this->assertFalse($list->contains('id', $otherEligible->id));

        Http::assertNothingSent();
    }

    public function test_recap_requires_explicit_per_request_consent_and_ignores_spoofed_fields(): void
    {
        Http::fake([
            'https://ai.example.test/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => 'Ringkasan CBT terstruktur dari provider.',
                        ],
                    ],
                ],
                'model' => 'provider-recap-v2',
            ], 200),
        ]);
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/completions',
            'api_key' => 'test-ai-key',
            'model' => 'server-recap-model',
        ]);

        $owner = $this->createMember('recall_requester', 'active', true);
        $journal = $this->createJournal($owner, [
            'recall_pending_at' => now()->subHour(),
        ]);

        // Tanpa consent eksplisit ditolak walaupun preferensi notifikasi aktif & recall_pending_at terisi
        $this->actingAs($owner)
            ->post(route('journals.recall.summary', $journal), [])
            ->assertSessionHasErrors('consent');
        Http::assertNothingSent();

        // Dengan consent eksplisit -> panggilan ke fake AI dilakukan dan model/type dari server
        $this->actingAs($owner)
            ->post(route('journals.recall.summary', $journal), [
                'consent' => '1',
                'model' => 'spoofed-client-model',
                'interaction_type' => 'socratic',
                'response' => 'Spoofed text',
            ])
            ->assertRedirect(route('journals.show', $journal));

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ! array_key_exists('interaction_type', $data)
                && ($data['model'] ?? null) === 'server-recap-model'
                && is_array($data['messages'] ?? null);
        });

        $interaction = AiInteraction::where('journal_entry_id', $journal->id)->firstOrFail();
        $this->assertSame('journal_recap', $interaction->interaction_type);
        $this->assertSame('provider-recap-v2', $interaction->model);
        $this->assertSame('Ringkasan CBT terstruktur dari provider.', $interaction->response);
        $this->assertNotNull($interaction->source_journal_updated_at);

        // Nilai di kolom DB terenkripsi (bukan plaintext)
        $rawRow = DB::table('ai_interactions')->where('id', $interaction->id)->first();
        $this->assertNotSame('Ringkasan CBT terstruktur dari provider.', $rawRow->response);
    }

    public function test_ineligible_other_users_or_failed_provider_never_create_recap_record(): void
    {
        Http::fake([
            'https://ai.example.test/*' => Http::response(['error' => 'upstream down'], 500),
        ]);

        $owner = $this->createMember('recap_guard_owner');
        $other = $this->createMember('recap_guard_other');

        $eligible = $this->createJournal($owner);
        $draft = $this->createJournal($owner, ['status' => 'draft', 'recall_pending_at' => now()]);
        $recent = $this->createJournal($owner, ['last_owner_opened_at' => now()->subDays(5), 'recall_pending_at' => null]);

        // Milik orang lain ditolak 403
        $this->actingAs($other)
            ->post(route('journals.recall.summary', $eligible), ['consent' => '1'])
            ->assertForbidden();

        // Draft atau belum 30 hari ditolak
        $this->actingAs($owner)
            ->post(route('journals.recall.summary', $draft), ['consent' => '1'])
            ->assertSessionHasErrors('journal');
        $this->actingAs($owner)
            ->post(route('journals.recall.summary', $recent), ['consent' => '1'])
            ->assertSessionHasErrors('journal');
        Http::assertNothingSent();

        // Belum dikonfigurasi -> error terkontrol tanpa record palsu
        config()->set('services.ai', ['endpoint' => null, 'api_key' => null, 'model' => null]);
        $this->actingAs($owner)
            ->post(route('journals.recall.summary', $eligible), ['consent' => '1'])
            ->assertSessionHasErrors('ai');
        $this->assertDatabaseCount('ai_interactions', 0);

        // Provider HTTP 500 -> error terkontrol tanpa record palsu
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/completions',
            'api_key' => 'test-ai-key',
            'model' => 'server-recap-model',
        ]);
        $this->actingAs($owner)
            ->post(route('journals.recall.summary', $eligible), ['consent' => '1'])
            ->assertSessionHasErrors('ai');
        $this->assertDatabaseCount('ai_interactions', 0);
    }

    public function test_recall_summary_is_rate_limited_to_five_requests_per_day_per_user(): void
    {
        Http::fake([
            'https://ai.example.test/*' => Http::response([
                'response' => 'Ringkasan CBT harian.',
                'model' => 'recap-v1',
            ], 200),
        ]);
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/completions',
            'api_key' => 'test-ai-key',
            'model' => 'server-recap-model',
        ]);

        $owner = $this->createMember('recap_limit_owner');
        $other = $this->createMember('recap_limit_other');
        $journal = $this->createJournal($owner, ['recall_pending_at' => now()->subHour()]);
        $otherJournal = $this->createJournal($other, ['recall_pending_at' => now()->subHour()]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($owner)
                ->post(route('journals.recall.summary', $journal), ['consent' => '1'])
                ->assertRedirect(route('journals.show', $journal));
        }

        // Permintaan ke-6 dalam 1 hari ditolak 429 dengan header Retry-After
        $limitedResponse = $this->actingAs($owner)
            ->post(route('journals.recall.summary', $journal), ['consent' => '1']);
        $limitedResponse->assertStatus(429);
        $this->assertNotNull($limitedResponse->headers->get('Retry-After'));

        // Pengguna lain dan limiter AI Socratic tetap tidak terblokir
        $this->actingAs($other)
            ->post(route('journals.recall.summary', $otherJournal), ['consent' => '1'])
            ->assertRedirect(route('journals.show', $otherJournal));

        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), [
                'question' => 'Apakah saya masih boleh memakai pendamping Socratic?',
                'consent' => '1',
            ])
            ->assertRedirect(route('journals.show', $journal));
    }
}
