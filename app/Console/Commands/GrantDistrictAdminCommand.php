<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Bootstrap elevated District Admin for an existing SoR user (e.g. Mel).
 */
class GrantDistrictAdminCommand extends Command
{
    protected $signature = 'dc:grant-district-admin
                            {email : User email to grant}
                            {--also-manager : Also set District Manager (ops)}';

    protected $description = 'Grant elevated District Admin (and optionally District Manager) to a user by email';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error("No user found for {$email}. Create the person in Users first.");

            return self::FAILURE;
        }

        $user->is_district_admin = true;
        if ($this->option('also-manager')) {
            $user->is_district_manager = true;
            $user->is_district_view = false;
        }
        $user->save();

        $this->info("Granted District Admin to {$user->email} (id {$user->id}).");
        if ($user->is_district_manager) {
            $this->info('District Manager is also set.');
        }

        return self::SUCCESS;
    }
}
