<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('administer', fn (User $user): bool => $user->is_admin === true);

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(Str::limit(trim($email), 255, '')) : '';

            return [
                Limit::perMinute(20)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('user:'.$email.'|'.$request->ip()),
            ];
        });

        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));

        ResetPassword::toMailUsing(function (User $user, #[\SensitiveParameter] string $token): MailMessage {
            $path = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false);

            return (new MailMessage)
                ->subject('argusのパスワード再設定')
                ->line('パスワードの再設定リクエストを受け付けました。')
                ->action('パスワードを再設定', rtrim(config('app.url'), '/').$path)
                ->line('このリンクは発行から'.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').'分間有効です。')
                ->line('再設定を依頼していない場合は、このメールを破棄してください。');
        });
    }
}
