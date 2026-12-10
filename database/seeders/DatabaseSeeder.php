<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $developer = User::firstOrCreate(
            ['email' => 'developer@example.test'],
            ['name' => 'Developer', 'password' => 'argus-local-dev'],
        );

        $developer->forceFill(['is_admin' => true])->save();
    }
}
