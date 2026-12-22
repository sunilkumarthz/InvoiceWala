<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Production-safe default seeder: only creates/updates the admin login.
 * Credentials are read from the environment so no password lives in the code:
 *
 *   ADMIN_EMAIL=you@example.com ADMIN_PASSWORD=secret php artisan db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set; no admin user created.');

            return;
        }

        User::updateOrCreate(['email' => $email], ['name' => 'Admin', 'password' => Hash::make($password)]);
        $this->command?->info("Admin user {$email} is ready.");
    }
}
