<?php

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('requires an authenticated administrator to access account creation', function () {
    $this->get(route('accounts.create'))->assertRedirect(route('login'));
    $this->post(route('accounts.store'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('accounts.create'))->assertForbidden();
    $this->post(route('accounts.store'), ['role' => 'admin'])->assertForbidden();
    $this->get(route('dashboard'))->assertViewHas('props', fn (array $props) => ! $props['canAdminister']);

    $this->assertDatabaseCount('users', 1);
});

it('lets an administrator create either a member or an administrator', function () {
    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('dashboard'))->assertViewHas('props', fn (array $props) => $props['canAdminister']);
    $this->get(route('accounts.create'))->assertOk()->assertViewHas('page', 'account-create')
        ->assertViewHas('props', fn (array $props) => $props['role'] === 'member');

    $password = 'initial argus password';
    $details = [
        'name' => 'Demo Viewer',
        'email' => 'Viewer@example.test',
        'password' => $password,
        'password_confirmation' => $password,
    ];
    $this->post(route('accounts.store'), $details)->assertRedirect(route('accounts.create'));
    $member = User::where('email', 'viewer@example.test')->sole();
    expect($member->is_admin)->toBeFalse()->and(Hash::check($password, $member->password))->toBeTrue();

    $this->post(route('accounts.store'), [...$details, 'email' => 'admin@example.test', 'role' => 'admin'])
        ->assertRedirect(route('accounts.create'));
    expect(User::where('email', 'admin@example.test')->sole()->is_admin)->toBeTrue();

    $this->from(route('accounts.create'))->post(route('accounts.store'), [...$details, 'role' => 'owner'])
        ->assertRedirect(route('accounts.create'))->assertSessionHasErrors(['email', 'role'])
        ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    $this->assertDatabaseCount('users', 3);
});

it('permits a general user to read monitoring and denies direct server or token changes', function () {
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $this->actingAs(User::factory()->create());

    $this->get(route('servers.index'))->assertOk()->assertViewHas('props', fn (array $props) => ! $props['canAdminister']);
    $this->get(route('servers.monitoring.show', $server))->assertOk()
        ->assertViewHas('props', fn (array $props) => ! $props['canAdminister']);
    $this->getJson(route('servers.monitoring.snapshot', $server))->assertOk();

    $details = ['name' => 'Changed VM', 'host' => 'changed.internal'];
    $this->post(route('servers.store'), $details)->assertForbidden();
    $this->get(route('servers.edit', $server))->assertForbidden();
    $this->patch(route('servers.update', $server), $details)->assertForbidden();
    $this->post(route('servers.monitoring.token', $server))->assertForbidden();

    $this->assertDatabaseCount('servers', 1);
    expect($server->refresh()->host)->toBe('vm.internal')->and($server->monitoring_token_hash)->toBeNull();
});

it('grants administrator access only to the existing user selected in the console', function () {
    $designated = User::factory()->create(['email' => 'lead@example.test']);
    $other = User::factory()->create();
    expect($designated->refresh()->is_admin)->toBeFalse();

    $this->artisan('argus:user:grant-admin', ['email' => 'missing@example.test'])->assertFailed();
    $this->artisan('argus:user:grant-admin', ['email' => 'Lead@example.test'])->assertSuccessful();

    expect($designated->refresh()->is_admin)->toBeTrue()->and($other->refresh()->is_admin)->toBeFalse();
});
