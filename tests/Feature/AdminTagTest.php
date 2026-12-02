<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminTagTest extends TestCase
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

    public function test_non_admin_and_restricted_admin_cannot_manage_tags(): void
    {
        $member = $this->createUser('tag_member', 'member');
        $moderator = $this->createUser('tag_mod', 'moderator');
        $restrictedAdmin = $this->createUser('tag_res_admin', 'admin', 'restricted');

        $this->get(route('admin.tags.index'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.tags.index'))->assertForbidden();
        $this->actingAs($moderator)->post(route('admin.tags.store'), ['name' => 'cemas'])->assertForbidden();
        $this->actingAs($restrictedAdmin)->get(route('admin.tags.create'))->assertForbidden();
    }

    public function test_admin_can_create_update_unique_and_deactivate_tags_without_detaching_old_journals(): void
    {
        $this->assertFalse(Route::has('admin.tags.destroy'));

        $admin = $this->createUser('tag_admin', 'admin');
        $member = $this->createUser('tag_journal_member', 'member');

        $this->actingAs($admin)->get(route('admin.tags.index'))->assertOk()->assertViewIs('admin.tag');
        $this->actingAs($admin)->get(route('admin.tags.create'))->assertOk()->assertViewIs('admin.tag-baru');

        $this->actingAs($admin)
            ->post(route('admin.tags.store'), ['name' => '  syukur  '])
            ->assertRedirect(route('admin.tags.index'));
        $this->actingAs($admin)
            ->post(route('admin.tags.store'), ['name' => 'tenang'])
            ->assertRedirect(route('admin.tags.index'));

        $syukur = Tag::where('name', 'syukur')->firstOrFail();
        $this->assertTrue($syukur->is_active);

        // Duplikat nama ditolak
        $this->actingAs($admin)
            ->post(route('admin.tags.store'), ['name' => 'syukur'])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)->get(route('admin.tags.edit', $syukur))->assertOk()->assertViewIs('admin.tag-edit');

        // Update dengan nama dirinya sendiri tetap valid (ignore ID sendiri)
        $this->actingAs($admin)
            ->put(route('admin.tags.update', $syukur), [
                'name' => 'syukur',
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.tags.index'));

        // Update ke nama tag lain yang sudah ada ditolak
        $this->actingAs($admin)
            ->patch(route('admin.tags.update', $syukur), ['name' => 'tenang'])
            ->assertSessionHasErrors('name');

        $journal = JournalEntry::forceCreate([
            'user_id' => $member->id,
            'title' => 'Jurnal dengan Tag',
            'content_encrypted' => 'Konten refleksi.',
            'status' => 'published',
            'visibility' => 'private',
            'moderation_status' => 'visible',
        ]);
        $journal->tags()->attach([$syukur->id]);

        // Nonaktifkan tag tanpa melepaskan relasi pada jurnal lama
        $this->actingAs($admin)
            ->patch(route('admin.tags.deactivate', $syukur))
            ->assertRedirect(route('admin.tags.index'));

        $this->assertFalse($syukur->fresh()->is_active);
        $this->assertTrue($journal->fresh()->tags->contains('id', $syukur->id));

        // Tag nonaktif tidak ditawarkan pada form jurnal baru, namun tetap dipertahankan saat edit jurnal lama
        $createResponse = $this->actingAs($member)->get(route('journals.create'))->assertOk();
        $this->assertFalse($createResponse->viewData('tags')->contains('id', $syukur->id));

        $editResponse = $this->actingAs($member)->get(route('journals.edit', $journal))->assertOk();
        $this->assertTrue($editResponse->viewData('tags')->contains('id', $syukur->id));
    }
}
