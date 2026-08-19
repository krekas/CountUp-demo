<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Alison Reid', 'email' => 'admin@poolstock.test', 'role' => UserRole::Administrator],
            ['name' => 'Marcus Chen', 'email' => 'manager@poolstock.test', 'role' => UserRole::InventoryManager],
            ['name' => 'Tania Whitfield', 'email' => 'office@poolstock.test', 'role' => UserRole::OfficeStaff],
        ];

        foreach ($users as $user) {
            User::query()->updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'role' => $user['role'],
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
