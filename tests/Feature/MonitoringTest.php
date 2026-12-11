<?php

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('requires a login to view monitoring, fetch measurements, and issue a token', function () {
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);

    $this->get(route('servers.monitoring.show', $server))->assertRedirect(route('login'));
    $this->getJson(route('servers.monitoring.snapshot', $server))->assertUnauthorized();
    $this->post(route('servers.monitoring.token', $server))->assertRedirect(route('login'));
    expect($server->refresh()->monitoring_token_hash)->toBeNull();
});

it('issues and rotates a token and shows the most recent authenticated metrics', function () {
    $this->freezeTime();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $this->actingAs(User::factory()->admin()->create());

    $page = route('servers.monitoring.show', $server);
    $snapshot = route('servers.monitoring.snapshot', $server);
    $issue = route('servers.monitoring.token', $server);
    $edit = route('servers.edit', $server);
    $endpoint = 'https://localhost'.route('api.server-metrics.store', $server, absolute: false);
    $sample = ['cpu_percent' => 25.25, 'memory_percent' => 50.5];

    $this->get($page)->assertOk()->assertViewHas('props', fn (array $props) => $props['receivedAt'] === null
        && ! array_key_exists('agentSettings', $props));
    $this->get(route('servers.index'))->assertViewHas('props', fn (array $props) => ! array_key_exists('agentSettings', $props));
    $this->get($edit)->assertOk()->assertViewHas('props', fn (array $props) => $props['agentSettings']['newToken'] === null
        && ! $props['agentSettings']['hasToken']
        && $props['agentSettings']['endpoint'] === null
        && ! array_key_exists('endpointPath', $props['agentSettings']));
    $this->get('https://localhost'.route('servers.edit', $server, absolute: false))->assertOk()
        ->assertViewHas('props', fn (array $props) => $props['agentSettings']['endpoint'] === $endpoint);

    $issuedLocation = $edit.'#agent-settings';
    $redirect = $this->post($issue)->assertStatus(303)->assertRedirect($issuedLocation);
    expect($redirect->headers->get('Cache-Control'))->toContain('no-store');
    $issued = $this->get($edit)->assertOk()->assertViewHas('page', 'server-form');
    $token = $issued->original->getData()['props']['agentSettings']['newToken'];
    $redirect->assertDontSee($token);
    expect($issued->headers->get('Cache-Control'))->toContain('no-store');
    expect($server->refresh()->monitoring_token_hash)->toBe(hash('sha256', $token));
    expect($server->toArray())->not->toHaveKey('monitoring_token_hash');
    $this->get($page)->assertDontSee($token);
    $this->get($edit)->assertDontSee($token)->assertViewHas('props', fn (array $props) => $props['agentSettings']['newToken'] === null
        && $props['agentSettings']['hasToken']);
    expect($server->refresh()->monitoring_token_hash)->toBe(hash('sha256', $token));

    $this->postJson($endpoint, $sample)->assertUnauthorized();
    $this->withToken($token)->postJson(str_replace('https://', 'http://', $endpoint), $sample)->assertForbidden();
    $this->withToken($token)->postJson($endpoint, ['cpu_percent' => 101, 'memory_percent' => 50])
        ->assertUnprocessable()->assertJsonValidationErrors('cpu_percent');
    $this->withToken($token)->postJson($endpoint, $sample)->assertNoContent();

    $this->get($page)->assertViewHas('props', fn (array $props) => $props['receiving']
        && $props['cpuPercent'] === 25.25 && $props['memoryPercent'] === 50.5);

    $response = $this->getJson($snapshot)->assertOk()->assertExactJson([
        'cpuPercent' => 25.25,
        'memoryPercent' => 50.5,
        'receivedAt' => $server->refresh()->metrics_received_at->toIso8601String(),
        'receiving' => true,
        'history' => [['timestamp' => now()->timestamp, 'cpuPercent' => 25.25, 'memoryPercent' => 50.5]],
        'historyEnd' => now()->timestamp,
    ]);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $this->travel(2)->minutes();
    $this->get($page)->assertViewHas('props', fn (array $props) => ! $props['receiving'] && $props['receivedAt'] !== null);
    $this->getJson($snapshot)->assertOk()->assertJsonPath('receiving', false);

    $this->post($issue)->assertStatus(303)->assertRedirect($issuedLocation);
    $rotated = $this->get($edit)->assertOk()->original->getData()['props']['agentSettings']['newToken'];
    expect($rotated)->not->toBe($token);
    $this->withToken($token)->postJson($endpoint, $sample)->assertUnauthorized();
    $this->withToken($rotated)->postJson($endpoint, ['cpu_percent' => 0, 'memory_percent' => 100])->assertNoContent();
    $this->get($page)->assertViewHas('props', fn (array $props) => $props['receiving']
        && $props['cpuPercent'] === 0.0 && $props['memoryPercent'] === 100.0);
    $this->getJson($snapshot)->assertOk()
        ->assertJsonPath('receivedAt', now()->toIso8601String())
        ->assertJsonPath('receiving', true)
        ->assertJsonCount(2, 'history');
    expect($server->metrics()->orderBy('received_at')->pluck('cpu_percent')->all())->toBe([25.25, 0.0]);
});

it('shows only the selected server metrics from the last hour in time order', function () {
    $this->freezeSecond();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $otherServer = Server::create(['name' => '別のVM', 'host' => 'other.internal']);
    $this->actingAs(User::factory()->create());

    $oldest = now()->subHour();
    $recent = now()->subSeconds(30);
    $server->metrics()->create(['cpu_percent' => 0, 'memory_percent' => 75, 'received_at' => $recent]);
    $server->metrics()->create(['cpu_percent' => 50, 'memory_percent' => 25, 'received_at' => $oldest]);
    $server->metrics()->create(['cpu_percent' => 100, 'memory_percent' => 0, 'received_at' => now()->subSeconds(3601)]);
    $otherServer->metrics()->create(['cpu_percent' => 1, 'memory_percent' => 1, 'received_at' => $recent]);

    $this->get(route('servers.monitoring.show', $server))
        ->assertOk()
        ->assertViewHas('props', fn (array $props) => $props['historyEnd'] === now()->timestamp
            && $props['history'] === [
                ['timestamp' => $oldest->timestamp, 'cpuPercent' => 50.0, 'memoryPercent' => 25.0],
                ['timestamp' => $recent->timestamp, 'cpuPercent' => 0.0, 'memoryPercent' => 75.0],
            ]);
});

it('rejects a token rotated between request authorization and storing the sample', function () {
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $token = str_repeat('a', 64);
    $server->forceFill(['monitoring_token_hash' => hash('sha256', $token)])->save();

    Event::listen(TransactionBeginning::class, function () use ($server): void {
        $server->forceFill(['monitoring_token_hash' => hash('sha256', str_repeat('b', 64))])->save();
    });

    $endpoint = 'https://localhost'.route('api.server-metrics.store', $server, absolute: false);
    $this->withToken($token)->postJson($endpoint, ['cpu_percent' => 50, 'memory_percent' => 50])->assertUnauthorized();
    expect($server->refresh()->metrics_received_at)->toBeNull();
    $this->assertDatabaseCount('server_metrics', 0);
});

it('prunes metrics after 24 hours and retains the server latest values', function () {
    $this->freezeSecond();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $otherServer = Server::create(['name' => '別のVM', 'host' => 'other.internal']);
    $cutoff = now()->subDay();
    $server->forceFill(['cpu_percent' => 60, 'memory_percent' => 40, 'metrics_received_at' => $cutoff])->save();
    $expired = $server->metrics()->create(['cpu_percent' => 60, 'memory_percent' => 40, 'received_at' => $cutoff]);
    $retained = $otherServer->metrics()->create(['cpu_percent' => 31, 'memory_percent' => 12, 'received_at' => now()->subSeconds(86399)]);

    $this->artisan('model:prune', ['--model' => [ServerMetric::class]])->assertSuccessful();

    $this->assertModelMissing($expired);
    $this->assertModelExists($retained);
    expect($server->refresh()->cpu_percent)->toBe(60.0);
});
