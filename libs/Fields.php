<?php

trait UTSFields
{
    // Field definitions use the controller's wire names. Types stay stable across firmware versions.
    private function fields(string $id, string $title, array $row, string $definitions): void
    {
        foreach (explode('|', $definitions) as $definition) {
            [$key, $type, $label] = explode(':', $definition, 3);
            if (self::KIND === 'Internet') {
                $filter = trim($this->ReadPropertyString('InternetFields'));
                if ($filter !== '' && !in_array($id.$key, array_map('trim', explode(',', $filter)), true)) {
                    continue;
                }
            }
            $v = $row[$key] ?? null;
            if (!is_scalar($v)) {
                continue;
            }
            $value = match ($type) {
                'b' => (bool)$v, 'i','t' => (int)$v, 'f' => (float)$v, default => (string)$v
            };
            $profile = $type === 't' ? '~UnixTimestamp' : ($key === 'satisfaction' ? '~Intensity.100' : '');
            $this->put($id.$key, $title.$label, $value, $profile);
        }
    }

    private function internet(): void
    {
        $system = $this->query('system')[0] ?? [];
        $health = $this->query('health');
        if (!$system && !$health) {
            throw new RuntimeException('Keine Internetdaten');
        }
        if ($this->option('System')) {
            $this->fields('', '', $system, 'version:s:Network-Version|previous_version:s:Vorversion|update_available:b:Update verfügbar|update_downloaded:b:Update geladen|uptime:i:Laufzeit (s)|ubnt_device_type:s:Gerätetyp|udm_version:s:UDM-Version');
        }
        $ports = [];
        if ($this->option('WAN1') || $this->option('WAN2')) {
            try {
                $ports = $this->query('wanDetails', ['speed' => $this->option('Speed')]);
            } catch (RuntimeException $e) {
                $this->SendDebug('UniFi', 'Gateway-Details fehlen. Standortdaten werden weiter ausgewertet.', 0);
            }
        }
        foreach ($health as $h) {
            $sub = $h['subsystem'] ?? '';
            if (!in_array($sub, ['wan', 'www'], true)) {
                continue;
            }
            $this->fields($sub.'_', strtoupper($sub).' · ', $h, 'status:s:Status|latency:f:Latenz (ms)|drops:f:Paketverluste');
            $this->fields('', '', $h, 'gw_version:s:Gateway-Version|wan_ip:s:Aktive WAN-IP|isp_name:s:Anbieter|isp_organization:s:Organisation');
            if ($this->option('Speed')) {
                $this->fields('', '', $h, 'xput_up:f:Upload (Mbit/s)|xput_down:f:Download (Mbit/s)|speedtest_lastrun:t:Letzter Speedtest');
            }
            foreach (['WAN' => 1, 'WAN2' => 2] as $key => $n) {
                $stats = $h['uptime_stats'][$key] ?? $h['uptime_stats']['WAN'.$n] ?? [];
                $ports[$n] ??= [];
                if (is_array($stats)) {
                    $ports[$n] += $stats;
                }
            }
        }
        foreach ([1, 2] as $n) {
            if (!$this->option('WAN'.$n)) {
                continue;
            }
            $row = $ports[$n] ?? [];
            $row['ip'] ??= $system['ip_addrs'][$n - 1] ?? null;
            $id = 'WAN'.$n.'_';
            $label = 'WAN '.$n.' · ';
            $this->fields($id, $label, $row, 'ip:s:IP-Adresse|isp_name:s:Anbieter|isp_organization:s:Organisation|status:s:Internetstatus|up:b:Link aktiv|speed:i:Linkgeschwindigkeit (Mbit/s)|availability:f:Verfügbarkeit (%)|latency_average:f:Mittlere Latenz (ms)|time_period:i:Zeitraum (s)');
            if ($this->option('Speed')) {
                $this->fields($id, $label, $row, 'xput_up:f:Upload (Mbit/s)|xput_down:f:Download (Mbit/s)|speedtest_lastrun:t:Letzter Speedtest');
            }
        }
    }

    private function details(string $id, string $title, array $row): void
    {
        if (self::KIND === 'Device') {
            if ($this->option('Basic')) {
                $this->fields($id, $title, $row, 'model:s:Modell|version:s:Firmware|name:s:Name|ip:s:IP-Adresse|state:i:Gerätestatus|last_seen:t:Zuletzt gesehen|uptime:i:Laufzeit (s)|num_sta:i:Clients|satisfaction:i:Qualität');
            }
            if ($this->option('Hardware')) {
                $this->fields($id, $title, $row['system-stats'] ?? [], 'cpu:f:CPU (%)|mem:f:Speicher (%)');
            }
            if ($this->option('Temperature')) {
                $this->fields($id, $title, $row, 'general_temperature:f:Temperatur (°C)|fan_level:i:Lüfterstufe');
            }
            if ($this->option('Power')) {
                $this->fields($id, $title, $row, 'total_used_power:f:Leistung (W)');
            }
            if ($this->option('Specific')) {
                foreach (['wan1', 'wan2'] as $wan) {
                    $this->fields($id.$wan.'_', $title.strtoupper($wan).' · ', $row[$wan] ?? [], 'ip:s:IP-Adresse|up:b:Link aktiv|tx_bytes:f:Gesendet (Byte)|rx_bytes:f:Empfangen (Byte)|tx_packets:i:TX-Pakete|rx_packets:i:RX-Pakete|tx_errors:i:TX-Fehler|rx_errors:i:RX-Fehler');
                }
            }
            return;
        }
        if ($this->option('Network')) {
            $this->fields($id, $title, $row, 'ip:s:IP-Adresse|hostname:s:Hostname|name:s:Name|last_seen:t:Zuletzt gesehen|uptime:i:Laufzeit (s)|satisfaction:i:Qualität');
        }
        if ($this->option('Connection')) {
            $this->fields($id, $title, $row, 'is_wired:b:Kabelgebunden|last_uplink_name:s:Letzter Uplink|sw_mac:s:Switch|sw_port:i:Port|ap_mac:s:Access Point|channel:i:Kanal|radio:s:Funkband|essid:s:WLAN|rssi:i:RSSI|noise:i:Rauschen (dBm)|signal:i:Signal (dBm)');
        }
        if ($this->option('Transfer')) {
            $this->fields($id,$title,$row,'tx_bytes:f:Gesendet (Byte)|rx_bytes:f:Empfangen (Byte)|tx_packets:i:TX-Pakete|rx_packets:i:RX-Pakete');
        }
    }
}
