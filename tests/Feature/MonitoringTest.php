<?php

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('requires a login to view monitoring and issue a token', function () {
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);

    $this->get(route('servers.monitoring.show', $server))->assertRedirect(route('login'));
    $this->post(route('servers.monitoring.token', $server))->assertRedirect(route('login'));
    expect($server->refresh()->monitoring_token_hash)->toBeNull();
});

it('issues and rotates a token and shows the most recent authenticated metrics', function () {
    $this->freezeTime();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $this->actingAs(User::factory()->create());

    $page = route('servers.monitoring.show', $server);
    $issue = route('servers.monitoring.token', $server);
    $endpoint = 'https://localhost'.route('api.server-metrics.store', $server, absolute: false);
    $sample = ['cpu_percent' => 25.25, 'memory_percent' => 50.5];

    $this->get($page)->assertOk()->assertViewHas('props', fn (array $props) => $props['receivedAt'] === null);

    $issued = $this->post($issue)->assertOk();
    $token = $issued->original->getData()['props']['newToken'];
    expect($issued->headers->get('Cache-Control'))->toContain('no-store');
    expect($server->refresh()->monitoring_token_hash)->toBe(hash('sha256', $token));
    expect($server->toArray())->not->toHaveKey('monitoring_token_hash');
    $this->get($page)->assertDontSee($token);

    $this->postJson($endpoint, $sample)->assertUnauthorized();
    $this->withToken($token)->postJson(str_replace('https://', 'http://', $endpoint), $sample)->assertForbidden();
    $this->withToken($token)->postJson($endpoint, ['cpu_percent' => 101, 'memory_percent' => 50])
        ->assertUnprocessable()->assertJsonValidationErrors('cpu_percent');
    $this->withToken($token)->postJson($endpoint, $sample)->assertNoContent();

    $this->get($page)->assertViewHas('props', fn (array $props) => $props['receiving']
        && $props['cpuPercent'] === 25.25 && $props['memoryPercent'] === 50.5);

    $this->travel(2)->minutes();
    $this->get($page)->assertViewHas('props', fn (array $props) => ! $props['receiving'] && $props['receivedAt'] !== null);

    $rotated = $this->post($issue)->assertOk()->original->getData()['props']['newToken'];
    expect($rotated)->not->toBe($token);
    $this->withToken($token)->postJson($endpoint, $sample)->assertUnauthorized();
    $this->withToken($rotated)->postJson($endpoint, ['cpu_percent' => 0, 'memory_percent' => 100])->assertNoContent();
    $this->get($page)->assertViewHas('props', fn (array $props) => $props['receiving']
        && $props['cpuPercent'] === 0.0 && $props['memoryPercent'] === 100.0);
});
