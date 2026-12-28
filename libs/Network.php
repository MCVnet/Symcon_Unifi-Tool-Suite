<?php

require_once __DIR__ . '/Wan.php';

final class UTSFailure extends RuntimeException
{
}

trait UTSNetwork
{
    private function route(array $r): array
    {
        $base = '/api/s/' . $this->ReadPropertyString('Site') . '/';
        $reads = ['sites' => '/api/self/sites', 'clients' => $base.'stat/sta', 'devices' => $base.'stat/device',
            'users' => $base.'stat/alluser', 'system' => $base.'stat/sysinfo', 'health' => $base.'stat/health',
            'rules' => $base.'rest/portforward'];
        $op = $r['op'] ?? '';
        if ($op === 'wanDetails') {
            $devices = $this->request($reads['devices']);
            $history = [];
            if (($r['speed'] ?? false) && !$this->ReadPropertyBoolean('Legacy')) {
                try {
                    $history = $this->request('/v2/api/site/'.$this->ReadPropertyString('Site').'/speedtest');
                } catch (UTSFailure $e) {
                    $this->SendDebug('UniFi', 'Kein separater Speedtest-Verlauf verfügbar.', 0);
                }
            }
            return UTSWan::collect($devices, $history);
        }
        if (isset($reads[$op])) {
            if ($op === 'health') {
                try {
                    $rows = $this->request($reads[$op]);
                } catch (UTSFailure $error) {
                    if ($error->getCode() !== 404) {
                        throw $error;
                    }
                    $rows = [];
                }
                if (!$rows) {
                    foreach ($this->request('/api/stat/sites') as $site) {
                        if (($site['name'] ?? null) === $this->ReadPropertyString('Site')) {
                            $rows = $site['health'] ?? [];
                            break;
                        }
                    }
                }
            } elseif ($op === 'clients') {
                try {
                    $rows = $this->request($reads[$op]);
                } catch (UTSFailure $e) {
                    if (!in_array($e->getCode(), [200, 500, 502, 503, 504], true)) {
                        throw $e;
                    }
                    $this->SendDebug('UniFi', 'Clientliste wird einmal erneut abgerufen (HTTP '.$e->getCode().').', 0);
                    usleep(350000);
                    $rows = $this->request($reads[$op]);
                }
            } else {
                $rows = $this->request($reads[$op]);
            }
            // Only pass fields consumed by child modules across the Symcon bus.
            $fields = match ($op) {
                'sites' => 'name desc',
                'devices' => 'mac name model version ip state last_seen uptime num_sta satisfaction system-stats general_temperature fan_level total_used_power wan1 wan2 port_table',
                'clients' => 'mac is_online name hostname ip last_seen uptime satisfaction is_wired last_uplink_name sw_mac sw_port ap_mac channel radio essid rssi noise signal tx_bytes rx_bytes tx_packets rx_packets',
                'users' => 'mac name hostname blocked',
                'system' => 'version previous_version update_available update_downloaded uptime ubnt_device_type udm_version ip_addrs',
                'health' => 'subsystem status latency drops gw_version wan_ip isp_name isp_organization xput_up xput_down speedtest_lastrun uptime_stats',
                'rules' => '_id name enabled'
            };
            if (isset($r['targets']) && in_array($op, ['clients', 'users', 'devices'], true)) {
                $wanted = array_fill_keys($r['targets'], true);
                $selected = [];
                foreach ($rows as $row) {
                    $mac = strtolower(str_replace('-', ':', trim($row['mac'] ?? '')));
                    if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D', $mac)) {
                        throw new UTSFailure('Ungültige Gerätedaten vom Controller.');
                    }
                    if (isset($wanted[$mac])) {
                        $selected[] = $row;
                    }
                }
                $rows = $selected;
                if ($op === 'clients' && ($r['presence'] ?? false)) {
                    $fields = 'mac is_online last_seen';
                }
            }
            $keys = array_flip(explode(' ', $fields));
            return array_map(static fn (array $row) => array_intersect_key($row, $keys), $rows);
        }
        if ($op === 'rule' && !$this->ReadPropertyBoolean('Forwarding')) {
            throw new UTSFailure('Portweiterleitungen sind unter Berechtigungen gesperrt.');
        }
        if ($op === 'rule' && $this->ReadPropertyBoolean('Forwarding') && is_bool($r['enabled'] ?? null)
            && preg_match('/^[a-zA-Z0-9_-]+$/D', $r['id'] ?? '')
            && in_array($r['id'], array_column($this->request($reads['rules']), '_id'), true)) {
            return $this->request($reads['rules'].'/'.$r['id'], 'PUT', ['enabled' => $r['enabled']]);
        }
        $mac = $r['mac'] ?? '';
        if (!$this->ReadPropertyBoolean('Write') || !preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D', $mac)) {
            throw new UTSFailure('Schreibzugriff gesperrt oder Ziel ungültig');
        }
        if ($op === 'access' && is_bool($r['allow'] ?? null)) {
            return $this->request($base.'cmd/stamgr', 'POST', ['cmd' => $r['allow'] ? 'unblock-sta' : 'block-sta', 'mac' => $mac]);
        }
        if ($op === 'cycle' && is_int($r['port'] ?? null) && $r['port'] > 0 && $r['port'] <= 1024) {
            return $this->request($base.'cmd/devmgr', 'POST', ['cmd' => 'power-cycle', 'mac' => $mac, 'port_idx' => $r['port']]);
        }
        throw new UTSFailure('Aktion oder Port ungültig');
    }

    private function request(string $path, string $method = 'GET', array $body = []): array
    {
        $legacy = $this->ReadPropertyBoolean('Legacy');
        $session = json_decode($this->GetBuffer('Session'), true) ?: [];
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            if (!$session) {
                [$code, $login] = $this->http(
                    $legacy ? '/api/login' : '/api/auth/login',
                    'POST',
                    ['username' => $this->ReadPropertyString('User'), 'password' => $this->ReadPropertyString('Password')],
                    $session
                );
                if ($code !== 200 || empty($session['cookies']) || ($login['meta']['rc'] ?? 'ok') !== 'ok') {
                    throw new UTSFailure('Anmeldung fehlgeschlagen. Prüfe den lokalen Benutzernamen und das Passwort sowie unter „Erweitert“ den Servertyp.');
                }
            }
            [$code, $reply] = $this->http(($legacy ? '' : '/proxy/network').$path, $method, $body, $session);
            if ($code === 401 || ($reply['meta']['msg'] ?? '') === 'api.err.LoginRequired') {
                $session = [];
                $this->SetBuffer('Session', '');
                continue;
            }
            $this->SetBuffer('Session', json_encode($session));
            if (str_starts_with($path, '/v2/') && $code === 200 && is_array($reply['data'] ?? null)
                && ($reply['meta']['rc'] ?? 'ok') === 'ok') {
                return $reply['data'];
            }
            $context = str_ends_with($path, '/stat/sta') ? 'Clientliste' : 'Network-API';
            if ($code < 200 || $code >= 300) {
                $reason = match (true) {
                    $code >= 500 => 'Serverfehler bei UniFi Network',
                    $code === 403 => 'Zugriff verweigert. Berechtigungen prüfen',
                    $code === 404 => 'Standort oder Schnittstelle nicht gefunden',
                    $code === 429 => 'Zu viele Anfragen. Abfrageintervall erhöhen',
                    default => 'Anfrage abgelehnt'
                };
                throw new UTSFailure($context.' – '.$reason.' (HTTP '.$code.')', $code);
            }
            if (($reply['meta']['rc'] ?? '') !== 'ok' || !is_array($reply['data'] ?? null)) {
                $reason = match (true) {
                    !is_array($reply) => 'Keine gültige JSON-Antwort',
                    ($reply['meta']['rc'] ?? '') === 'error' => 'UniFi meldet einen API-Fehler',
                    ($reply['meta']['rc'] ?? '') !== 'ok' => 'Erfolgsbestätigung fehlt',
                    default => 'Datenliste fehlt oder ist ungültig'
                };
                throw new UTSFailure($context.' – '.$reason.' (HTTP '.$code.')', $code);
            }
            return $reply['data'];
        }
        throw new UTSFailure('Sitzung abgelaufen – lokale Anmeldung prüfen');
    }

    protected function http(string $path, string $method, array $body, array &$session): array
    {
        $curl = curl_init('https://'.$this->ReadPropertyString('Host').':'.$this->ReadPropertyInteger('Port').$path);
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if (!empty($session['csrf'])) {
            $headers[] = 'X-CSRF-Token: '.$session['csrf'];
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_COOKIEFILE => '',
            CURLOPT_TIMEOUT => max(2, min(20, $this->ReadPropertyInteger('Timeout'))),
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($handle, $line) use (&$session) {
                if (stripos($line, 'x-csrf-token:') === 0) {
                    $session['csrf'] = trim(substr($line, 13));
                }
                return strlen($line);
            }
        ]);
        $pin = trim($this->ReadPropertyString('KeyPin'));
        if ($pin !== '') {
            if (!preg_match('~^sha256//[A-Za-z0-9+/]{43}=$~D', $pin)
                || !defined('CURLOPT_PINNEDPUBLICKEY')
                || !curl_setopt($curl, CURLOPT_PINNEDPUBLICKEY, $pin)) {
                throw new UTSFailure('Schlüssel-Pin ungültig oder von cURL nicht unterstützt.');
            }
            // Only the explicitly trusted public key may authenticate this server.
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 0);
        }
        foreach ($session['cookies'] ?? [] as $cookie) {
            curl_setopt($curl, CURLOPT_COOKIELIST, $cookie);
        }
        if ($body) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $raw = curl_exec($curl);
        if ($raw === false) {
            if (curl_errno($curl) === 60) {
                throw new UTSFailure('cURL 60 – Zertifikat nicht vertrauenswürdig oder Name unpassend. Passenden DNS-Namen verwenden oder Zertifikat anzeigen und Schlüssel-Pin prüfen.');
            }
            if (curl_errno($curl) === 90) {
                throw new UTSFailure('Schlüssel-Pin stimmt nicht überein. Controller-Identität vor einer Änderung prüfen.');
            }
            $code = curl_errno($curl);
            $hint = match ($code) {
                6 => 'Der Controller-Name wurde nicht gefunden. Prüfe die Schreibweise oder verwende die IP-Adresse.',
                7 => 'Der Controller ist nicht erreichbar. Prüfe die Adresse und unter „Erweitert“ den HTTPS-Port.',
                28 => 'Der Controller antwortet zu langsam. Prüfe das Netzwerk oder erhöhe unter „Erweitert“ die Wartezeit.',
                default => 'Verbindung fehlgeschlagen. Prüfe die Adresse und den HTTPS-Port.'
            };
            throw new UTSFailure($hint.' (cURL '.$code.')');
        }
        $session['cookies'] = curl_getinfo($curl, CURLINFO_COOKIELIST);
        if (empty($session['csrf'])) {
            foreach ($session['cookies'] as $entry) {
                $parts = explode("\t", $entry);
                if (($parts[5] ?? '') === 'TOKEN') {
                    $payload = explode('.', $parts[6] ?? '')[1] ?? '';
                    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
                    $token = $claims['csrfToken'] ?? '';
                    if (is_string($token) && preg_match('/^[A-Za-z0-9._~-]+$/D', $token)) {
                        $session['csrf'] = $token;
                    }
                }
            }
        }
        $reply = json_decode($raw, true);
        // Associative decoding alone cannot distinguish an empty object from an empty list.
        if (str_ends_with($path, '/stat/sta') && is_array($reply['data'] ?? null)) {
            $data = $reply['data'];
            if (($data === [] && !is_array(json_decode($raw)->data ?? null))
                || ($data !== [] && array_keys($data) !== range(0, count($data) - 1))) {
                unset($reply['data']);
            }
        }
        return [(int)curl_getinfo($curl, CURLINFO_HTTP_CODE), $reply];
    }
}
