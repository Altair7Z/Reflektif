<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\JournalEntry;
use App\Models\JournalFollowup;
use App\Models\ReflectionPrompt;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentUiAndPdfExportTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username, string $status = 'active'): User
    {
        $role = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $status,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_journal_detail_views_render_comment_edit_ui_only_for_authorized_owners(): void
    {
        $author = $this->createMember('comment_ui_author');
        $commentOwner = $this->createMember('comment_ui_owner');
        $otherMember = $this->createMember('comment_ui_other');
        $restrictedOwner = $this->createMember('comment_ui_restricted', 'restricted');

        $journal = JournalEntry::forceCreate([
            'user_id' => $author->id,
            'title' => 'Jurnal Diskusi Komentar',
            'content_encrypted' => '<p>Refleksi bersama komunitas.</p>',
            'status' => 'published',
            'visibility' => 'public',
            'moderation_status' => 'visible',
        ]);

        $ownerComment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $commentOwner->id,
            'body' => 'Komentar milik saya.',
            'moderation_status' => 'visible',
        ]);

        $restrictedComment = Comment::forceCreate([
            'journal_entry_id' => $journal->id,
            'user_id' => $restrictedOwner->id,
            'body' => 'Komentar akun restricted.',
            'moderation_status' => 'visible',
        ]);

        Model::preventLazyLoading();

        try {
            // Pemilik komentar melihat tombol & form edit di users/detail-jurnal maupun public-garden.show
            foreach ([route('journals.show', $journal), route('public-garden.show', $journal)] as $url) {
                $ownerResponse = $this->actingAs($commentOwner)->get($url);
                $ownerResponse->assertOk();
                $ownerResponse->assertSee('edit-comment-form-'.$ownerComment->id, false);
                $ownerResponse->assertSee(route('comments.update', $ownerComment), false);
                $ownerResponse->assertSee('toggleEditComment('.$ownerComment->id.')', false);
                $ownerResponse->assertDontSee('edit-comment-form-'.$restrictedComment->id, false);
            }

            // Anggota lain tidak melihat form edit komentar orang lain
            $otherResponse = $this->actingAs($otherMember)->get(route('journals.show', $journal));
            $otherResponse->assertOk();
            $otherResponse->assertDontSee('edit-comment-form-'.$ownerComment->id, false);

            // Akun restricted tidak boleh melihat form edit komentar miliknya (sesuai CommentPolicy::update)
            $restrictedResponse = $this->actingAs($restrictedOwner)->get(route('journals.show', $journal));
            $restrictedResponse->assertOk();
            $restrictedResponse->assertDontSee('edit-comment-form-'.$restrictedComment->id, false);
        } finally {
            Model::preventLazyLoading(false);
        }

        // Validasi gagal saat edit komentar membuka kembali form edit dengan pesan error terarah
        $failedEdit = $this->actingAs($commentOwner)
            ->from(route('journals.show', $journal))
            ->followingRedirects()
            ->put(route('comments.update', $ownerComment), [
                'comment_edit_id' => $ownerComment->id,
                'body' => '   ',
            ]);
        $failedEdit->assertOk();
        $failedEdit->assertSee('Isi komentar wajib diisi.');
    }

    public function test_journal_edit_and_detail_show_pdf_export_button_and_owner_can_download_pdf(): void
    {
        $owner = $this->createMember('pdf_owner');
        $other = $this->createMember('pdf_other');
        $prompt = ReflectionPrompt::create([
            'title' => 'Prompt Syukur',
            'question' => 'Hal kecil apa yang patut disyukuri hari ini?',
            'topic' => 'syukur',
            'is_active' => true,
        ]);
        $tag = Tag::create(['name' => 'refleksi', 'is_active' => true]);

        $originalOpenedAt = now()->subDays(5)->startOfSecond();
        $journal = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => 'Jurnal Ekspor PDF',
            'content_encrypted' => '<h2>Hari yang Tenang</h2><p>Saya menulis dengan <strong>kesadaran penuh</strong>.</p>',
            'status' => 'published',
            'visibility' => 'public',
            'energy_score' => 4,
            'moderation_status' => 'visible',
            'published_at' => now()->subDays(5),
            'last_owner_opened_at' => $originalOpenedAt,
        ]);
        $journal->tags()->attach($tag->id);

        JournalFollowup::create([
            'journal_entry_id' => $journal->id,
            'body' => 'Setelah ditinjau ulang, langkah ini terasa tepat.',
            'energy_score' => 5,
        ]);

        // Halaman Create tidak memiliki tombol Ekspor PDF; Edit dan Detail memilikinya
        $this->actingAs($owner)->get(route('journals.create'))
            ->assertOk()
            ->assertDontSee('Ekspor PDF', false);

        $this->actingAs($owner)->get(route('journals.edit', $journal))
            ->assertOk()
            ->assertSee(route('journals.export-pdf', $journal), false)
            ->assertSee('Ekspor PDF', false);

        // Pastikan download PDF tidak mengubah last_owner_opened_at dan menghasilkan berkas PDF valid
        $pdfResponse = $this->actingAs($owner)->get(route('journals.export-pdf', $journal));
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
        $this->assertStringContainsString('attachment;', (string) $pdfResponse->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());
        $this->assertSame($originalOpenedAt->toDateTimeString(), $journal->fresh()->last_owner_opened_at->toDateTimeString());

        $this->actingAs($owner)->get(route('journals.show', $journal))
            ->assertOk()
            ->assertSee(route('journals.export-pdf', $journal), false)
            ->assertSee('Ekspor PDF', false);

        // Jurnal archived tetap dapat diekspor pemilik melalui detail page
        $journal->update(['status' => 'archived']);
        $this->actingAs($owner)->get(route('journals.export-pdf', $journal))->assertOk();

        // Pengguna lain dan tamu ditolak
        $this->actingAs($other)->get(route('journals.export-pdf', $journal))->assertForbidden();
        auth()->logout();
        $this->get(route('journals.export-pdf', $journal))->assertRedirect(route('login'));
    }
}
