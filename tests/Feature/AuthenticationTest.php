<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('requires a session to visit the home page', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get('/login')->assertOk();
});

it('authenticates a user and clears their session on logout', function () {
    $user = User::factory()->create(['email' => 'developer@example.test']);

    $this->post('/login', [
        'email' => 'Developer@example.test',
        'password' => 'password',
    ])->assertRedirect(route('servers.index'));

    $this->assertAuthenticatedAs($user);
    $this->get(route('servers.index'))->assertOk();
    $this->get('/')->assertForbidden();
    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();
    $this->get('/')->assertRedirect(route('login'));
});

it('rejects bad credentials and rate limits repeated attempts', function () {
    $credentials = ['email' => 'developer@example.test', 'password' => 'incorrect'];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/login', $credentials)->assertSessionHasErrors('email');
    }

    $this->post('/login', $credentials)->assertTooManyRequests();
    $this->assertGuest();
});

it('creates a user with a hashed password from the console', function () {
    $this->artisan('argus:user:create', ['email' => 'Developer@example.test', '--name' => 'Developer'])
        ->expectsQuestion('Password (at least 12 characters)', 'development password')
        ->expectsQuestion('Confirm password', 'development password')
        ->assertSuccessful();

    $user = User::where('email', 'developer@example.test')->firstOrFail();
    expect(Hash::check('development password', $user->password))->toBeTrue()
        ->and($user->is_admin)->toBeFalse();
});

it('seeds the local administrator without duplicating it or resetting its password', function () {
    $this->app->instance('env', 'local');

    $this->seed();

    $csrfToken = Str::random(40);
    $this->withSession(['_token' => $csrfToken])->post('/login', [
        '_token' => $csrfToken,
        'email' => 'developer@example.test',
        'password' => 'argus-local-dev',
    ])->assertRedirect(route('accounts.index'));

    $user = User::where('email', 'developer@example.test')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->is_admin)->toBeTrue();
    $user->forceFill(['password' => 'replaced development password', 'is_admin' => false])->save();

    $this->seed();

    $this->assertDatabaseCount('users', 1);
    expect(Hash::check('replaced development password', $user->refresh()->password))->toBeTrue()
        ->and($user->is_admin)->toBeTrue();
});

it('does not seed the local login outside the local environment', function () {
    $this->seed();

    $this->assertDatabaseCount('users', 0);

    $user = User::factory()->create(['email' => 'developer@example.test']);
    $this->seed();
    expect($user->refresh()->is_admin)->toBeFalse();
});

it('validates a non-scalar email without failing the login page', function () {
    $this->from('/login')->post('/login', [
        'email' => ['unexpected'],
        'password' => 'incorrect',
    ])->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->get('/login')->assertOk();
});
