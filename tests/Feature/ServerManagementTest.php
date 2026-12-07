<?php

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('requires login for listing, registering, and editing servers', function () {
    $server = Server::create(['name' => 'Existing server', 'host' => 'server.internal']);

    $this->get(route('servers.index'))->assertRedirect(route('login'));
    $this->post(route('servers.store'), ['name' => 'New server', 'host' => 'new.internal'])->assertRedirect(route('login'));
    $this->get(route('servers.edit', $server))->assertRedirect(route('login'));
    $this->patch(route('servers.update', $server), ['name' => 'Changed server', 'host' => 'changed.internal'])->assertRedirect(route('login'));

    $this->assertDatabaseCount('servers', 1);
    expect($server->refresh()->name)->toBe('Existing server');
});

it('registers a server, lists it, and updates it through the edit form', function () {
    $this->actingAs(User::factory()->create());
    $details = ['name' => 'Compute Engine VM', 'host' => '192.0.2.10', 'provider' => 'Google Cloud'];

    $this->post(route('servers.store'), $details)->assertRedirect(route('servers.index'));
    $this->assertDatabaseHas('servers', $details);

    $server = Server::query()->sole();
    $this->get(route('servers.index'))
        ->assertOk()
        ->assertViewHas('props', fn (array $props) => $props['servers']->sole()->only(['name', 'host', 'provider']) === $details);
    $this->get(route('servers.edit', $server))
        ->assertOk()
        ->assertViewHas('props', fn (array $props) => $props['editing'] && $props['values'] === $details);

    $updated = ['name' => 'Internal VM', 'host' => 'vm-1.internal', 'provider' => ''];
    $this->patch(route('servers.update', $server), $updated)->assertRedirect(route('servers.index'));
    $this->assertDatabaseHas('servers', ['id' => $server->id, ...$updated, 'provider' => null]);
    $this->assertDatabaseCount('servers', 1);
});

it('accepts an IPv6 address without specifying a provider', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('servers.store'), ['name' => 'IPv6 VM', 'host' => '2001:db8::10'])
        ->assertRedirect(route('servers.index'));

    $this->assertDatabaseHas('servers', ['host' => '2001:db8::10', 'provider' => null]);
});

it('rejects invalid hosts without changing the stored server', function () {
    $this->actingAs(User::factory()->create());
    $server = Server::create(['name' => 'Existing server', 'host' => 'server.internal']);

    $this->from(route('servers.index'))
        ->post(route('servers.store'), ['name' => 'Invalid address', 'host' => '192.0.2.999'])
        ->assertRedirect(route('servers.index'))
        ->assertSessionHasErrors('host');

    $editUrl = route('servers.edit', $server);
    $this->from($editUrl)
        ->patch(route('servers.update', $server), ['name' => 'New name', 'host' => 'https://server.internal/'])
        ->assertRedirect($editUrl)
        ->assertSessionHasErrors('host');

    $this->get($editUrl)->assertViewHas('props', fn (array $props) => $props['values']['name'] === 'New name');
    $this->assertDatabaseCount('servers', 1);
    expect($server->refresh()->host)->toBe('server.internal');
});
