<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PurgeUnverifiedRegistrations extends Command
{
    protected $signature = 'registrations:purge-unverified';
    protected $description = 'Delete unverified owner registrations and pending store reservations after 24 hours';

    public function handle(): int
    {
        $deleted = User::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<=', now()->subHours(24))
            ->whereDoesntHave('stores')
            ->delete();

        $this->info("Removed {$deleted} expired unverified registration(s).");
        return self::SUCCESS;
    }
}
