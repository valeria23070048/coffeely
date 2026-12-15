<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $datos = [
            'name' => 'cafeteria',
            'password' => Hash::make('cafeteria123'),
        ];

        if (Schema::hasColumn('users', 'role')) {
            $datos['role'] = 'cafeteria';
        } elseif (Schema::hasColumn('users', 'rol')) {
            $datos['rol'] = 'cafeteria';
        } elseif (Schema::hasColumn('users', 'is_admin')) {
            $datos['is_admin'] = true;
        }

        User::firstOrCreate(
            ['email' => 'cafeteria@coffeely.com'],
            $datos
        );
    }
}
