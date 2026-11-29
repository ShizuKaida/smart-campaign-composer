<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        $demo = config('demo.user');

        User::query()->firstOrCreate(
            ['email' => $demo['email']],
            ['name' => $demo['name'], 'password' => $demo['password']],
        );
    }
}
