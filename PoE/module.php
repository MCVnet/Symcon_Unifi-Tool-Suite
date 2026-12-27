<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSPoE extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'PoE';
    private const PREFIX = 'UTSW';

    public function Cycle(string $mac, int $port): bool
    {
        return $this->control($mac, $port, true);
    }
}
