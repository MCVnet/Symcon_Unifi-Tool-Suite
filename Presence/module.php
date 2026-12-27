<?php

require_once __DIR__ . '/../libs/Monitor.php';

class UTSPresence extends IPSModule
{
    use UTSMonitor;

    private const KIND = 'Presence';
    private const PREFIX = 'UTSP';
}
