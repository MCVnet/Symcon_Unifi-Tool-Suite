<?php

require_once __DIR__ . '/Bus.php';
require_once __DIR__ . '/Fields.php';
require_once __DIR__ . '/Settings.php';

final class UTSReportedFailure extends RuntimeException {}

trait UTSMonitor
{
    use UTSFields;
    use UTSSettings;

    private function query(string $op, array $parameters = []): array
    {
        $response = $this->SendDataToParent(json_encode(['DataID' => UTSBus::REQUEST, 'op' => $op] + $parameters));
        $reply = json_decode((string)$response, true);
        if (!is_array($reply['data'] ?? null)) {
            if (($reply['logged'] ?? false) === true) {
                throw new UTSReportedFailure($reply['error']);
            }
            throw new RuntimeException($reply['error'] ?? 'Keine Antwort vom Controller');
        }
        return $reply['data'];
    }

    private function showDetail(string $id): bool
    {
        return self::KIND !== 'Presence' || $this->option('Diagnostics')
            || @IPS_GetObjectIDByIdent($id, $this->InstanceID) !== false;
    }

    private function put(string $id, string $name, $value, string $profile = ''): void
    {
        if (!$this->showDetail($id)) {
            return;
        }
        $type = ['boolean' => 0, 'integer' => 1, 'double' => 2, 'string' => 3][gettype($value)];
        if (!@IPS_GetObjectIDByIdent($id, $this->InstanceID)) {
            $this->MaintainVariable($id, $name, $type, $profile, 0, true);
            $variable = @IPS_GetObjectIDByIdent($id, $this->InstanceID);
            if ($variable && preg_match('/^M[0-9a-f]{12}(P[0-9]+)?_/', $id)) {
                $this->rememberNewVariable($id, $variable);
            }
        }
        $this->SetValue($id, $value);
    }

    public function Refresh(): bool
    {
        $key = 'UTS.Poll.'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key, 1)) {
            return false;
        }
        try {
            if (self::KIND === 'Internet') {
                $this->internet();
            } else {
                $this->pollTargets();
            }
            $this->put('Updated', 'Letzte erfolgreiche Abfrage', time(), '~UnixTimestamp');
            $this->SetBuffer('PollError', '');
            $this->SetStatus(102);
            $this->SendDebug('UniFi', 'Aktualisiert', 0);
            return true;
        } catch (Throwable $e) {
            $this->SetStatus(201);
            $message = $e instanceof RuntimeException ? $e->getMessage() : 'Datenverarbeitung fehlgeschlagen';
            if ($e instanceof UTSReportedFailure) {
                $this->SendDebug('UniFi', 'Abruf fehlgeschlagen. Siehe Meldung des Controllers.', 0);
            } elseif ($this->GetBuffer('PollError') !== $message) {
                $this->LogMessage($message, KL_WARNING);
                $this->SetBuffer('PollError', $message);
            }
            return false;
        } finally {
            try {
                $this->saveNewVariables();
            } finally {
                IPS_SemaphoreLeave($key);
            }
        }
    }

    private function pollTargets(): void
    {
        $targets = $this->targets();
        $op = match (self::KIND) {
            'Device','PoE' => 'devices', 'Access' => 'users', default => 'clients'
        };
        $index = [];
        $macs = array_values(array_unique(array_column($targets, 0)));
        foreach ($this->query($op, ['targets' => $macs, 'presence' => self::KIND === 'Presence']) as $row) {
            if (empty($row['mac'])) {
                throw new RuntimeException('Gerätedatensatz ohne MAC-Adresse');
            }
            $mac = strtolower(str_replace('-', ':', trim($row['mac'])));
            if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D', $mac)) {
                throw new RuntimeException('Ungültige MAC-Adresse in der Controller-Antwort');
            }
            $index[$mac] = $row;
        }
        $pending = json_decode($this->GetBuffer('Missing'), true) ?: [];
        $changes = 0;
        $now = time();
        foreach ($targets as $id => [$mac,$title,$port]) {
            $row = $index[$mac] ?? null;
            if (self::KIND === 'Presence') {
                $seen = (int)($row['last_seen'] ?? 0);
                if ($seen > 100000000000) {
                    $seen = intdiv($seen, 1000);
                }
                $limit = $this->ReadPropertyInteger('MaxAge');
                $stale = $limit > 0 && $seen > 0 && $now - $seen > $limit;
                $present = $row !== null && !in_array($row['is_online'] ?? true, [false, 0, '0', 'false'], true) && !$stale;
                $reason = $present ? 'Verbunden' : ($stale ? 'Letzter Kontakt veraltet' : 'Nicht verbunden');
                if ($seen > 0) {
                    $this->put($id.'LastSeen', $title.'Letzter Controller-Kontakt', $seen, '~UnixTimestamp');
                }
                $old = $this->GetValue($id.'Present');
                if ($present) {
                    unset($pending[$id]);
                } elseif ($old) {
                    $pending[$id] ??= $now;
                    $remaining = $this->ReadPropertyInteger('Delay') - ($now - $pending[$id]);
                    $present = $remaining > 0;
                    if ($present) {
                        $reason .= ' · Wartezeit noch '.$remaining.' s';
                    } else {
                        unset($pending[$id]);
                    }
                }
                $this->put($id.'Reason', $title.'Erkennung', $reason);
                if ($old !== $present) {
                    ++$changes;
                    $this->put($id.'LastChange', $title.'Letzter Wechsel', $now, '~UnixTimestamp');
                }
                $this->SetValue($id.'Present', $present);
            } elseif (self::KIND === 'Access') {
                $known = isset($row['blocked']) && is_bool($row['blocked']);
                $this->put($id.'Known', $title.'Sperrstatus bekannt', $known);
                if ($known) {
                    $this->SetValue($id.'Allowed', !$row['blocked']);
                }
            } elseif (self::KIND === 'PoE') {
                foreach ($row['port_table'] ?? [] as $p) {
                    if (($p['port_idx'] ?? null) === $port) {
                        $this->fields($id, $title, $p, 'poe_enable:b:PoE aktiv|poe_mode:s:PoE-Modus|poe_power:f:Leistung (W)|up:b:Link aktiv');
                    }
                }
            } else {
                $online = self::KIND === 'Device' ? (int)($row['state'] ?? 0) === 1 : $row !== null;
                $this->put($id.'Online', $title.'Online', $online, '~Presence');
                if ($row) {
                    $this->details($id, $title, $row);
                }
            }
        }
        if (self::KIND === 'Presence') {
            $this->SetBuffer('Missing', json_encode($pending));
            if ($changes > 0 && $this->showDetail('ChangeCount')) {
                $this->SetValue('ChangeCount', $this->GetValue('ChangeCount') + $changes);
            }
            if ($this->option('Notify') && $this->showDetail('Changed')) {
                $this->SetValue('Changed', $changes > 0);
            }
        }
    }

    private function control(string $mac, int $port, bool $value): bool
    {
        foreach ($this->targets() as $id => [$target,$title,$number]) {
            if ($target !== strtolower($mac) || $port !== $number) {
                continue;
            }
            if (self::KIND === 'Access') {
                $this->query('access', ['mac' => $target, 'allow' => $value]);
                $this->SetValue($id.'Allowed', $value);
                $this->put($id.'Known', $title.'Sperrstatus bekannt', false);
                return true;
            }
            if (self::KIND === 'PoE' && $value) {
                $this->query('cycle', ['mac' => $target, 'port' => $port]);
                $this->SetValue($id.'Cycle', false);
                return true;
            }
        }
        throw new RuntimeException('Ziel oder Aktion nicht konfiguriert');
    }

    public function RequestAction($Ident, $Value)
    {
        if (!in_array($Value, [true, false, 1, 0, '1', '0'], true)) {
            throw new InvalidArgumentException('Bitte Ein oder Aus wählen.');
        }
        foreach ($this->targets() as $id => [$mac,,$port]) {
            if (self::KIND === 'Access' && $Ident === $id.'Allowed') {
                return $this->control($mac, 0, (bool)$Value);
            }
            if (self::KIND === 'PoE' && $Ident === $id.'Cycle') {
                return $Value ? $this->control($mac, $port, true) : false;
            }
        }
        throw new RuntimeException('Unbekannte Aktion');
    }
}
