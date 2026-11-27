<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'owner@example.com'],
            [
                'name' => 'Owner Example',
                'password' => Hash::make('password123'),
                'role' => 'owner',
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'staff@example.com'],
            [
                'name' => 'Staff Example',
                'password' => Hash::make('password123'),
                'role' => 'staff',
            ]
        );
    }
}