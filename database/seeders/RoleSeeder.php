<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'name' => 'member',
                'description' => 'Pengguna standar yang dapat menulis jurnal dan berinteraksi dalam komunitas.',
            ],
            [
                'name' => 'moderator',
                'description' => 'Pengguna dengan wewenang meninjau laporan dan mengambil tindakan moderasi konten.',
            ],
            [
                'name' => 'admin',
                'description' => 'Administrator dengan akses penuh pengelolaan pengguna, role, dan data master.',
            ],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role['name']], $role);
        }
    }
}
