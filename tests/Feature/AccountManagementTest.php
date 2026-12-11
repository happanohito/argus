<?php

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('requires an authenticated administrator to list, create, or edit accounts', function () {
    $account = User::factory()->create();
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('accounts.index'))->assertRedirect(route('login'));
    $this->get(route('accounts.create'))->assertRedirect(route('login'));
    $this->post(route('accounts.store'))->assertRedirect(route('login'));
    $this->get(route('accounts.edit', $account))->assertRedirect(route('login'));
    $this->patch(route('accounts.update', $account))->assertRedirect(route('login'));

    $this->actingAs($account);
    $this->get('/')->assertForbidden();
    $this->get(route('accounts.index'))->assertForbidden();
    $this->get(route('accounts.create'))->assertForbidden();
    $this->post(route('accounts.store'), ['role' => 'admin'])->assertForbidden();
    $this->get(route('accounts.edit', $account))->assertForbidden();
    $this->patch(route('accounts.update', $account), ['role' => 'admin'])->assertForbidden();

    $this->assertDatabaseCount('users', 1);
    expect($account->refresh()->is_admin)->toBeFalse();
});

it('lets an administrator create either a member or an administrator', function () {
    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('accounts.create'))->assertOk()->assertViewHas('page', 'account-create')
        ->assertViewHas('props', fn (array $props) => $props['role'] === 'member');

    $password = 'initial argus password';
    $details = [
        'name' => 'Demo Viewer',
        'email' => 'Viewer@example.test',
        'password' => $password,
        'password_confirmation' => $password,
    ];
    $this->post(route('accounts.store'), $details)
        ->assertStatus(303)->assertRedirect(route('accounts.index'))->assertSessionHas('status', 'アカウントを作成しました。');
    $member = User::where('email', 'viewer@example.test')->sole();
    expect($member->is_admin)->toBeFalse()->and(Hash::check($password, $member->password))->toBeTrue();
    $this->get(route('accounts.index'))->assertOk()
        ->assertViewHas('props', fn (array $props) => $props['status'] === 'アカウントを作成しました。'
            && $props['accounts']->contains($member));

    $this->post(route('accounts.store'), [...$details, 'email' => 'admin@example.test', 'role' => 'admin'])
        ->assertStatus(303)->assertRedirect(route('accounts.index'));
    expect(User::where('email', 'admin@example.test')->sole()->is_admin)->toBeTrue();

    $invalid = $this->from(route('accounts.index'))->post(route('accounts.store'), [...$details, 'role' => 'owner'])
        ->assertStatus(303)->assertRedirect(route('accounts.create'))->assertSessionHasErrors(['email', 'role'])
        ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    $cookie = $invalid->getCookie(config('session.cookie'));
    $form = $this->withCookie($cookie->getName(), $cookie->getValue())
        ->get(route('accounts.create'))->assertOk()->assertViewHas('props.name', $details['name']);
    expect((array) $form->viewData('props')['errors'])->toHaveKeys(['email', 'role']);
    $this->postJson(route('accounts.store'), [...$details, 'role' => 'owner'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role']);
    $this->assertDatabaseCount('users', 3);
});

it('lists all accounts for administrators and supports editing their identity and role', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $originalPasswordHash = $member->password;
    $this->actingAs($admin);

    $this->get('/')->assertRedirect(route('accounts.index'));
    $this->get(route('accounts.index'))->assertOk()->assertSee('<title>アカウント一覧 | argus</title>', false)
        ->assertViewHas('page', 'accounts')
        ->assertViewHas('props', fn (array $props) => $props['accounts']->modelKeys() === [$admin->id, $member->id]
            && array_keys($props['accounts']->first()->getAttributes()) === ['id', 'name', 'email', 'is_admin']);
    $edit = route('accounts.edit', $member);
    $update = route('accounts.update', $member);
    $this->get($edit)->assertOk()
        ->assertViewHas('props', fn (array $props) => $props['editing'] && $props['email'] === $member->email && $props['role'] === 'member');

    $details = ['name' => 'Updated Name', 'email' => $member->email, 'role' => 'admin', 'password' => ''];
    $this->post($update, [...$details, '_method' => 'PATCH'])->assertStatus(303)->assertRedirect(route('accounts.index'));
    expect($member->refresh()->is_admin)->toBeTrue()->and($member->password)->toBe($originalPasswordHash);

    $this->from(route('accounts.index'))->patch($update, [...$details, 'email' => strtoupper($admin->email)])
        ->assertStatus(303)->assertRedirect($edit)->assertSessionHasErrors('email');
    $this->patch($update, [...$details, 'email' => 'Changed@example.test'])->assertRedirect(route('accounts.index'));
    expect($member->refresh()->email)->toBe('changed@example.test')->and($member->name)->toBe('Updated Name');
});

it('revokes existing database sessions and reset tokens when an administrator changes a password', function () {
    config(['session.driver' => 'database']);
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $oldSession = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $oldSession, 'user_id' => $member->id, 'payload' => '', 'last_activity' => now()->timestamp,
    ]);
    Password::createToken($member);

    $edit = route('accounts.edit', $member);
    $update = route('accounts.update', $member);
    $password = 'updated argus password';
    $details = ['name' => $member->name, 'email' => $member->email, 'role' => 'member', 'password' => $password];
    $this->actingAs($admin)->from($edit)->patch($update, [...$details, 'password_confirmation' => 'different password'])
        ->assertRedirect($edit)->assertSessionHasErrors('password')
        ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    $this->patch($update, [...$details, 'password_confirmation' => $password])->assertRedirect(route('accounts.index'));

    expect(Hash::check($password, $member->refresh()->password))->toBeTrue();
    $this->assertDatabaseMissing('sessions', ['id' => $oldSession]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $member->email]);
});

it('keeps at least one administrator and returns a self-demoted user to the server list', function () {
    $admin = User::factory()->admin()->create();
    $edit = route('accounts.edit', $admin);
    $update = route('accounts.update', $admin);
    $details = ['name' => $admin->name, 'email' => $admin->email, 'role' => 'member'];

    $this->actingAs($admin)->from($edit)->patch($update, $details)
        ->assertRedirect($edit)->assertSessionHasErrors('role');
    expect($admin->refresh()->is_admin)->toBeTrue();

    User::factory()->admin()->create();
    $this->patch($update, $details)->assertStatus(303)->assertRedirect(route('servers.index'));
    expect($admin->refresh()->is_admin)->toBeFalse();
});

it('permits a general user to read monitoring and denies direct server or token changes', function () {
    $server = Server::create(['name' => 'VM', 'host' => '192.0.2.10', 'notes' => 'デモ用']);
    $this->actingAs(User::factory()->create());

    $this->get(route('servers.index'))->assertOk()->assertDontSee($server->host)
        ->assertViewHas('props', fn (array $props) => ! $props['canAdminister']
            && $props['servers']->sole()->getAttributes() === $server->only(['id', 'name', 'notes']));
    $this->get(route('servers.monitoring.show', $server))->assertOk()->assertDontSee($server->host)
        ->assertViewHas('props', fn (array $props) => ! $props['canAdminister']
            && $props['server'] === $server->only(['id', 'name']));
    $this->getJson(route('servers.monitoring.snapshot', $server))->assertOk()->assertDontSee($server->host);

    $details = ['name' => 'Changed VM', 'host' => 'changed.internal'];
    $this->post(route('servers.store'), $details)->assertForbidden();
    $this->get(route('servers.create'))->assertForbidden();
    $this->get(route('servers.edit', $server))->assertForbidden();
    $this->patch(route('servers.update', $server), $details)->assertForbidden();
    $this->post(route('servers.monitoring.token', $server))->assertForbidden();

    $this->assertDatabaseCount('servers', 1);
    expect($server->refresh()->host)->toBe('192.0.2.10')->and($server->monitoring_token_hash)->toBeNull();

    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('servers.index'))->assertOk()->assertSee($server->host);
    $this->get(route('servers.monitoring.show', $server))->assertOk()->assertSee($server->host);
});

it('grants administrator access only to the existing user selected in the console', function () {
    $designated = User::factory()->create(['email' => 'lead@example.test']);
    $other = User::factory()->create();
    expect($designated->refresh()->is_admin)->toBeFalse();

    $this->artisan('argus:user:grant-admin', ['email' => 'missing@example.test'])->assertFailed();
    $this->artisan('argus:user:grant-admin', ['email' => 'Lead@example.test'])->assertSuccessful();

    expect($designated->refresh()->is_admin)->toBeTrue()->and($other->refresh()->is_admin)->toBeFalse();
});
