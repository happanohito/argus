<?php

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('requires login for listing, registering, and editing servers', function () {
    $server = Server::create(['name' => 'Existing server', 'host' => 'server.internal']);

    $this->get(route('servers.index'))->assertRedirect(route('login'));
    $this->get(route('servers.create'))->assertRedirect(route('login'));
    $this->post(route('servers.store'), ['name' => 'New server', 'host' => 'new.internal'])->assertRedirect(route('login'));
    $this->get(route('servers.edit', $server))->assertRedirect(route('login'));
    $this->patch(route('servers.update', $server), ['name' => 'Changed server', 'host' => 'changed.internal'])->assertRedirect(route('login'));

    $this->assertDatabaseCount('servers', 1);
    expect($server->refresh()->name)->toBe('Existing server');
});

it('registers a server, lists it, and updates it through the edit form', function () {
    $this->actingAs(User::factory()->admin()->create());
    $details = ['name' => 'Compute Engine VM', 'host' => '192.0.2.10', 'notes' => 'Google Cloud・監視デモ用'];

    $this->get(route('servers.create'))->assertOk()->assertViewHas('page', 'server-form')
        ->assertViewHas('props', fn (array $props) => ! $props['editing']
            && $props['formAction'] === route('servers.store', absolute: false)
            && $props['agentSettings'] === null
            && ! array_key_exists('servers', $props));

    $this->post(route('servers.store'), $details)->assertRedirect(route('servers.index'));
    $this->assertDatabaseHas('servers', $details);

    $server = Server::query()->sole();
    $this->get(route('servers.index'))
        ->assertOk()->assertViewHas('page', 'servers')
        ->assertViewHas('props', fn (array $props) => $props['servers']->sole()->only(['name', 'host', 'notes']) === $details
            && ! array_key_exists('formAction', $props));
    $this->get(route('servers.edit', $server))
        ->assertOk()->assertViewHas('page', 'server-form')
        ->assertViewHas('props', fn (array $props) => $props['editing'] && $props['values'] === $details
            && $props['formAction'] === route('servers.update', $server, absolute: false)
            && ! array_key_exists('servers', $props));

    $updated = ['name' => 'Internal VM', 'host' => 'vm-1.internal', 'notes' => '夜間は停止'];
    $this->patch(route('servers.update', $server), $updated)->assertRedirect(route('servers.index'));
    $this->assertDatabaseHas('servers', ['id' => $server->id, ...$updated]);

    $this->patch(route('servers.update', $server), [...$updated, 'notes' => ''])->assertRedirect(route('servers.index'));
    $this->assertDatabaseHas('servers', ['id' => $server->id, ...$updated, 'notes' => null]);
    $this->assertDatabaseCount('servers', 1);
});

it('accepts an IPv6 address without specifying notes', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->post(route('servers.store'), ['name' => 'IPv6 VM', 'host' => '2001:db8::10'])
        ->assertRedirect(route('servers.index'));

    $this->assertDatabaseHas('servers', ['host' => '2001:db8::10', 'notes' => null]);
});

it('keeps existing provider values and empty fields when migrating to notes', function () {
    $migration = require database_path('migrations/2026_12_10_000001_rename_server_provider_to_notes.php');
    $migration->down();
    DB::table('servers')->insert([
        ['name' => 'Compute Engine VM', 'host' => 'vm.internal', 'provider' => 'Google Cloud'],
        ['name' => 'Internal VM', 'host' => 'other.internal', 'provider' => null],
    ]);

    $migration->up();

    $this->assertDatabaseHas('servers', ['host' => 'vm.internal', 'notes' => 'Google Cloud']);
    $this->assertDatabaseHas('servers', ['host' => 'other.internal', 'notes' => null]);
});

it('rejects invalid hosts without changing the stored server', function () {
    $this->actingAs(User::factory()->admin()->create());
    $server = Server::create(['name' => 'Existing server', 'host' => 'server.internal']);

    $createUrl = route('servers.create');
    $this->from($createUrl)
        ->post(route('servers.store'), ['name' => 'Invalid address', 'host' => '192.0.2.999'])
        ->assertRedirect($createUrl)
        ->assertSessionHasErrors('host');
    $this->get($createUrl)->assertViewHas('props', fn (array $props) => $props['values']['name'] === 'Invalid address');

    $editUrl = route('servers.edit', $server);
    $this->from(route('servers.monitoring.token', $server))
        ->patch(route('servers.update', $server), ['name' => 'New name', 'host' => 'https://server.internal/'])
        ->assertRedirect($editUrl)
        ->assertSessionHasErrors('host');

    $this->get($editUrl)->assertViewHas('props', fn (array $props) => $props['values']['name'] === 'New name');
    $this->assertDatabaseCount('servers', 1);
    expect($server->refresh()->host)->toBe('server.internal');
});
