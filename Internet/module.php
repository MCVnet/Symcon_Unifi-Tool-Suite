<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSInternet extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'Internet';
    private const PREFIX = 'UTSI';

    public function GetPortForwardRules(): array
    {
        return $this->query('rules');
    }

    public function PortForwardRule(string $ruleId, bool $enabled): bool
    {
        $this->query('rule', ['id' => $ruleId, 'enabled' => $enabled]);
        return true;
    }
}
