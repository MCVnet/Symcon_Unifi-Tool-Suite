<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSClients extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'Clients';
    private const PREFIX = 'UTSM';
}
