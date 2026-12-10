<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GrantAdmin extends Command
{
    protected $signature = 'argus:user:grant-admin {email}';

    protected $description = 'Grant administrator access to an existing argus user';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => true])->save();
        $this->info('Administrator access granted.');

        return self::SUCCESS;
    }
}
