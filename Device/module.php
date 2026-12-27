<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSDevice extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'Device';
    private const PREFIX = 'UTSD';
}
