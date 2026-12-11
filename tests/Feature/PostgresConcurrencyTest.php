<?php

use App\Models\MonitoringAlertKind;
use App\Models\Server;
use App\Models\User;
use Tests\Support\PostgresConcurrency;

beforeEach(function () {
    if (! getenv('ARGUS_TEST_POSTGRES_URL')) {
        $this->markTestSkipped('Set ARGUS_TEST_POSTGRES_URL to a PostgreSQL test database.');
    }
});

it('keeps one administrator when two PostgreSQL connections try to demote themselves', function () {
    PostgresConcurrency::inSchema(function (string $schema): void {
        $administrators = User::factory()->admin()->count(2)->create();

        $outcomes = PostgresConcurrency::run(
            $schema,
            'demote',
            $administrators->modelKeys(),
            fn () => User::query()->whereKey($administrators->modelKeys())->orderBy('id')->lockForUpdate()->get(),
        );

        expect($outcomes)->toEqualCanonicalizing(['updated', 'last administrator protected']);
        $this->assertDatabaseCount('users', 2);
        expect(User::query()->where('is_admin', true)->count())->toBe(1);
    });
});

it('creates one outage and one delivery per administrator when PostgreSQL checks overlap', function () {
    PostgresConcurrency::inSchema(function (string $schema): void {
        $administrators = User::factory()->admin()->count(2)->create();
        $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
        $server->forceFill(['metrics_received_at' => now()->subMinutes(6)])->save();

        $outcomes = PostgresConcurrency::run(
            $schema,
            'monitoring',
            [$server->id, $server->id],
            fn () => Server::query()->lockForUpdate()->findOrFail($server->id),
        );

        expect($outcomes)->toBe(['checked', 'checked']);
        $this->assertDatabaseCount('monitoring_alerts', 1);
        $alert = $server->monitoringAlerts()->sole();
        expect($alert->kind)->toBe(MonitoringAlertKind::ReceptionLost);
        expect($alert->deliveries()->orderBy('user_id')->pluck('user_id')->all())->toBe($administrators->modelKeys());
        $this->assertDatabaseCount('jobs', 2);
    });
});
