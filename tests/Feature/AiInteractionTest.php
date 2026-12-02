<?php

namespace Tests\Feature;

use App\Models\AiInteraction;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AiInteractionTest extends TestCase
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
            'title' => 'Jurnal Socratic',
            'content_encrypted' => 'Saya merasa tertekan dengan tenggat tugas.',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ], $overrides));
    }

    public function test_owner_can_create_and_view_socratic_interactions_with_server_fields(): void
    {
        Http::fake([
            'https://ai.example.test/*' => Http::response([
                'output' => 'Bukti objektif apa yang mendukung pikiran tersebut?',
                'model' => 'socratic-cbt-v1',
            ], 200),
        ]);
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/socratic',
            'api_key' => 'secret-key',
            'model' => 'fallback-model',
        ]);

        $owner = $this->createMember('socratic_owner');
        $journal = $this->createJournal($owner);

        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), [
                'question' => 'Bagaimana cara melihat situasi ini lebih seimbang?',
                'consent' => true,
                'interaction_type' => 'journal_recap',
                'model' => 'client-spoofed-model',
                'response' => 'Spoofed browser response',
            ])
            ->assertRedirect(route('journals.show', $journal));

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ! array_key_exists('interaction_type', $data)
                && ($data['model'] ?? null) === 'fallback-model'
                && is_array($data['messages'] ?? null)
                && count($data['messages']) === 2;
        });

        $interaction = AiInteraction::where('journal_entry_id', $journal->id)->firstOrFail();
        $this->assertSame('socratic', $interaction->interaction_type);
        $this->assertSame('socratic-cbt-v1', $interaction->model);
        $this->assertSame('Bagaimana cara melihat situasi ini lebih seimbang?', $interaction->question);
        $this->assertSame('Bukti objektif apa yang mendukung pikiran tersebut?', $interaction->response);

        $rawRow = DB::table('ai_interactions')->where('id', $interaction->id)->first();
        $this->assertNotSame('Bukti objektif apa yang mendukung pikiran tersebut?', $rawRow->response);

        $this->actingAs($owner)
            ->get(route('journals.ai-interactions.index', $journal))
            ->assertOk()
            ->assertViewIs('users.riwayat-ai');
    }

    public function test_non_owner_and_archived_journal_cannot_access_or_create_socratic_interactions(): void
    {
        Http::fake();
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/socratic',
            'api_key' => 'secret-key',
            'model' => 'fallback-model',
        ]);

        $owner = $this->createMember('ai_real_owner');
        $other = $this->createMember('ai_intruder');
        $publicJournal = $this->createJournal($owner);

        AiInteraction::create([
            'journal_entry_id' => $publicJournal->id,
            'interaction_type' => 'socratic',
            'question' => 'Privasi pemilik',
            'response' => 'Refleksi sensitif pemilik.',
            'model' => 'socratic-cbt-v1',
        ]);

        $this->actingAs($other)
            ->get(route('journals.ai-interactions.index', $publicJournal))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('journals.ai-interactions.store', $publicJournal), [
                'question' => 'Coba akses AI orang lain',
            ])
            ->assertForbidden();

        $otherView = $this->actingAs($other)
            ->get(route('journals.show', $publicJournal))
            ->assertOk();
        $this->assertFalse($otherView->viewData('journalEntry')->relationLoaded('aiInteractions'));

        $archived = $this->createJournal($owner, ['status' => 'archived']);
        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $archived), [
                'question' => 'Socratic pada arsip',
            ])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_missing_question_or_provider_failure_creates_no_record(): void
    {
        Http::fake([
            'https://ai.example.test/*' => Http::response([], 503),
        ]);
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/socratic',
            'api_key' => 'secret-key',
            'model' => 'fallback-model',
        ]);

        $owner = $this->createMember('ai_fail_owner');
        $journal = $this->createJournal($owner);

        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), ['question' => '', 'consent' => true])
            ->assertSessionHasErrors('question');
        Http::assertNothingSent();

        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), [
                'question' => 'Apakah saya terlalu keras pada diri sendiri?',
                'consent' => true,
            ])
            ->assertSessionHasErrors('ai');
        $this->assertDatabaseCount('ai_interactions', 0);
    }

    public function test_explicit_consent_is_required_before_journal_content_is_sent_to_ai(): void
    {
        Http::fake();
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/socratic',
            'api_key' => 'secret-key',
            'model' => 'fallback-model',
        ]);

        $owner = $this->createMember('ai_consent_owner');
        $journal = $this->createJournal($owner);

        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), [
                'question' => 'Bantu saya merefleksikan situasi ini.',
            ])
            ->assertSessionHasErrors('consent');

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_interactions', 0);
    }

    public function test_socratic_ai_is_rate_limited_to_ten_requests_per_day_per_user_and_logs_safe_diagnostics(): void
    {
        Http::fake([
            'https://ai.example.test/*' => Http::sequence()
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['output' => 'Refleksi Socratic.', 'model' => 'socratic-cbt-v1'], 200)
                ->push(['error' => 'upstream secret error', 'secret_body' => 'jangan-bocor'], 503, ['X-Request-Id' => 'req-ai-503'])
                ->push(['output' => 'Refleksi pengguna lain.', 'model' => 'socratic-cbt-v1'], 200),
        ]);
        config()->set('services.ai', [
            'endpoint' => 'https://ai.example.test/v1/socratic',
            'api_key' => 'rahasia-api-key-ai',
            'model' => 'socratic-cbt-v1',
        ]);

        $owner = $this->createMember('socratic_limit_owner');
        $other = $this->createMember('socratic_limit_other');
        $journal = $this->createJournal($owner, [
            'title' => 'Judul Jurnal Privat Rahasia',
            'content_encrypted' => 'Konten rahasia tidak boleh masuk log.',
        ]);
        $otherJournal = $this->createJournal($other);

        for ($attempt = 0; $attempt < 9; $attempt++) {
            $this->actingAs($owner)
                ->post(route('journals.ai-interactions.store', $journal), [
                    'question' => "Pertanyaan Socratic ke-{$attempt}",
                    'consent' => true,
                ])
                ->assertRedirect(route('journals.show', $journal));
        }

        // Permintaan ke-10 gagal upstream 503 -> mencatat konteks diagnostik aman tanpa data sensitif
        Log::spy();

        $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), [
                'question' => 'Pertanyaan sensitif rahasia ke-10',
                'consent' => true,
            ])
            ->assertSessionHasErrors('ai');

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode([$message, $context], JSON_THROW_ON_ERROR);

                return ($context['service'] ?? null) === 'ai'
                    && ($context['interaction_type'] ?? null) === 'socratic'
                    && ($context['failure_reason'] ?? null) === 'http_error'
                    && ($context['http_status'] ?? null) === 503
                    && ($context['upstream_request_id'] ?? null) === 'req-ai-503'
                    && ! str_contains($serialized, 'rahasia-api-key-ai')
                    && ! str_contains($serialized, 'Konten rahasia')
                    && ! str_contains($serialized, 'Judul Jurnal Privat Rahasia')
                    && ! str_contains($serialized, 'jangan-bocor')
                    && ! str_contains($serialized, 'Pertanyaan sensitif rahasia');
            });

        // Permintaan ke-11 dalam 1 hari ditolak 429 dengan Retry-After
        $limitedResponse = $this->actingAs($owner)
            ->post(route('journals.ai-interactions.store', $journal), [
                'question' => 'Pertanyaan ke-11 melebihi kuota harian',
                'consent' => true,
            ]);
        $limitedResponse->assertStatus(429);
        $this->assertNotNull($limitedResponse->headers->get('Retry-After'));
        $limitedResponse->assertSee('Batas Permintaan Tercapai');

        // Pengguna lain tetap memiliki kuota harian sendiri
        $this->actingAs($other)
            ->post(route('journals.ai-interactions.store', $otherJournal), [
                'question' => 'Pertanyaan pengguna lain.',
                'consent' => true,
            ])
            ->assertRedirect(route('journals.show', $otherJournal));
    }
}
