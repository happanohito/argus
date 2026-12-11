<?php

namespace App\Console\Commands;

use App\Actions\EvaluateMonitoringAlerts;
use Illuminate\Console\Command;

class CheckMonitoringAlerts extends Command
{
    protected $signature = 'argus:monitoring:check-alerts';

    protected $description = 'Detect monitoring incidents and queue one notification per administrator';

    public function handle(EvaluateMonitoringAlerts $alerts): int
    {
        $alerts->run();

        return self::SUCCESS;
    }
}
