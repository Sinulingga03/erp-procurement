<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class PurchasingUserSeeder extends Seeder
{
    /**
     * Seed akun tim purchasing & manajemen purchasing dengan password default
     * dan flag wajib ganti password saat login pertama.
     */
    public function run(): void
    {
        $requiredRoles = [
            'pic-purchasing',
            'super-admin',
            'manajemen-purchasing',
        ];

        foreach ($requiredRoles as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

        $accounts = [
            ['name' => 'Chantika', 'roles' => ['pic-purchasing']],
            ['name' => 'Ari', 'roles' => ['pic-purchasing']],
            ['name' => 'Budi', 'roles' => ['pic-purchasing']],
            ['name' => 'Mada', 'roles' => ['pic-purchasing']],
            ['name' => 'Qornan', 'roles' => ['pic-purchasing']],
            ['name' => 'Ani', 'roles' => ['pic-purchasing']],
            ['name' => 'Elina', 'roles' => ['pic-purchasing']],
            ['name' => 'Edwin', 'roles' => ['pic-purchasing']],
            ['name' => 'Mario', 'roles' => ['super-admin', 'manajemen-purchasing']],
            ['name' => 'Suherman', 'roles' => ['super-admin', 'manajemen-purchasing']],
            ['name' => 'Prilli', 'roles' => ['pic-purchasing']],
            ['name' => 'Nova', 'roles' => ['pic-purchasing']],
            ['name' => 'Bela', 'roles' => ['pic-purchasing']],
            ['name' => 'Syarif', 'roles' => ['pic-purchasing']],
            ['name' => 'Teddy', 'roles' => ['pic-purchasing']],
            ['name' => 'Tomi', 'roles' => ['pic-purchasing']],
            ['name' => 'Akhmad', 'roles' => ['pic-purchasing']],
            ['name' => 'Ananta', 'roles' => ['super-admin', 'manajemen-purchasing']],
        ];

        foreach ($accounts as $account) {
            $email = strtolower($account['name']).'@sim.com';

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $account['name'],
                    'password' => Hash::make('password'),
                    'must_change_password' => true,
                ]
            );

            $user->syncRoles($account['roles']);
        }
    }
}
