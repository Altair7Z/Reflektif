<?php

namespace Tests\Feature;

use App\Models\AiInteraction;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use App\Support\AiOutputFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUiAndNavbarProfileTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username, string $name = 'Penulis Reflektif'): User
    {
        $role = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'name' => $name,
            'username' => $username,
            'account_status' => 'active',
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_ai_output_formatter_renders_markdown_as_safe_wysiwyg_html(): void
    {
        $markdown = "### Langkah Refleksi\n\n**Fokus utama** dan *perasaan*:\n- Catat `pemicu` utama\n- Tarik napas perlahan\n\n> Pikiran bukan selalu fakta.";

        $html = AiOutputFormatter::toSafeHtml($markdown);

        $this->assertStringContainsString('<h3>Langkah Refleksi</h3>', $html);
        $this->assertStringContainsString('<strong>Fokus utama</strong>', $html);
        $this->assertStringContainsString('<em>perasaan</em>', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringContainsString('<li>Catat <code>pemicu</code> utama</li>', $html);
        $this->assertStringContainsString('<blockquote>', $html);
        $this->assertStringNotContainsString('**Fokus utama**', $html);
        $this->assertStringNotContainsString('### Langkah Refleksi', $html);

        $xssInput = "Aman.\n\n<script>alert('xss')</script><img src=x onerror=alert(1)>\n[Tautan bahaya](javascript:alert(1))";
        $sanitized = AiOutputFormatter::toSafeHtml($xssInput);

        $this->assertStringNotContainsString('<script', $sanitized);
        $this->assertStringNotContainsString('<img', $sanitized);
        $this->assertStringNotContainsString('onerror=', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
    }

    public function test_journal_detail_and_riwayat_ai_render_formatted_collapsible_dropdowns_and_overflow_guards(): void
    {
        $owner = $this->createMember('ai_ui_owner', 'Nadia Reflektif');
        $journal = JournalEntry::forceCreate([
            'user_id' => $owner->id,
            'title' => 'Jurnal Pengujian Output AI',
            'content_encrypted' => 'Hari ini saya belajar menenangkan pikiran.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
            'recall_pending_at' => now()->subDay(),
        ]);

        AiInteraction::forceCreate([
            'journal_entry_id' => $journal->id,
            'interaction_type' => 'socratic',
            'question' => 'Pertanyaan lama tentang tekanan kerja',
            'response' => "- **Poin lama**: beri jeda sejenak\n- Evaluasi ekspektasi",
            'model' => 'gemini-flash',
            'created_at' => now()->subHour(),
        ]);

        AiInteraction::forceCreate([
            'journal_entry_id' => $journal->id,
            'interaction_type' => 'socratic',
            'question' => 'Pertanyaan terbaru tentang batas diri dan SuperLongWordWithoutSpaces_'.str_repeat('x', 80),
            'response' => "### Refleksi Inti\n\nCoba lihat **fakta objektif** dan tautan https://example.com/".str_repeat('a', 80),
            'model' => 'gemini-flash',
            'created_at' => now(),
        ]);

        AiInteraction::forceCreate([
            'journal_entry_id' => $journal->id,
            'interaction_type' => 'journal_recap',
            'question' => null,
            'response' => '**Ringkasan**: Kamu mulai mengenali *pola pikir* seimbang.',
            'model' => 'gemini-flash',
            'source_journal_updated_at' => $journal->updated_at,
            'created_at' => now()->subMinutes(10),
        ]);

        // 1. Halaman Detail Jurnal: dropdown AI Socratic (pertama terbuka, kedua tertutup) & output terformat
        $detailResponse = $this->actingAs($owner)->get(route('journals.show', $journal));
        $detailResponse->assertOk();
        $detailHtml = $detailResponse->getContent();
        $this->assertMatchesRegularExpression('/<details\s+class="rf-card rf-ai-card rf-ai-dropdown"\s+open\s*>/', $detailHtml);
        $this->assertMatchesRegularExpression('/<details\s+class="rf-card rf-ai-card rf-ai-dropdown"\s*>/', $detailHtml);
        $detailResponse->assertSee('class="rf-ai-dropdown-trigger', false);
        $detailResponse->assertSee('<h3>Refleksi Inti</h3>', false);
        $detailResponse->assertSee('<strong>fakta objektif</strong>', false);
        $detailResponse->assertSee('<strong>Ringkasan</strong>', false);
        $detailResponse->assertSee('<em>pola pikir</em>', false);
        $detailResponse->assertDontSee('**fakta objektif**', false);
        $detailResponse->assertDontSee('**Ringkasan**', false);

        // 2. Halaman Riwayat AI: daftar dropdown collapsible untuk seluruh interaksi AI
        $historyResponse = $this->actingAs($owner)->get(route('journals.ai-interactions.index', $journal));
        $historyResponse->assertOk();
        $historyHtml = $historyResponse->getContent();
        $this->assertMatchesRegularExpression('/<details\s+class="rf-card rf-ai-card rf-ai-dropdown"\s+open\s*>/', $historyHtml);
        $this->assertMatchesRegularExpression('/<details\s+class="rf-card rf-ai-card rf-ai-dropdown"\s*>/', $historyHtml);
        $historyResponse->assertSee('<h3>Refleksi Inti</h3>', false);
        $historyResponse->assertSee('<strong>Poin lama</strong>', false);
        $historyResponse->assertSee('<strong>Ringkasan</strong>', false);
        $historyResponse->assertDontSee('**Poin lama**', false);
    }

    public function test_member_navbar_links_profile_avatar_and_name_to_user_profile_page(): void
    {
        $member = $this->createMember('nadia_reflektif', 'Nadia Reflektif');
        $expectedProfileUrl = route('profil-penulis-guest', ['username' => $member->username]);

        $dashboard = $this->actingAs($member)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('<a href="'.$expectedProfileUrl.'"', false);
        $dashboard->assertSee('class="d-flex align-items-center gap-2 text-decoration-none rf-navbar-profile', false);
        $dashboard->assertSee($member->name);

        $profilePage = $this->actingAs($member)->get($expectedProfileUrl);
        $profilePage->assertOk();
        $profilePage->assertSee($member->name);
        $profilePage->assertSee('@'.$member->username);
    }
}
