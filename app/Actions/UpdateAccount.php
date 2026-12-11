<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class UpdateAccount
{
    public static function update(User $actor, User $account, #[SensitiveParameter] array $attributes): void
    {
        $passwordChanged = isset($attributes['password']);

        try {
            DB::transaction(function () use ($actor, $account, $attributes, $passwordChanged): void {
                // Lock administrators in the same order so concurrent changes cannot remove the last one.
                $accounts = User::query()
                    ->where('is_admin', true)
                    ->orWhereKey([$actor->getKey(), $account->getKey()])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if (! $accounts->get($actor->getKey())?->is_admin) {
                    throw new AuthorizationException;
                }

                $target = $accounts->get($account->getKey());
                if ($target === null) {
                    throw (new ModelNotFoundException)->setModel(User::class, [$account->getKey()]);
                }

                $isAdmin = $attributes['role'] === 'admin';
                if ($target->is_admin && ! $isAdmin && $accounts->where('is_admin', true)->count() === 1) {
                    throw ValidationException::withMessages(['role' => '最後の管理者は一般ユーザーに変更できません。']);
                }

                if ($target->email !== $attributes['email'] || $passwordChanged) {
                    Password::deleteToken($target);
                    $target->remember_token = Str::random(60);
                }

                $target->forceFill([
                    'name' => $attributes['name'],
                    'email' => $attributes['email'],
                    'is_admin' => $isAdmin,
                ]);

                if ($passwordChanged) {
                    $target->password = Hash::make($attributes['password']);
                    RevokeDatabaseSessions::for($target);
                }

                $target->save();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'このメールアドレスはすでに使われています。']);
        }
    }
}
