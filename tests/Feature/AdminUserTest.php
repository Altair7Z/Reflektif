<?php

namespace Tests\Feature;

use App\Models\GoogleConnection;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $username, string $roleName, string $accountStatus = 'active', array $overrides = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create(array_merge([
            'username' => $username,
            'account_status' => $accountStatus,
        ], $overrides));
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_only_active_admin_can_access_admin_users_routes(): void
    {
        $member = $this->createUser('adm_usr_member', 'member');
        $moderator = $this->createUser('adm_usr_mod', 'moderator');
        $restrictedAdmin = $this->createUser('adm_usr_res', 'admin', 'restricted');

        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($restrictedAdmin)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($restrictedAdmin)->patch(route('admin.users.roles.update', $member), ['role_ids' => [1]])->assertForbidden();
    }

    public function test_admin_users_datatables_escapes_output_excludes_sensitive_fields_and_filters_server_side(): void
    {
        $admin = $this->createUser('dt_admin', 'admin');
        $xssMember = $this->createUser('dt_member_xss', 'member', 'restricted', [
            'name' => '<script>alert("xss")</script> Member',
        ]);

        GoogleConnection::create([
            'user_id' => $xssMember->id,
            'google_user_id' => 'g-uid-123',
            'access_token_encrypted' => 'secret-token-never-exposed',
            'refresh_token_encrypted' => 'secret-refresh-never-exposed',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertViewIs('admin.pengguna');

        $jsonResponse = $this->actingAs($admin)
            ->getJson(route('admin.users.index', [
                'draw' => 1,
                'account_status' => 'restricted',
                'role' => 'member',
                'search' => ['value' => 'Member'],
            ]))
            ->assertOk();

        $rows = $jsonResponse->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame($xssMember->id, $rows[0]['id']);
        $this->assertStringNotContainsString('<script>', $rows[0]['name']);
        $this->assertArrayNotHasKey('password', $rows[0]);
        $this->assertArrayNotHasKey('remember_token', $rows[0]);
        $this->assertArrayNotHasKey('access_token_encrypted', $rows[0]);
        $this->assertArrayNotHasKey('refresh_token_encrypted', $rows[0]);
    }

    public function test_admin_can_view_detail_and_assign_existing_roles_without_self_demotion_or_status_mutation(): void
    {
        $this->assertFalse(Route::has('admin.users.destroy'));

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $moderatorRole = Role::firstOrCreate(['name' => 'moderator']);
        $memberRole = Role::firstOrCreate(['name' => 'member']);

        $admin = $this->createUser('role_admin', 'admin');
        $target = $this->createUser('role_target', 'member');

        $this->actingAs($admin)
            ->get(route('admin.users.show', $target))
            ->assertOk()
            ->assertViewIs('admin.pengguna-detail');

        // Admin tidak bisa menghapus role admin dari dirinya sendiri
        $this->actingAs($admin)
            ->patch(route('admin.users.roles.update', $admin), [
                'role_ids' => [$memberRole->id],
            ])
            ->assertSessionHasErrors('role_ids');
        $this->assertTrue($admin->fresh()->hasRole('admin'));

        // Role yang tidak ada di master table ditolak (tidak auto-create role)
        $this->actingAs($admin)
            ->patch(route('admin.users.roles.update', $target), [
                'role_ids' => [999999],
            ])
            ->assertSessionHasErrors('role_ids.0');

        // Assign role master sah dan spoofing account_status tidak mengubah status akun langsung
        $this->actingAs($admin)
            ->patch(route('admin.users.roles.update', $target), [
                'role_ids' => [$memberRole->id, $moderatorRole->id],
                'account_status' => 'banned',
            ])
            ->assertRedirect(route('admin.users.show', $target));

        $target->refresh();
        $this->assertTrue($target->hasRole('moderator'));
        $this->assertTrue($target->hasRole('member'));
        $this->assertSame('active', $target->account_status);
        $this->assertDatabaseCount('roles', 3);
    }
}
