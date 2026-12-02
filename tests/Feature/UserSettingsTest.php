<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username, string $accountStatus = 'active'): User
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
            'journal_recall_notifications_enabled' => true,
        ]);
        $user->roles()->attach($memberRole->id);

        return $user;
    }

    public function test_member_can_view_and_update_recall_notification_and_ignores_internal_fields(): void
    {
        $member = $this->createMember('settings_member');
        $originalEmail = $member->email;

        $this->actingAs($member)
            ->get(route('settings.recall.edit'))
            ->assertOk()
            ->assertViewIs('users.pengaturan-recall');

        $this->actingAs($member)
            ->put(route('settings.recall.update'), [
                'journal_recall_notifications_enabled' => '0',
                'account_status' => 'banned',
                'role' => 'admin',
                'email' => 'spoofed@example.com',
            ])
            ->assertRedirect(route('settings.recall.edit'));

        $member->refresh();
        $this->assertFalse($member->journal_recall_notifications_enabled);
        $this->assertSame('active', $member->account_status);
        $this->assertSame($originalEmail, $member->email);
        $this->assertFalse($member->hasRole('admin'));
    }

    public function test_member_can_update_profile_fields_with_unique_username_validation(): void
    {
        $member = $this->createMember('settings_profile_a');
        $this->createMember('taken_username');

        $this->actingAs($member)
            ->patch(route('settings.recall.update'), [
                'name' => 'Nama Baru',
                'username' => 'taken_username',
            ])
            ->assertSessionHasErrors('username');

        $this->actingAs($member)
            ->patch(route('settings.recall.update'), [
                'name' => 'Nama Baru Valid',
                'username' => 'settings_profile_updated',
                'bio' => 'Bio refleksi.',
            ])
            ->assertRedirect(route('settings.recall.edit'));

        $member->refresh();
        $this->assertSame('Nama Baru Valid', $member->name);
        $this->assertSame('settings_profile_updated', $member->username);
        $this->assertSame('Bio refleksi.', $member->bio);
    }

    public function test_non_member_and_suspended_member_cannot_update_recall_settings(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['username' => 'settings_admin']);
        $admin->roles()->attach($adminRole->id);

        $this->actingAs($admin)->get(route('settings.recall.edit'))->assertForbidden();

        $suspended = $this->createMember('settings_suspended', 'suspended');
        $this->actingAs($suspended)
            ->put(route('settings.recall.update'), ['journal_recall_notifications_enabled' => false])
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_member_can_upload_replace_and_remove_profile_avatar_with_2mb_limit(): void
    {
        Storage::fake('public');
        $member = $this->createMember('settings_avatar_user');

        // File melebihi 2MB (2048 KB) harus ditolak
        $oversized = UploadedFile::fake()->image('too-big.jpg')->size(2049);
        $this->actingAs($member)
            ->put(route('settings.recall.update'), [
                'avatar' => $oversized,
            ])
            ->assertSessionHasErrors('avatar');

        // File non-gambar harus ditolak
        $invalidFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');
        $this->actingAs($member)
            ->put(route('settings.recall.update'), [
                'avatar' => $invalidFile,
            ])
            ->assertSessionHasErrors('avatar');

        // Upload pertama berhasil dan tersimpan di disk public
        $firstAvatar = UploadedFile::fake()->image('avatar-satu.png', 200, 200);
        $this->actingAs($member)
            ->put(route('settings.recall.update'), [
                'avatar' => $firstAvatar,
            ])
            ->assertRedirect(route('settings.recall.edit'))
            ->assertSessionHas('success');

        $member->refresh();
        $firstPath = $member->avatar;
        $this->assertIsString($firstPath);
        $this->assertStringStartsWith('avatars/', $firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $this->actingAs($member)
            ->get(route('settings.recall.edit'))
            ->assertOk()
            ->assertSee('/storage/'.$firstPath, false);

        // Mengganti foto profil menghapus file lama dan menyimpan file baru
        $secondAvatar = UploadedFile::fake()->image('avatar-dua.webp', 200, 200);
        $this->actingAs($member)
            ->put(route('settings.recall.update'), [
                'avatar' => $secondAvatar,
            ])
            ->assertRedirect(route('settings.recall.edit'));

        $member->refresh();
        $secondPath = $member->avatar;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // Menghapus foto profil mengosongkan kolom avatar dan menghapus file dari storage
        $this->actingAs($member)
            ->put(route('settings.recall.update'), [
                'remove_avatar' => '1',
            ])
            ->assertRedirect(route('settings.recall.edit'));

        $member->refresh();
        $this->assertNull($member->avatar);
        Storage::disk('public')->assertMissing($secondPath);
    }
}
