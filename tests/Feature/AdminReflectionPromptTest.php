<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\ReflectionPrompt;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminReflectionPromptTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $username, string $roleName, string $accountStatus = 'active'): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_non_admin_and_restricted_admin_cannot_manage_prompts(): void
    {
        $member = $this->createUser('prompt_member', 'member');
        $moderator = $this->createUser('prompt_mod', 'moderator');
        $restrictedAdmin = $this->createUser('prompt_res_admin', 'admin', 'restricted');

        $this->get(route('admin.prompts.index'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.prompts.index'))->assertForbidden();
        $this->actingAs($moderator)->post(route('admin.prompts.store'), [])->assertForbidden();
        $this->actingAs($restrictedAdmin)->get(route('admin.prompts.create'))->assertForbidden();
    }

    public function test_admin_can_create_update_and_deactivate_prompt_preserving_old_journals(): void
    {
        $this->assertFalse(Route::has('admin.prompts.destroy'));

        $admin = $this->createUser('prompt_admin', 'admin');
        $member = $this->createUser('prompt_journal_member', 'member');

        $this->actingAs($admin)->get(route('admin.prompts.index'))->assertOk()->assertViewIs('admin.prompt');
        $this->actingAs($admin)->get(route('admin.prompts.create'))->assertOk()->assertViewIs('admin.prompt-baru');

        $this->actingAs($admin)
            ->post(route('admin.prompts.store'), [
                'title' => 'Refleksi Pikiran Otomatis',
                'question' => 'Pikiran apa yang muncul paling kuat hari ini?',
                'topic' => 'cognitive',
            ])
            ->assertRedirect(route('admin.prompts.index'));

        $prompt = ReflectionPrompt::firstOrFail();
        $this->assertTrue($prompt->is_active);

        $journal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'reflection_prompt_id' => $prompt->id,
            'title' => 'Jurnal dengan Prompt',
            'content_encrypted' => 'Konten refleksi.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.prompts.edit', $prompt))
            ->assertOk()
            ->assertViewIs('admin.prompt-edit');

        // PATCH parsial mempertahankan field yang absen
        $this->actingAs($admin)
            ->patch(route('admin.prompts.update', $prompt), [
                'topic' => 'cbt',
            ])
            ->assertRedirect(route('admin.prompts.index'));

        $prompt->refresh();
        $this->assertSame('cbt', $prompt->topic);
        $this->assertSame('Refleksi Pikiran Otomatis', $prompt->title);

        // Nonaktifkan melalui is_active = false tanpa menghapus prompt atau mengubah jurnal lama
        $this->actingAs($admin)
            ->patch(route('admin.prompts.deactivate', $prompt))
            ->assertRedirect(route('admin.prompts.index'));

        $this->assertFalse($prompt->fresh()->is_active);
        $this->assertSame($prompt->id, $journal->fresh()->reflection_prompt_id);

        // Prompt nonaktif tidak ditawarkan pada form jurnal baru, namun tetap dimuat pada edit jurnal lama
        $createResponse = $this->actingAs($member)->get(route('journals.create'))->assertOk();
        $this->assertFalse($createResponse->viewData('prompts')->contains('id', $prompt->id));

        $editResponse = $this->actingAs($member)->get(route('journals.edit', $journal))->assertOk();
        $this->assertTrue($editResponse->viewData('prompts')->contains('id', $prompt->id));
    }
}
