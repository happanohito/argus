<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ResetAccountPassword
{
    public static function sendLink(string $email): bool
    {
        if (app()->isProduction() && ! self::deliverableMailer((string) config('mail.default'))) {
            return false;
        }

        try {
            Password::sendResetLink(['email' => Str::lower($email)]);
        } catch (TransportExceptionInterface) {
            Log::warning('Password reset email could not be sent.');
        }

        return true;
    }

    public static function reset(#[SensitiveParameter] array $credentials): string
    {
        return DB::transaction(function () use ($credentials): string {
            User::query()->where('email', $credentials['email'])->lockForUpdate()->first(['id']);

            return Password::reset($credentials, function (User $user, #[SensitiveParameter] string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                RevokeDatabaseSessions::for($user);
                event(new PasswordReset($user));
            });
        });
    }

    private static function deliverableMailer(string $mailer, array $visited = []): bool
    {
        // A composite mailer must never route reset emails to a log or an in-memory transport.
        if (in_array($mailer, $visited, true)) {
            return false;
        }

        $configuration = config("mail.mailers.{$mailer}", []);
        $transport = $configuration['transport'] ?? null;
        if (isset($configuration['url'])) {
            $configuration = (new ConfigurationUrlParser)->parseConfiguration($configuration);
            $transport = $configuration['driver'] ?? null;
        }
        if (! is_string($transport) || $transport === '' || in_array($transport, ['log', 'array'], true)) {
            return false;
        }

        if (! in_array($transport, ['failover', 'roundrobin'], true)) {
            return true;
        }

        $mailers = $configuration['mailers'] ?? [];

        return is_array($mailers) && $mailers !== []
            && array_all($mailers, fn (mixed $child): bool => is_string($child) && self::deliverableMailer($child, [...$visited, $mailer]));
    }
}
