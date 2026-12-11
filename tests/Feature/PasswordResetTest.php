<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('offers password recovery to a guest', function () {
    $this->get(route('password.request'))->assertOk()->assertViewHas('page', 'password-reset')
        ->assertViewHas('props', fn (array $props) => $props['resetting'] === false);

    $this->actingAs(User::factory()->create())->get(route('password.request'))
        ->assertRedirect(route('servers.index'));
});

it('does not reveal registered addresses and emails a link using the configured app URL', function () {
    Notification::fake();
    config(['app.url' => 'https://argus.example.test']);
    $user = User::factory()->create(['email' => 'developer@example.test']);
    $status = '登録済みのメールアドレスであれば、再設定リンクを送信しました。';

    $this->post(route('password.email'), ['email' => 'unknown@example.test'])
        ->assertRedirect(route('password.request'))->assertSessionHas('status', $status);
    Notification::assertNothingSent();

    $this->post(route('password.email'), ['email' => 'Developer@example.test'])
        ->assertRedirect(route('password.request'))->assertSessionHas('status', $status);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $link = $notification->toMail($user)->actionUrl;
        $path = route('password.reset', ['token' => $notification->token, 'email' => $user->email], absolute: false);
        $tokenHash = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');

        return $link === 'https://argus.example.test'.$path && Hash::check($notification->token, $tokenHash);
    });
});

it('uses a reset token once, revokes prior database sessions, and accepts only the new password', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $oldRememberToken = $user->getRememberToken();
    $oldSession = Str::random(40);
    $unrelatedSession = Str::random(40);
    DB::table('sessions')->insert([
        ['id' => $oldSession, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ['id' => $unrelatedSession, 'user_id' => $otherUser->id, 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $token = Password::createToken($user);
    $reset = route('password.reset', ['token' => $token, 'email' => $user->email]);
    $update = route('password.update', ['token' => $token]);
    $password = 'new argus password';

    $page = $this->get($reset)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertViewHas('props', fn (array $props) => $props['resetting'] && $props['email'] === $user->email);
    expect($page->headers->get('Cache-Control'))->toContain('no-store');

    $data = ['email' => $user->email, 'password' => $password, 'password_confirmation' => $password];
    $this->post($update, $data)->assertRedirect(route('login'))->assertSessionHas('status');
    $this->assertGuest();
    expect(Hash::check($password, $user->refresh()->password))->toBeTrue()
        ->and($user->getRememberToken())->not->toBe($oldRememberToken);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    $this->assertDatabaseMissing('sessions', ['id' => $oldSession]);
    $this->assertDatabaseHas('sessions', ['id' => $unrelatedSession]);

    $this->post($update, [...$data, 'password' => 'different password', 'password_confirmation' => 'different password'])
        ->assertRedirect($reset)->assertSessionHasErrors('request');

    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->post(route('login'), ['email' => $user->email, 'password' => $password])->assertRedirect(route('servers.index'));
    $this->assertAuthenticatedAs($user);
});

it('rejects malformed passwords and expired tokens without flashing passwords', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $reset = route('password.reset', ['token' => $token, 'email' => $user->email]);
    $update = route('password.update', ['token' => $token]);

    $longPassword = str_repeat('あ', 25);
    $this->post($update, ['email' => $user->email, 'password' => $longPassword, 'password_confirmation' => $longPassword])
        ->assertRedirect($reset)->assertSessionHasErrors(['password' => 'パスワードが長すぎるか、使用できない文字が含まれています。'])
        ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');

    $this->post($update, ['email' => $user->email, 'password' => 'new argus password', 'password_confirmation' => 'different password'])
        ->assertRedirect($reset)->assertSessionHasErrors('password');

    $this->travel(61)->minutes();
    $this->post($update, ['email' => $user->email, 'password' => 'new argus password', 'password_confirmation' => 'new argus password'])
        ->assertRedirect($reset)->assertSessionHasErrors('request');

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('invalidates a non-database session after its password hash changes', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('servers.index'))->assertOk();
    expect(session()->has('password_hash_web'))->toBeTrue();

    $user->update(['password' => Hash::make('new argus password')]);

    $this->getJson(route('servers.index'))->assertUnauthorized();
    $this->assertGuest();
});

it('rate limits reset link requests', function () {
    Notification::fake();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertRedirect(route('password.request'));
    }

    $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertTooManyRequests();
});

it('does not issue reset tokens with a non-delivering mail path in production', function (string $mailer, array $overrides) {
    Notification::fake();
    $this->app->instance('env', 'production');
    config(['mail.default' => $mailer, ...$overrides]);
    $user = User::factory()->create();
    $csrfToken = Str::random(40);

    $this->withSession(['_token' => $csrfToken])->post(route('password.email'), ['_token' => $csrfToken, 'email' => $user->email])
        ->assertRedirect(route('password.request'))->assertSessionHasErrors('request');

    Notification::assertNothingSent();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
})->with([
    'direct log' => ['log', []],
    'direct array' => ['array', []],
    'SMTP with log fallback' => ['failover', ['mail.mailers.failover.mailers' => ['smtp', 'log']]],
    'URL transport override' => ['smtp', ['mail.mailers.smtp.url' => 'log://localhost']],
    'nested fallback' => ['roundrobin', [
        'mail.mailers.roundrobin.mailers' => ['smtp', 'failover'],
        'mail.mailers.failover.mailers' => ['smtp', 'array'],
    ]],
]);

it('accepts a failover mailer that only uses SMTP in production', function () {
    Notification::fake();
    $this->app->instance('env', 'production');
    config(['mail.default' => 'failover']);
    $user = User::factory()->create();
    $csrfToken = Str::random(40);

    $this->withSession(['_token' => $csrfToken])->post(route('password.email'), ['_token' => $csrfToken, 'email' => $user->email])
        ->assertRedirect(route('password.request'))->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class);
});
