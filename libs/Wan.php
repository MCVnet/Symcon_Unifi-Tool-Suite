<?php

final class UTSWan
{
    // Do not infer the provider or speedtest source from the currently active uplink.
    public static function collect(array $devices, array $history): array
    {
        $gateways = array_filter($devices, static fn ($d) => is_array($d)
            && ($d['adopted'] ?? true) && empty($d['is_access_point'])
            && ($d['device_mode_override'] ?? '') !== 'mesh'
            && (isset($d['wan1']) || isset($d['wan2']) || isset($d['geo_info']['WAN'])));
        $gateway = count($gateways) === 1 ? reset($gateways) : [];
        $result = [];
        $interfaces = [];
        foreach ([1 => 'WAN', 2 => 'WAN2'] as $n => $group) {
            $port = $gateway['wan'.$n] ?? [];
            $geo = [];
            foreach (['geo_info', 'active_geo_info', 'last_geo_info'] as $source) {
                $part = $gateway[$source][$group] ?? $gateway[$source]['WAN'.$n] ?? [];
                if (is_array($part)) {
                    $geo += array_filter($part, static fn ($value) => is_scalar($value) && trim((string)$value) !== '');
                }
            }
            $alive = $gateway['last_wan_interfaces'][$group]['alive'] ?? null;
            $result[$n] = array_filter([
                'ip' => $port['ip'] ?? null,
                'isp_name' => $geo['isp_name'] ?? $geo['isp'] ?? $port['isp_name'] ?? null,
                'isp_organization' => $geo['isp_organization'] ?? $geo['isp_org'] ?? $geo['organization'] ?? $port['isp_organization'] ?? null,
                'status' => $gateway['last_wan_status'][$group] ?? (is_bool($alive) ? ($alive ? 'online' : 'offline') : null),
                'up' => $port['up'] ?? null,
                'speed' => $port['speed'] ?? null
            ], static fn ($v) => is_scalar($v) && $v !== '');
            foreach (['name', 'ifname'] as $key) {
                if (!empty($port[$key])) {
                    $interfaces[$port[$key]][$n] = true;
                }
            }
        }
        $test = $gateway['speedtest-status'] ?? $gateway['speedtest_status'] ?? [];
        $source = preg_replace('/^if!/', '', (string)($test['source_interface'] ?? ''));
        $matches = $interfaces[$source] ?? [];
        if (count($matches) === 1) {
            $history[] = [
                'wan_networkgroup' => 'WAN'.array_key_first($matches),
                'time' => $test['rundate'] ?? 0,
                'download_mbps' => $test['xput_download'] ?? null,
                'upload_mbps' => $test['xput_upload'] ?? null
            ];
        }
        $latest = [];
        foreach ($history as $entry) {
            $n = match (strtoupper($entry['wan_networkgroup'] ?? $entry['wan_group'] ?? '')) {
                'WAN', 'WAN1' => 1, 'WAN2' => 2, default => 0
            };
            if (!$n && !isset($entry['wan_networkgroup']) && !isset($entry['wan_group'])) {
                $portName = $entry['interface_name'] ?? $entry['ifname'] ?? '';
                $match = $interfaces[$portName] ?? [];
                $n = count($match) === 1 ? array_key_first($match) : 0;
            }
            $entry['download_mbps'] ??= $entry['xput_down'] ?? $entry['download'] ?? null;
            $entry['upload_mbps'] ??= $entry['xput_up'] ?? $entry['upload'] ?? null;
            $time = (int)($entry['time'] ?? 0);
            if ($time > 100000000000) {
                $time = intdiv($time, 1000);
            }
            if (!$n || $time <= ($latest[$n]['speedtest_lastrun'] ?? 0)
                || !is_numeric($entry['download_mbps'] ?? null) || !is_numeric($entry['upload_mbps'] ?? null)) {
                continue;
            }
            $latest[$n] = ['speedtest_lastrun' => $time, 'xput_down' => $entry['download_mbps'], 'xput_up' => $entry['upload_mbps']];
        }
        foreach ($latest as $n => $values) {
            $result[$n] += $values;
        }
        return $result;
    }
}
