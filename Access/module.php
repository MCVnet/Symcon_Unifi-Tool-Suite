<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSAccess extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'Access';
    private const PREFIX = 'UTSA';

    public function Block(string $mac): bool
    {
        return $this->control($mac, 0, false);
    }

    public function Unblock(string $mac): bool
    {
        return $this->control($mac, 0, true);
    }
}
