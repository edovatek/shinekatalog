<?php
namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
class PromoteSuperadmin extends Command {
    protected $signature='users:promote-superadmin {email}'; protected $description='Grant the platform Superadmin role to an existing account';
    public function handle(): int {$user=User::where('email',$this->argument('email'))->first();if(!$user){$this->error('User not found. Register the account first.');return self::FAILURE;}$user->update(['platform_role'=>'superadmin','account_status'=>'active']);$this->info("{$user->email} is now a Superadmin.");return self::SUCCESS;}
}
