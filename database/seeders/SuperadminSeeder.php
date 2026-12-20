<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class SuperadminSeeder extends Seeder
{
    public function run(): void
    {
        $isLocal = app()->environment(['local', 'testing']);
        $email = config('shinekatalog.superadmin.email') ?: ($isLocal ? 'admin@shinekatalog.local' : null);
        $password = config('shinekatalog.superadmin.password') ?: ($isLocal ? 'ShineKatalog!Local2026' : null);
        $name = config('shinekatalog.superadmin.name') ?: 'ShineKatalog Superadmin';

        if (! $email || ! $password) {
            $this->command?->warn('Superadmin not seeded. Set SHINEKATALOG_SUPERADMIN_EMAIL and SHINEKATALOG_SUPERADMIN_PASSWORD.');
            return;
        }

        User::updateOrCreate(
            ['email' => strtolower($email)],
            [
                'name' => $name,
                'password' => $password,
                'email_verified_at' => now(),
                'platform_role' => 'superadmin',
                'account_status' => 'active',
            ]
        );

        $this->command?->info("Superadmin ready: {$email}");
        if ($isLocal && ! config('shinekatalog.superadmin.password')) {
            $this->command?->warn('Local default password is active. Configure a private password before any deployment.');
        }
    }
}
