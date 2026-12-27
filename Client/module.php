<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSClient extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'Client';
    private const PREFIX = 'UTSE';
}
