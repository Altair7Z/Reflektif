<?php

namespace Tests\Feature;

use App\Models\AiInteraction;
use App\Models\JournalEntry;
use App\Models\JournalFollowup;
use App\Models\ReflectionPrompt;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Support\JournalContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JournalEntryTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username): User
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create(['username' => $username]);
        $user->roles()->attach($memberRole->id);

        return $user;
    }

    public function test_guest_and_non_member_cannot_access_journal_routes(): void
    {
        $this->get(route('journals.index'))->assertRedirect(route('login'));
        $this->get(route('journals.create'))->assertRedirect(route('login'));

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['username' => 'admin_no_member']);
        $admin->roles()->attach($adminRole->id);

        $this->actingAs($admin)->get(route('journals.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('journals.create'))->assertForbidden();
    }

    public function test_create_page_offers_only_active_prompts_and_active_tags(): void
    {
        $member = $this->createMember('writer_one');

        $activePrompt = ReflectionPrompt::create([
            'title' => 'Prompt Aktif',
            'question' => 'Apa fokusmu hari ini?',
            'topic' => 'mindfulness',
            'is_active' => true,
        ]);

        $inactivePrompt = ReflectionPrompt::create([
            'title' => 'Prompt Nonaktif',
            'question' => 'Tidak ditawarkan.',
            'topic' => 'old',
            'is_active' => false,
        ]);

        $activeTag = Tag::create(['name' => 'syukur', 'is_active' => true]);
        $inactiveTag = Tag::create(['name' => 'usang', 'is_active' => false]);

        $response = $this->actingAs($member)->get(route('journals.create'));

        $response->assertOk();
        $response->assertViewIs('users.editor-jurnal');

        $prompts = $response->viewData('prompts');
        $tags = $response->viewData('tags');

        $this->assertTrue($prompts->contains('id', $activePrompt->id));
        $this->assertFalse($prompts->contains('id', $inactivePrompt->id));
        $this->assertTrue($tags->contains('id', $activeTag->id));
        $this->assertFalse($tags->contains('id', $inactiveTag->id));
    }

    public function test_member_can_store_journal_with_active_tags_and_server_enforced_fields(): void
    {
        $owner = $this->createMember('journal_owner');
        $otherMember = $this->createMember('other_member');

        $prompt = ReflectionPrompt::create([
            'title' => 'Evaluasi Malam',
            'question' => 'Apa pelajaran hari ini?',
            'topic' => 'reflection',
            'is_active' => true,
        ]);

        $tagA = Tag::create(['name' => 'tenang', 'is_active' => true]);
        $tagB = Tag::create(['name' => 'fokus', 'is_active' => true]);

        $response = $this->actingAs($owner)->post(route('journals.store'), [
            'title' => 'Catatan Hari Pertama',
            'content' => 'Isi refleksi pribadi yang sensitif.',
            'reflection_prompt_id' => $prompt->id,
            'status' => 'published',
            'visibility' => 'private',
            'energy_score' => -5,
            'tags' => [$tagA->id, $tagB->id, $tagA->id],
            // Field terlarang dari klien harus diabaikan
            'user_id' => $otherMember->id,
            'moderation_status' => 'hidden',
            'recall_pending_at' => now()->toDateTimeString(),
        ]);

        $entry = JournalEntry::first();
        $this->assertNotNull($entry);

        $response->assertRedirect(route('journals.show', $entry));
        $this->assertSame($owner->id, $entry->user_id);
        $this->assertSame('visible', $entry->moderation_status);
        $this->assertNull($entry->recall_pending_at);
        $this->assertNotNull($entry->published_at);
        $this->assertNotNull($entry->last_owner_opened_at);
        $this->assertSame(-5, $entry->energy_score);
        $this->assertSame('Isi refleksi pribadi yang sensitif.', $entry->content_encrypted);
        $this->assertCount(2, $entry->tags);

        // Pastikan nilai mentah di database benar-benar terenkripsi
        $rawContent = DB::table('journal_entries')->where('id', $entry->id)->value('content_encrypted');
        $this->assertNotSame('Isi refleksi pribadi yang sensitif.', $rawContent);
    }

    public function test_store_rejects_inactive_tag_inactive_prompt_and_invalid_energy_score(): void
    {
        $owner = $this->createMember('validation_member');

        $inactivePrompt = ReflectionPrompt::create([
            'title' => 'Prompt Lama',
            'question' => 'Pertanyaan lama',
            'topic' => 'old',
            'is_active' => false,
        ]);
        $inactiveTag = Tag::create(['name' => 'nonaktif', 'is_active' => false]);

        $this->actingAs($owner)
            ->from(route('journals.create'))
            ->post(route('journals.store'), [
                'title' => 'Uji Validasi',
                'content' => 'Konten',
                'reflection_prompt_id' => $inactivePrompt->id,
                'status' => 'archived',
                'visibility' => 'private',
                'energy_score' => 6,
                'tags' => [$inactiveTag->id],
            ])
            ->assertRedirect(route('journals.create'))
            ->assertSessionHasErrors([
                'reflection_prompt_id',
                'status',
                'energy_score',
                'tags.0',
            ]);

        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_owner_opening_eligible_journal_detail_sets_recall_pending_before_updating_opened_at(): void
    {
        $owner = $this->createMember('recall_owner');

        $entry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal 31 Hari Lalu',
            'content_encrypted' => 'Konten lama.',
            'status' => 'published',
            'visibility' => 'private',
            'published_at' => now()->subDays(31),
            'last_owner_opened_at' => now()->subDays(31),
            'recall_pending_at' => null,
            'moderation_status' => 'visible',
        ]);

        $response = $this->actingAs($owner)->get(route('journals.show', $entry));

        $response->assertOk();
        $response->assertViewIs('users.detail-jurnal');
        $response->assertViewHas('isOwner', true);

        $fresh = $entry->fresh();
        $this->assertNotNull($fresh->recall_pending_at);
        $this->assertTrue($fresh->last_owner_opened_at->gt(now()->subMinute()));
        // Membuka detail tidak otomatis mengirim jurnal ke AI
        $this->assertDatabaseCount('ai_interactions', 0);
    }

    public function test_other_member_opening_public_journal_does_not_update_opened_at_or_load_private_relations(): void
    {
        $owner = $this->createMember('public_author');
        $reader = $this->createMember('public_reader');

        $oldOpenedAt = now()->subDays(35);
        $entry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Publik',
            'content_encrypted' => 'Konten publik.',
            'status' => 'published',
            'visibility' => 'public',
            'published_at' => $oldOpenedAt,
            'last_owner_opened_at' => $oldOpenedAt,
            'recall_pending_at' => null,
            'moderation_status' => 'visible',
        ]);

        JournalFollowup::create([
            'journal_entry_id' => $entry->id,
            'body' => 'Catatan follow-up pribadi pemilik.',
            'energy_score' => 3,
        ]);

        AiInteraction::create([
            'journal_entry_id' => $entry->id,
            'interaction_type' => 'journal_recap',
            'question' => null,
            'response' => 'Ringkasan AI pribadi pemilik.',
            'model' => 'gemini',
            'source_journal_updated_at' => $entry->updated_at,
        ]);

        $response = $this->actingAs($reader)->get(route('journals.show', $entry));

        $response->assertOk();
        $response->assertViewHas('isOwner', false);

        /** @var JournalEntry $viewed */
        $viewed = $response->viewData('journalEntry');
        $this->assertFalse($viewed->relationLoaded('followups'));
        $this->assertFalse($viewed->relationLoaded('aiInteractions'));

        $fresh = $entry->fresh();
        $this->assertSame($oldOpenedAt->toDateTimeString(), $fresh->last_owner_opened_at->toDateTimeString());
        $this->assertNull($fresh->recall_pending_at);
    }

    public function test_non_owner_cannot_view_private_draft_archived_or_hidden_journal(): void
    {
        $owner = $this->createMember('hidden_author');
        $other = $this->createMember('nosy_reader');

        $blockedCases = [
            ['status' => 'published', 'visibility' => 'private', 'moderation_status' => 'visible'],
            ['status' => 'draft', 'visibility' => 'public', 'moderation_status' => 'visible'],
            ['status' => 'archived', 'visibility' => 'public', 'moderation_status' => 'visible'],
            ['status' => 'published', 'visibility' => 'public', 'moderation_status' => 'hidden'],
        ];

        foreach ($blockedCases as $idx => $attrs) {
            $entry = JournalEntry::forceCreate(array_merge([
                'user_id' => $owner->id,
                'title' => "Terlarang {$idx}",
                'content_encrypted' => 'Rahasia',
            ], $attrs));

            $this->actingAs($other)
                ->get(route('journals.show', $entry))
                ->assertForbidden();
        }
    }

    public function test_only_owner_can_edit_update_archive_and_change_visibility(): void
    {
        $owner = $this->createMember('edit_owner');
        $intruder = $this->createMember('edit_intruder');

        $oldInactiveTag = Tag::create(['name' => 'tag-lama', 'is_active' => false]);
        $anotherInactiveTag = Tag::create(['name' => 'tag-nonaktif-lain', 'is_active' => false]);
        $activeTag = Tag::create(['name' => 'tag-baru', 'is_active' => true]);

        $entry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Judul Awal',
            'content_encrypted' => 'Isi awal.',
            'status' => 'draft',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ]);
        $entry->tags()->attach($oldInactiveTag->id);

        // Orang lain ditolak pada seluruh aksi modifikasi
        $this->actingAs($intruder)->get(route('journals.edit', $entry))->assertForbidden();
        $this->actingAs($intruder)->put(route('journals.update', $entry), [
            'title' => 'Dibajak',
            'content' => 'Dibajak',
            'status' => 'published',
            'visibility' => 'public',
        ])->assertForbidden();
        $this->actingAs($intruder)->patch(route('journals.archive', $entry))->assertForbidden();
        $this->actingAs($intruder)->patch(route('journals.visibility', $entry), [
            'visibility' => 'public',
        ])->assertForbidden();

        // Pemilik gagal jika mencoba menambahkan tag nonaktif baru yang belum terpasang sebelumnya
        $this->actingAs($owner)
            ->from(route('journals.edit', $entry))
            ->put(route('journals.update', $entry), [
                'title' => 'Judul Baru',
                'content' => 'Isi baru.',
                'status' => 'published',
                'visibility' => 'community',
                'tags' => [$anotherInactiveTag->id],
            ])
            ->assertRedirect(route('journals.edit', $entry))
            ->assertSessionHasErrors('tags.0');

        // Pemilik boleh mempertahankan tag nonaktif lama + menambah tag aktif baru
        $this->actingAs($owner)
            ->put(route('journals.update', $entry), [
                'title' => 'Judul Terbit',
                'content' => 'Isi terbit.',
                'status' => 'published',
                'visibility' => 'community',
                'energy_score' => 5,
                'tags' => [$oldInactiveTag->id, $activeTag->id],
            ])
            ->assertRedirect(route('journals.show', $entry));

        $fresh = $entry->fresh();
        $this->assertSame('Judul Terbit', $fresh->title);
        $this->assertSame('published', $fresh->status);
        $this->assertSame('community', $fresh->visibility);
        $this->assertSame(5, $fresh->energy_score);
        $this->assertNotNull($fresh->published_at);
        $this->assertCount(2, $fresh->tags);

        // Pemilik mengubah visibilitas via endpoint khusus
        $this->actingAs($owner)
            ->patch(route('journals.visibility', $entry), ['visibility' => 'public'])
            ->assertRedirect(route('journals.show', $entry));
        $this->assertSame('public', $entry->fresh()->visibility);

        // Pemilik mengarsipkan jurnal via endpoint archive
        $this->actingAs($owner)
            ->patch(route('journals.archive', $entry))
            ->assertRedirect(route('dashboard'));
        $this->assertSame('archived', $entry->fresh()->status);
    }

    public function test_delete_route_is_not_exposed_and_policy_denies_delete(): void
    {
        $owner = $this->createMember('delete_checker');
        $entry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Arsip Saja',
            'content_encrypted' => 'Konten.',
            'status' => 'draft',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ]);

        $this->assertFalse($owner->can('delete', $entry));

        $this->actingAs($owner)
            ->delete("/journals/{$entry->id}")
            ->assertStatus(405);
    }

    public function test_update_route_cannot_archive_or_modify_or_restore_archived_journal(): void
    {
        $owner = $this->createMember('archive_policy_owner');

        $entry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Terbit Asli',
            'content_encrypted' => 'Isi asli jurnal.',
            'status' => 'published',
            'visibility' => 'private',
            'published_at' => now(),
            'moderation_status' => 'visible',
        ]);

        // 1. Route update (PUT dan PATCH) dilarang mengarsipkan jurnal dengan melewati endpoint/policy archive
        $this->actingAs($owner)
            ->from(route('journals.edit', $entry))
            ->put(route('journals.update', $entry), [
                'title' => 'Coba Arsip Via PUT',
                'content' => 'Konten baru.',
                'status' => 'archived',
                'visibility' => 'private',
            ])
            ->assertRedirect(route('journals.edit', $entry))
            ->assertSessionHasErrors('status');

        $this->actingAs($owner)
            ->from(route('journals.edit', $entry))
            ->patch(route('journals.update', $entry), [
                'status' => 'archived',
            ])
            ->assertRedirect(route('journals.edit', $entry))
            ->assertSessionHasErrors('status');

        $this->assertSame('published', $entry->fresh()->status);

        // 2. Pengarsipan resmi melalui endpoint archive
        $this->actingAs($owner)
            ->patch(route('journals.archive', $entry))
            ->assertRedirect(route('dashboard'));

        $archivedEntry = $entry->fresh();
        $this->assertSame('archived', $archivedEntry->status);
        $this->assertTrue($owner->can('view', $archivedEntry));
        $this->assertFalse($owner->can('update', $archivedEntry));
        $this->assertFalse($owner->can('archive', $archivedEntry));

        // 3. Jurnal berstatus archived tidak dapat diedit, diubah visibilitasnya, diarsip ulang, maupun dipulihkan lewat route update
        $this->actingAs($owner)->get(route('journals.edit', $archivedEntry))->assertForbidden();

        $this->actingAs($owner)
            ->put(route('journals.update', $archivedEntry), [
                'title' => 'Coba Pulihkan',
                'content' => 'Konten dipulihkan.',
                'status' => 'published',
                'visibility' => 'public',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('journals.update', $archivedEntry), [
                'status' => 'draft',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('journals.visibility', $archivedEntry), [
                'visibility' => 'public',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('journals.archive', $archivedEntry))
            ->assertForbidden();

        $reloaded = $archivedEntry->fresh();
        $this->assertSame('archived', $reloaded->status);
        $this->assertSame('Jurnal Terbit Asli', $reloaded->title);
        $this->assertSame('Isi asli jurnal.', $reloaded->content_encrypted);
        $this->assertSame('private', $reloaded->visibility);

        // 4. Pemilik tetap bisa melihat detail maupun memfilter arsip miliknya
        $this->actingAs($owner)->get(route('journals.show', $reloaded))->assertOk();
        $this->actingAs($owner)->get(route('journals.index', ['status' => 'archived']))->assertOk();
    }

    public function test_put_and_patch_preserve_omitted_prompt_and_tags_while_allowing_explicit_clear(): void
    {
        $owner = $this->createMember('partial_update_owner');

        $prompt = ReflectionPrompt::create([
            'title' => 'Prompt Refleksi Pagi',
            'question' => 'Apa niat hari ini?',
            'topic' => 'mindfulness',
            'is_active' => true,
        ]);
        $tagA = Tag::create(['name' => 'pagi', 'is_active' => true]);
        $tagB = Tag::create(['name' => 'syukur', 'is_active' => true]);

        $entry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => 'Judul Awal',
            'content_encrypted' => 'Konten awal.',
            'status' => 'draft',
            'visibility' => 'private',
            'energy_score' => 2,
            'moderation_status' => 'visible',
        ]);
        $entry->tags()->attach([$tagA->id, $tagB->id]);

        // 1. PUT tanpa mengirim reflection_prompt_id, energy_score, dan tags tidak menghapus nilai yang sudah ada
        $this->actingAs($owner)
            ->put(route('journals.update', $entry), [
                'title' => 'Judul Diperbarui PUT',
                'content' => 'Konten diperbarui PUT.',
                'status' => 'published',
                'visibility' => 'community',
            ])
            ->assertRedirect(route('journals.show', $entry));

        $afterPut = $entry->fresh(['tags']);
        $this->assertSame('Judul Diperbarui PUT', $afterPut->title);
        $this->assertSame('Konten diperbarui PUT.', $afterPut->content_encrypted);
        $this->assertSame('published', $afterPut->status);
        $this->assertSame('community', $afterPut->visibility);
        $this->assertSame($prompt->id, $afterPut->reflection_prompt_id);
        $this->assertSame(2, $afterPut->energy_score);
        $this->assertEqualsCanonicalizing([$tagA->id, $tagB->id], $afterPut->tags->pluck('id')->all());

        // 2. PATCH parsial hanya mengubah field yang dikirim; field lain termasuk prompt & tag tetap utuh
        $this->actingAs($owner)
            ->patch(route('journals.update', $entry), [
                'title' => 'Judul Parsial PATCH',
            ])
            ->assertRedirect(route('journals.show', $entry));

        $afterPatch = $entry->fresh(['tags']);
        $this->assertSame('Judul Parsial PATCH', $afterPatch->title);
        $this->assertSame('Konten diperbarui PUT.', $afterPatch->content_encrypted);
        $this->assertSame('published', $afterPatch->status);
        $this->assertSame('community', $afterPatch->visibility);
        $this->assertSame($prompt->id, $afterPatch->reflection_prompt_id);
        $this->assertEqualsCanonicalizing([$tagA->id, $tagB->id], $afterPatch->tags->pluck('id')->all());

        // 3. PATCH dengan nilai kosong pada field yang dikirim tetap divalidasi (sometimes|required)
        $this->actingAs($owner)
            ->from(route('journals.edit', $entry))
            ->patch(route('journals.update', $entry), [
                'title' => '',
            ])
            ->assertRedirect(route('journals.edit', $entry))
            ->assertSessionHasErrors('title');

        // 4. Menghapus prompt & tag secara eksplisit (null dan array kosong) menghapus relasinya dengan sengaja
        $this->actingAs($owner)
            ->patch(route('journals.update', $entry), [
                'reflection_prompt_id' => null,
                'tags' => [],
            ])
            ->assertRedirect(route('journals.show', $entry));

        $afterClear = $entry->fresh(['tags']);
        $this->assertNull($afterClear->reflection_prompt_id);
        $this->assertCount(0, $afterClear->tags);
        $this->assertSame('Judul Parsial PATCH', $afterClear->title);
    }

    public function test_restricted_member_can_manage_private_journals_but_cannot_publish_community_or_public(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $restricted = User::factory()->create([
            'username' => 'restricted_writer',
            'email' => 'restricted-writer@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'restricted',
        ]);
        $restricted->roles()->attach($memberRole->id);

        $this->assertTrue($restricted->can('create', JournalEntry::class));
        $this->assertFalse($restricted->can('publishToCommunity', JournalEntry::class));

        // 1. Akun restricted tetap dapat login melalui AuthController
        $this->post(route('login.store'), [
            'email' => 'restricted-writer@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($restricted);

        // 2. Ditolak membuat jurnal community maupun public
        foreach (['community', 'public'] as $disallowedVisibility) {
            $this->actingAs($restricted)
                ->post(route('journals.store'), [
                    'title' => "Terlarang {$disallowedVisibility}",
                    'content' => 'Konten komunitas/publik.',
                    'status' => 'published',
                    'visibility' => $disallowedVisibility,
                ])
                ->assertForbidden();
        }
        $this->assertDatabaseCount('journal_entries', 0);

        // 3. Tetap dapat membuat dan mengelola jurnal private
        $this->actingAs($restricted)
            ->post(route('journals.store'), [
                'title' => 'Catatan Pribadi Restricted',
                'content' => 'Isi refleksi pribadi.',
                'status' => 'published',
                'visibility' => 'private',
            ])
            ->assertRedirect();

        $privateEntry = JournalEntry::firstOrFail();
        $this->assertSame('private', $privateEntry->visibility);

        $this->actingAs($restricted)
            ->patch(route('journals.update', $privateEntry), [
                'title' => 'Catatan Pribadi Diperbarui',
            ])
            ->assertRedirect(route('journals.show', $privateEntry));
        $this->assertSame('Catatan Pribadi Diperbarui', $privateEntry->fresh()->title);

        // 4. Ditolak mengubah jurnal private menjadi community/public lewat PUT, PATCH, maupun updateVisibility
        foreach (['community', 'public'] as $targetVisibility) {
            $this->actingAs($restricted)
                ->put(route('journals.update', $privateEntry), [
                    'title' => 'Promosi PUT',
                    'content' => 'Isi baru.',
                    'status' => 'published',
                    'visibility' => $targetVisibility,
                ])
                ->assertForbidden();

            $this->actingAs($restricted)
                ->patch(route('journals.update', $privateEntry), [
                    'visibility' => $targetVisibility,
                ])
                ->assertForbidden();

            $this->actingAs($restricted)
                ->patch(route('journals.visibility', $privateEntry), [
                    'visibility' => $targetVisibility,
                ])
                ->assertForbidden();
        }

        $this->assertSame('private', $privateEntry->fresh()->visibility);

        // 5. Tetap dapat mengarsipkan jurnal pribadinya
        $this->actingAs($restricted)
            ->patch(route('journals.archive', $privateEntry))
            ->assertRedirect(route('dashboard'));
        $this->assertSame('archived', $privateEntry->fresh()->status);
    }

    public function test_existing_community_and_public_journals_are_preserved_when_owner_becomes_restricted(): void
    {
        $owner = $this->createMember('previously_active_writer');
        $otherMember = $this->createMember('community_reader');

        $communityEntry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Komunitas Lama',
            'content_encrypted' => 'Konten komunitas lama.',
            'status' => 'published',
            'visibility' => 'community',
            'published_at' => now()->subDay(),
            'moderation_status' => 'visible',
        ]);

        $publicEntry = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Publik Lama',
            'content_encrypted' => 'Konten publik lama.',
            'status' => 'published',
            'visibility' => 'public',
            'published_at' => now()->subDay(),
            'moderation_status' => 'visible',
        ]);

        // Pemilik dikenai status restricted; jurnal lama tidak berubah otomatis
        $owner->forceFill(['account_status' => 'restricted'])->save();
        $owner = $owner->fresh(['roles']);

        $this->assertSame('community', $communityEntry->fresh()->visibility);
        $this->assertSame('public', $publicEntry->fresh()->visibility);
        $this->actingAs($otherMember)->get(route('journals.show', $communityEntry))->assertOk();
        $this->actingAs($otherMember)->get(route('journals.show', $publicEntry))->assertOk();

        // Pemilik restricted ditolak menyimpan ulang sebagai community/public maupun PATCH konten publik tanpa menurunkannya ke private
        $this->actingAs($owner)
            ->put(route('journals.update', $publicEntry), [
                'title' => 'Edit Publik Lama',
                'content' => 'Diubah saat restricted.',
                'status' => 'published',
                'visibility' => 'public',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('journals.update', $publicEntry), [
                'title' => 'PATCH Judul Publik Lama',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('journals.visibility', $communityEntry), [
                'visibility' => 'public',
            ])
            ->assertForbidden();

        $this->assertSame('Jurnal Publik Lama', $publicEntry->fresh()->title);
        $this->assertSame('public', $publicEntry->fresh()->visibility);
        $this->assertSame('community', $communityEntry->fresh()->visibility);

        // Pemilik restricted tetap boleh menurunkan visibilitas jurnal lamanya menjadi private dan mengarsipkan jurnal lama
        $this->actingAs($owner)
            ->patch(route('journals.visibility', $publicEntry), [
                'visibility' => 'private',
            ])
            ->assertRedirect(route('journals.show', $publicEntry));
        $this->assertSame('private', $publicEntry->fresh()->visibility);

        $this->actingAs($owner)
            ->patch(route('journals.archive', $communityEntry))
            ->assertRedirect(route('dashboard'));
        $archivedCommunity = $communityEntry->fresh();
        $this->assertSame('archived', $archivedCommunity->status);
        $this->assertSame('community', $archivedCommunity->visibility);
    }

    public function test_editor_wysiwyg_sanitizes_html_safely_and_renders_human_formatting(): void
    {
        $owner = $this->createMember('wysiwyg_owner');

        $createPage = $this->actingAs($owner)->get(route('journals.create'))->assertOk();
        $createPage->assertSee('https://cdnjs.cloudflare.com/ajax/libs/quill/2.0.3/quill.snow.min.css', false);
        $createPage->assertSee('https://cdnjs.cloudflare.com/ajax/libs/quill/2.0.3/quill.min.js', false);
        $createPage->assertSee('class="rf-quill-wrap"', false);
        $createPage->assertSee('id="journal-rich-editor"', false);
        $createPage->assertSee('id="journal-top-meta-section"', false);
        $createPage->assertSee('id="journal-bottom-editor-section"', false);
        $createPage->assertSee('hasRevealedEditor: false', false);
        $createPage->assertSee('function injectPromptQuestionToQuill', false);
        $createPage->assertSee('clipboard.convert', false);
        $createPage->assertSee('id="journal-tags-goals-bar"', false);
        $createPage->assertSee('id="guided-reflection-card"', false);
        $createPage->assertDontSee('id="prompt-writing-question-box"', false);
        $createPage->assertSee('data-bs-toggle="dropdown"', false);
        $createPage->assertSee('Energy Score adalah skala pencatat kondisi energi', false);
        $createPage->assertDontSee('contenteditable="true"', false);
        $createPage->assertDontSee('data-rich-cmd="bold"', false);
        $createPage->assertSee('id="tag-manual-input"', false);

        // Create awal: area tulis & metadata disembunyikan sebelum pilihan refleksi diklik
        $html = $createPage->getContent();
        $this->assertMatchesRegularExpression('/id="journal-top-meta-section"[^>]*style="display: none;"/', $html);
        $this->assertMatchesRegularExpression('/id="journal-bottom-editor-section"[^>]*style="display: none;"/', $html);

        // Pastikan urutan layout: Tag+Tujuan -> Card Refleksi Terpadu -> Area Tulis -> Aksi Save/Publish
        $tagsGoalsPos = strpos($html, 'id="journal-tags-goals-bar"');
        $guidedCardPos = strpos($html, 'id="guided-reflection-card"');
        $writeAreaPos = strpos($html, 'id="journal-write-area"');
        $saveBtnPos = strpos($html, 'name="status" value="draft"');
        $this->assertNotFalse($tagsGoalsPos);
        $this->assertNotFalse($guidedCardPos);
        $this->assertNotFalse($writeAreaPos);
        $this->assertNotFalse($saveBtnPos);
        $this->assertLessThan($guidedCardPos, $tagsGoalsPos);
        $this->assertLessThan($writeAreaPos, $guidedCardPos);
        $this->assertLessThan($saveBtnPos, $writeAreaPos);

        // Struktur DOM Quill 2 (<ol><li data-list="bullet"> + span.ql-ui) tetap disterilkan menjadi <ul> semantik aman
        $quillDomHtml = '<ol>'
            .'<li data-list="bullet"><span class="ql-ui" contenteditable="false">*</span>Poin <strong>Quill</strong></li>'
            .'<li data-list="ordered"><span class="ql-ui" contenteditable="false">1.</span>Urutan <s>lama</s></li>'
            .'</ol>';
        $sanitizedQuill = JournalContent::sanitize($quillDomHtml);
        $this->assertStringContainsString('<ul><li>Poin <strong>Quill</strong></li></ul>', $sanitizedQuill);
        $this->assertStringContainsString('<ol><li>Urutan <s>lama</s></li></ol>', $sanitizedQuill);
        $this->assertStringNotContainsString('ql-ui', $sanitizedQuill);
        $this->assertStringNotContainsString('data-list', $sanitizedQuill);

        // Konten HTML kosong (hanya tag kosong) wajib ditolak sebagai required
        $this->actingAs($owner)
            ->from(route('journals.create'))
            ->post(route('journals.store'), [
                'title' => 'Jurnal Kosong WYSIWYG',
                'content' => '<p><br></p><b>   </b>',
                'status' => 'draft',
                'visibility' => 'private',
            ])
            ->assertRedirect(route('journals.create'))
            ->assertSessionHasErrors('content');

        // Konten rich-text valid dipertahankan aman sementara script/atribut berbahaya dibuang
        $dirtyHtml = '<h1 class="hack" onclick="alert(1)">Judul Besar</h1>'
            .'<p style="color:red">Paragraf <b onmouseover="evil()">tebal</b>, <i>miring</i>, <u>garis bawah</u></p>'
            .'<ul><li>Poin pertama</li></ul>'
            .'<blockquote>Kutipan</blockquote>'
            .'<script>alert("xss")</script>'
            .'<img src="x" onerror="alert(2)">'
            .'<a href="javascript:alert(3)">Klik bahaya</a>';

        $this->actingAs($owner)
            ->post(route('journals.store'), [
                'title' => 'Jurnal WYSIWYG Aman',
                'content' => $dirtyHtml,
                'status' => 'published',
                'visibility' => 'public',
            ])
            ->assertRedirect();

        $entry = JournalEntry::where('title', 'Jurnal WYSIWYG Aman')->firstOrFail();

        $this->assertStringContainsString('<h1>Judul Besar</h1>', $entry->content_encrypted);
        $this->assertStringContainsString('<b>tebal</b>', $entry->content_encrypted);
        $this->assertStringContainsString('<i>miring</i>', $entry->content_encrypted);
        $this->assertStringContainsString('<u>garis bawah</u>', $entry->content_encrypted);
        $this->assertStringContainsString('<ul><li>Poin pertama</li></ul>', $entry->content_encrypted);
        $this->assertStringContainsString('<blockquote>Kutipan</blockquote>', $entry->content_encrypted);
        $this->assertStringNotContainsString('<script>', $entry->content_encrypted);
        $this->assertStringNotContainsString('onclick', $entry->content_encrypted);
        $this->assertStringNotContainsString('onerror', $entry->content_encrypted);
        $this->assertStringNotContainsString('javascript:', $entry->content_encrypted);

        $detailResponse = $this->actingAs($owner)->get(route('journals.show', $entry))->assertOk();
        $detailResponse->assertSee('<h1>Judul Besar</h1>', false);
        $detailResponse->assertSee('<b>tebal</b>', false);
        $detailResponse->assertDontSee('<script>alert("xss")</script>', false);
        $detailResponse->assertDontSee('alert("xss")', false);

        $publicDetailResponse = $this->get(route('public-garden.show', $entry))->assertOk();
        $publicDetailResponse->assertSee('<h1>Judul Besar</h1>', false);
        $publicDetailResponse->assertDontSee('<script>alert("xss")</script>', false);
        $publicDetailResponse->assertDontSee('alert("xss")', false);

        // Ringkasan pratinjau dan teks polos AI bersih dari tag HTML mentah
        $excerpt = JournalContent::excerpt($entry->content_encrypted, 100);
        $this->assertStringNotContainsString('<h1>', $excerpt);
        $this->assertStringContainsString('Judul Besar', $excerpt);

        // Mode Edit tidak boleh menyembunyikan area tulis maupun metadata awal
        $editPage = $this->actingAs($owner)->get(route('journals.edit', $entry))->assertOk();
        $editPage->assertSee('hasRevealedEditor: true', false);
        $editHtml = $editPage->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="journal-top-meta-section"[^>]*style="display: none;"/', $editHtml);
        $this->assertDoesNotMatchRegularExpression('/id="journal-bottom-editor-section"[^>]*style="display: none;"/', $editHtml);
    }

    public function test_member_can_write_manual_tags_while_blocked_inactive_tags_remain_rejected(): void
    {
        $owner = $this->createMember('manual_tag_owner');
        $existingActive = Tag::create(['name' => 'syukur', 'is_active' => true]);
        Tag::create(['name' => 'terlarang', 'is_active' => false]);

        // Menulis tag yang sengaja dinonaktifkan admin tetap ditolak
        $this->actingAs($owner)
            ->from(route('journals.create'))
            ->post(route('journals.store'), [
                'title' => 'Jurnal Tag Terlarang',
                'content' => '<p>Coba tag nonaktif.</p>',
                'status' => 'draft',
                'visibility' => 'private',
                'custom_tags' => '#terlarang',
            ])
            ->assertRedirect(route('journals.create'))
            ->assertSessionHasErrors('tag_names.0');

        // Member bebas menulis tag baru (#mtk, #Tugas_CBT) maupun menyebut ulang tag aktif eksisting (#Syukur)
        $this->actingAs($owner)
            ->post(route('journals.store'), [
                'title' => 'Belajar MTK Dengan Tag Manual',
                'content' => '<p>Catatan belajar hari ini.</p>',
                'status' => 'published',
                'visibility' => 'public',
                'tags' => [$existingActive->id],
                'tag_names' => ['#Syukur', 'mtk'],
                'custom_tags' => '#tugas_cbt, #fokus-malam',
            ])
            ->assertRedirect();

        $entry = JournalEntry::where('title', 'Belajar MTK Dengan Tag Manual')->firstOrFail();
        $attachedNames = $entry->tags()->orderBy('name')->pluck('name')->all();

        $this->assertSame(['fokus-malam', 'mtk', 'syukur', 'tugas_cbt'], $attachedNames);
        $this->assertSame(1, Tag::where('name', 'syukur')->count());
        $this->assertTrue((bool) Tag::where('name', 'mtk')->value('is_active'));

        // Tag yang ditulis manual langsung dapat difilter di Public Garden
        $this->get(route('public-garden', ['tag' => 'mtk']))
            ->assertOk()
            ->assertSee('Belajar MTK Dengan Tag Manual', false);

        // Saat edit dengan sync_tags=1, member dapat memperbarui daftar tag manualnya
        $this->actingAs($owner)
            ->put(route('journals.update', $entry), [
                'title' => 'Belajar MTK Terupdate',
                'content' => '<p>Catatan belajar terupdate.</p>',
                'status' => 'published',
                'visibility' => 'public',
                'sync_tags' => '1',
                'custom_tags' => '#refleksi-diri',
            ])
            ->assertRedirect(route('journals.show', $entry));

        $this->assertSame(['refleksi-diri'], $entry->fresh()->tags()->pluck('name')->all());
    }

    public function test_saved_journal_normalizes_nbsp_and_renders_overflow_guards(): void
    {
        $owner = $this->createMember('overflow_guard_owner');

        // Konten HTML yang hanya berisi non-breaking space wajib ditolak sebagai kosong
        $this->actingAs($owner)
            ->from(route('journals.create'))
            ->post(route('journals.store'), [
                'title' => 'Hanya NBSP',
                'content' => "<p>&nbsp;\u{00A0}</p>",
                'status' => 'draft',
                'visibility' => 'private',
            ])
            ->assertRedirect(route('journals.create'))
            ->assertSessionHasErrors('content');

        $longToken = str_repeat('a', 180);
        $this->actingAs($owner)
            ->post(route('journals.store'), [
                'title' => 'Judul_'.$longToken,
                'content' => "<p>Paragraf&nbsp;panjang\u{00A0}dengan {$longToken}</p>",
                'status' => 'published',
                'visibility' => 'public',
            ])
            ->assertRedirect();

        $entry = JournalEntry::where('user_id', $owner->id)->firstOrFail();

        $this->assertStringNotContainsString("\u{00A0}", $entry->content_encrypted);
        $this->assertStringNotContainsString('&nbsp;', $entry->content_encrypted);
        $this->assertStringContainsString('<p>Paragraf panjang dengan '.$longToken.'</p>', $entry->content_encrypted);

        $detail = $this->actingAs($owner)->get(route('journals.show', $entry))->assertOk();
        $detail->assertSee('col-12 col-xl-8 min-w-0', false);
        $detail->assertSee('rf-rich-content', false);
        $detail->assertSee('rf-wrap-anywhere', false);

        $publicDetail = $this->get(route('public-garden.show', $entry))->assertOk();
        $publicDetail->assertSee('col-12 col-lg-8 min-w-0', false);
        $publicDetail->assertSee('rf-rich-content', false);
        $publicDetail->assertSee('rf-wrap-anywhere', false);
    }
}
