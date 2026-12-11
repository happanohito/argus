<?php

namespace App\Models;

enum MonitoringAlertKind: string
{
    case ReceptionLost = 'reception_lost';
    case CpuHigh = 'cpu_high';
    case MemoryHigh = 'memory_high';

    public function label(): string
    {
        return match ($this) {
            self::ReceptionLost => '受信途絶',
            self::CpuHigh => 'CPU高負荷',
            self::MemoryHigh => 'メモリ逼迫',
        };
    }
}
