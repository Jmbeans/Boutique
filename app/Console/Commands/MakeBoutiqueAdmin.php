<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeBoutiqueAdmin extends Command
{
    protected $signature = 'boutique:make-admin {email : Email address for the owner account}';

    protected $description = 'Create or promote an RM Boutique owner account';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();
        if ($user) {
            if (! $this->confirm("Promote {$email} to owner/admin?")) {
                return self::FAILURE;
            }

            $attributes = ['role' => 'admin', 'is_active' => true, 'has_login' => true];
            if (! $user->has_login) {
                $password = (string) $this->secret('Set an admin password (at least 12 characters)');
                $confirmation = (string) $this->secret('Confirm the password');
                if (mb_strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
                    $this->error('The password must be at least 12 characters and both entries must match.');

                    return self::FAILURE;
                }
                $attributes['password_hash'] = Hash::make($password);
            }
            $user->forceFill($attributes)->save();
            $this->info('The existing account now has owner/admin access.');

            return self::SUCCESS;
        }

        $name = trim((string) $this->ask('Owner full name'));
        if ($name === '') {
            $this->error('A name is required.');

            return self::FAILURE;
        }

        $phone = trim((string) $this->ask('Mobile number'));
        if (mb_strlen($phone) < 7 || mb_strlen($phone) > 30) {
            $this->error('Enter a mobile number between 7 and 30 characters.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Choose a password (at least 12 characters)');
        $confirmation = (string) $this->secret('Confirm the password');
        if (mb_strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
            $this->error('The password must be at least 12 characters and both entries must match.');

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'password_hash' => Hash::make($password),
            'role' => 'admin',
            'is_active' => true,
            'has_login' => true,
        ]);

        $this->info('Owner/admin account created.');

        return self::SUCCESS;
    }
}
