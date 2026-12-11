<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class RevokeDatabaseSessions
{
    public static function for(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->getKey())
                ->delete();
        }
    }
}
