<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Enum;

enum DeviceConnectionStatus: string
{
    case UNKNOWN = 'UNKNOWN';
    case ONLINE = 'ONLINE';
    case OFFLINE = 'OFFLINE';

    public function isOnline(): bool
    {
        return $this === self::ONLINE;
    }

    public function isOffline(): bool
    {
        return $this === self::OFFLINE;
    }

    public function hasReported(): bool
    {
        return $this !== self::UNKNOWN;
    }
}
