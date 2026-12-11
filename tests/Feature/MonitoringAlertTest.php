<?php

use App\Jobs\SendMonitoringAlert;
use App\Models\MonitoringAlert;
use App\Models\MonitoringAlertDelivery;
use App\Models\MonitoringAlertKind;
use App\Models\Server;
use App\Models\User;
use App\Notifications\MonitoringAlertNotification;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'smtp']);
    $this->freezeSecond();
});

function recordAlertSamples(Server $server, float $cpu, float $memory, ?int $missingSample = null): void
{
    $receivedAt = now()->toImmutable();
    foreach (range(300, 0, -30) as $secondsAgo) {
        if ($secondsAgo !== $missingSample) {
            $server->metrics()->create([
                'cpu_percent' => $cpu,
                'memory_percent' => $memory,
                'received_at' => $receivedAt->subSeconds($secondsAgo),
            ]);
        }
    }

    $server->forceFill([
        'cpu_percent' => $cpu,
        'memory_percent' => $memory,
        'metrics_received_at' => $receivedAt,
    ])->save();
}

it('queues one outage notice per administrator after five minutes and rearms on sustained reception', function () {
    Notification::fake();
    $administrators = User::factory()->admin()->count(2)->create();
    $member = User::factory()->create();
    Server::create(['name' => 'Not yet monitored', 'host' => 'new.internal']);
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $server->forceFill(['metrics_received_at' => now()->subSeconds(299)])->save();

    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('jobs', 0);

    $this->travel(1)->seconds();
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('monitoring_alerts', 1);
    $this->assertDatabaseCount('jobs', 2);
    $outage = MonitoringAlert::query()->sole();
    expect($outage->kind)->toBe(MonitoringAlertKind::ReceptionLost);
    expect($outage->deliveries()->pluck('user_id')->sort()->values()->all())->toBe($administrators->modelKeys());

    foreach ($administrators as $administrator) {
        $this->artisan('queue:work', ['connection' => 'monitoring', '--once' => true])->assertSuccessful();
        Notification::assertSentTo($administrator, MonitoringAlertNotification::class,
            fn ($notification) => $notification->toMail($administrator)->subject === '【argus】受信途絶');
    }
    Notification::assertNotSentTo($member, MonitoringAlertNotification::class);
    $this->assertDatabaseCount('jobs', 0);
    expect($outage->deliveries()->whereNotNull('sent_at')->count())->toBe(2);

    $server->forceFill(['metrics_received_at' => now()])->save();
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    expect($outage->refresh()->resolved_at)->toBeNull();

    $this->travel(5)->minutes();
    recordAlertSamples($server, 10, 50);
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    expect($outage->refresh()->resolved_at)->not->toBeNull();
    $this->assertDatabaseCount('jobs', 0);

    $this->travel(5)->minutes();
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('monitoring_alerts', 2);
    $this->assertDatabaseCount('jobs', 2);
});

it('keeps CPU and memory incidents independent through gaps, recovery, and recurrence', function () {
    Notification::fake();
    $administrator = User::factory()->admin()->create();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);

    recordAlertSamples($server, 95, 90, missingSample: 150);
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('monitoring_alerts', 0);

    $this->travel(6)->minutes();
    recordAlertSamples($server, 95, 89.99);
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $cpu = MonitoringAlert::query()->sole();
    expect($cpu->kind)->toBe(MonitoringAlertKind::CpuHigh);

    $this->travel(6)->minutes();
    recordAlertSamples($server, 90, 90);
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    expect($cpu->refresh()->resolved_at)->toBeNull();
    $memory = MonitoringAlert::query()->where('kind', MonitoringAlertKind::MemoryHigh->value)->sole();
    $this->assertDatabaseCount('monitoring_alerts', 2);
    $this->assertDatabaseCount('jobs', 2);

    (new SendMonitoringAlert($cpu->deliveries()->sole()->id))->handle();
    (new SendMonitoringAlert($memory->deliveries()->sole()->id))->handle();
    $subjects = Notification::sent($administrator, MonitoringAlertNotification::class)
        ->map(fn ($notification) => $notification->toMail($administrator)->subject)->all();
    expect($subjects)->toBe(['【argus】CPU高負荷', '【argus】メモリ逼迫']);

    $this->travel(6)->minutes();
    recordAlertSamples($server, 89.99, 84.99);
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    expect($cpu->refresh()->resolved_at)->not->toBeNull()
        ->and($memory->refresh()->resolved_at)->not->toBeNull();
    $this->assertDatabaseCount('jobs', 2);

    $this->travel(6)->minutes();
    recordAlertSamples($server, 95, 90);
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('monitoring_alerts', 4);
    $this->assertDatabaseCount('jobs', 4);
});

it('records successful delivery independently, replays failures, and skips a demoted recipient', function () {
    $administrators = User::factory()->admin()->count(2)->create();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $server->forceFill(['metrics_received_at' => now()->subMinutes(5)])->save();
    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    [$first, $second] = MonitoringAlertDelivery::query()->orderBy('user_id')->get();
    $job = new SendMonitoringAlert($first->id);

    Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('SMTP unavailable'));
    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'SMTP unavailable');
    expect($first->refresh()->sent_at)->toBeNull();

    Notification::fake();
    $job->handle();
    $job->handle();
    expect($first->refresh()->sent_at)->not->toBeNull();
    Notification::assertSentToTimes($administrators[0], MonitoringAlertNotification::class, 1);

    $administrators[1]->forceFill(['is_admin' => false])->save();
    (new SendMonitoringAlert($second->id))->handle();
    expect($second->refresh()->skipped_at)->not->toBeNull()
        ->and($second->sent_at)->toBeNull();
    Notification::assertNotSentTo($administrators[1], MonitoringAlertNotification::class);
});

it('does not start alert incidents while SMTP is disabled', function () {
    config(['mail.default' => 'log']);
    User::factory()->admin()->create();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $server->forceFill(['metrics_received_at' => now()->subMinutes(10)])->save();

    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('monitoring_alerts', 0);
    $this->assertDatabaseCount('jobs', 0);
});

it('reads unchanged servers in batches without opening alert transactions', function () {
    User::factory()->admin()->create();
    Server::query()->insert(array_map(fn (int $index): array => [
        'name' => "VM $index",
        'host' => "vm-$index.internal",
        'metrics_received_at' => now(),
    ], range(1, 101)));

    Event::fake([TransactionBeginning::class]);
    DB::enableQueryLog();
    try {
        $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
        expect(DB::getQueryLog())->toHaveCount(7);
    } finally {
        DB::disableQueryLog();
    }

    Event::assertNotDispatched(TransactionBeginning::class);
    $this->assertDatabaseCount('monitoring_alerts', 0);
});

it('rechecks the latest reception before committing an outage candidate', function () {
    User::factory()->admin()->create();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $server->forceFill(['metrics_received_at' => now()->subMinutes(5)])->save();

    Event::listen(TransactionBeginning::class, function () use ($server): void {
        $server->forceFill(['metrics_received_at' => now()])->save();
    });

    $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
    $this->assertDatabaseCount('monitoring_alerts', 0);
    $this->assertDatabaseCount('jobs', 0);
});

it('commits neither the alert nor its queued delivery when the database transaction is rolled back', function () {
    User::factory()->admin()->create();
    $server = Server::create(['name' => 'VM', 'host' => 'vm.internal']);
    $server->forceFill(['metrics_received_at' => now()->subMinutes(5)])->save();

    DB::beginTransaction();
    try {
        $this->artisan('argus:monitoring:check-alerts')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_alerts', 1);
        $this->assertDatabaseCount('monitoring_alert_deliveries', 1);
        $this->assertDatabaseCount('jobs', 1);
    } finally {
        DB::rollBack();
    }

    $this->assertDatabaseCount('monitoring_alerts', 0);
    $this->assertDatabaseCount('monitoring_alert_deliveries', 0);
    $this->assertDatabaseCount('jobs', 0);
});
