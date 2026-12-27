<?php

require_once __DIR__ . '/Form.php';

trait UTSSettings
{
    private function groups(): array
    {
        return match (self::KIND) {
            'Presence' => ['Notify' => 'Änderungssignal'],
            'Device' => ['Basic' => 'Basisdaten', 'Hardware' => 'CPU und Speicher', 'Temperature' => 'Temperatur und Lüfter', 'Power' => 'Leistung', 'Specific' => 'WAN-Zähler'],
            'Client','Clients' => ['Network' => 'Netzwerk', 'Connection' => 'Verbindung', 'Transfer' => 'Datenverkehr'],
            'Internet' => ['System' => 'System und Updates', 'WAN1' => 'WAN 1', 'WAN2' => 'WAN 2', 'Speed' => 'Speedtest'],
            default => []
        };
    }

    private function option(string $key): bool
    {
        return $this->ReadPropertyBoolean($key);
    }

    public function Create()
    {
        parent::Create();
        $this->RegisterAttributeString('OwnedVariables', '{}');
        $this->ConnectParent(UTSBus::CONTROLLER);
        $this->RegisterPropertyInteger('Interval', self::KIND === 'Presence' ? 15 : 60);
        if (self::KIND === 'Internet') {
            $this->RegisterPropertyString('InternetFields', '');
        } else {
            $this->RegisterPropertyString('Targets', '[]');
        }
        if (self::KIND === 'Presence') {
            $this->RegisterPropertyBoolean('Diagnostics', false);
            $this->RegisterPropertyInteger('Delay', 30);
            $this->RegisterPropertyInteger('MaxAge', 0);
        }
        foreach ($this->groups() as $key => $label) {
            $this->RegisterPropertyBoolean($key, true);
        }
        $this->RegisterTimer('Poll', 0, self::PREFIX.'_Refresh($_IPS["TARGET"]);');
    }

    private function targets(): array
    {
        if (self::KIND === 'Internet') {
            return [];
        }
        $rows = json_decode($this->ReadPropertyString('Targets'), true);
        if (!$rows || !is_array($rows) || (in_array(self::KIND, ['Client', 'Device'], true) && count($rows) !== 1)) {
            throw new RuntimeException('Bitte passende Anzahl von Geräten konfigurieren');
        }
        $targets = [];
        foreach ($rows as $item) {
            $mac = strtolower(trim($item['Mac'] ?? ''));
            $port = self::KIND === 'PoE' ? (int)($item['Port'] ?? 0) : 0;
            $id = 'M'.str_replace(':', '', $mac).($port ? 'P'.$port : '').'_';
            if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D', $mac) || isset($targets[$id])
                || (self::KIND === 'PoE' && ($port < 1 || $port > 1024))) {
                throw new RuntimeException('MAC-Adresse, Port oder doppelte Zeile prüfen');
            }
            $name = trim($item['Label'] ?? '') ?: $mac;
            $first = $port && !empty($item['Range']) ? 1 : $port;
            for ($n = $first; $n <= $port; ++$n) {
                $key = 'M'.str_replace(':', '', $mac).($n ? 'P'.$n : '').'_';
                if (isset($targets[$key])) {
                    throw new RuntimeException('Port doppelt konfiguriert');
                }
                $targets[$key] = [$mac, $name.($n ? ' Port '.$n : '').' · ', $n];
            }
        }
        return $targets;
    }

    private array $newVariables = [];

    // Track actual IDs so a similarly named user variable is never removed by prefix alone.
    private function rememberNewVariable(string $ident, int $variable): void
    {
        $this->newVariables[$ident] = $variable;
    }

    private function saveNewVariables(): void
    {
        if ($this->newVariables) {
            $owned = json_decode($this->ReadAttributeString('OwnedVariables'), true) ?: [];
            $this->WriteAttributeString('OwnedVariables', json_encode($this->newVariables + $owned));
            $this->newVariables = [];
        }
    }

    private function registerSwitch(string $ident, string $name, string $profile): void
    {
        $existing = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        $variable = $this->RegisterVariableBoolean($ident, $name, $profile);
        if (!$existing && $variable) {
            $this->rememberNewVariable($ident, $variable);
        }
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('Poll', 0);
        try {
            $targets = $this->targets();
        } catch (Throwable $e) {
            $this->SetStatus(200);
            return;
        }
        if (self::KIND === 'Presence') {
            $pending = json_decode($this->GetBuffer('Missing'), true) ?: [];
            $this->SetBuffer('Missing', json_encode(array_intersect_key($pending, $targets)));
        }
        $owned = json_decode($this->ReadAttributeString('OwnedVariables'), true) ?: [];
        $removed = false;
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $child) {
            $object = IPS_GetObject($child);
            $ident = $object['ObjectIdent'];
            if ($object['ObjectType'] === 2 && preg_match('/^M[0-9a-f]{12}(P[0-9]+)?_/', $ident, $m) && !isset($targets[$m[0]])) {
                if (($owned[$ident] ?? null) === $child) {
                    $this->UnregisterVariable($ident);
                    unset($owned[$ident]);
                    $removed = true;
                }
            } elseif (self::KIND === 'Presence' && $object['ObjectType'] === 2
                && preg_match('/^(Updated|Changed|ChangeCount|M[0-9a-f]{12}_(LastSeen|LastChange|Reason))$/D', $ident)) {
                IPS_SetHidden($child, !$this->option('Diagnostics') || ($ident === 'Changed' && !$this->option('Notify')));
            }
        }
        if ($removed) {
            $this->WriteAttributeString('OwnedVariables', json_encode($owned));
        }
        foreach ($targets as $id => [$mac,$title]) {
            if (self::KIND === 'Presence') {
                $this->registerSwitch($id.'Present', substr($title, 0, -strlen(' · ')), '~Presence');
            } elseif (self::KIND === 'Access' || self::KIND === 'PoE') {
                $access = self::KIND === 'Access';
                $action = $id.($access ? 'Allowed' : 'Cycle');
                $this->registerSwitch($action, $title.($access ? 'Zugang erlaubt' : 'PoE neu starten'), '~Switch');
                $this->EnableAction($action);
                if ($access) {
                    $this->put($id.'Known', $title.'Sperrstatus bekannt', false);
                }
            }
        }
        if (self::KIND === 'Presence') {
            if ($this->option('Diagnostics')) {
                $this->RegisterVariableInteger('ChangeCount', 'Anzahl der Anwesenheitswechsel');
                if ($this->option('Notify')) {
                    $this->RegisterVariableBoolean('Changed', 'Anwesenheit geändert', '~Switch');
                }
            }
        }
        $this->saveNewVariables();
        $seconds = $this->ReadPropertyInteger('Interval');
        $this->SetTimerInterval('Poll', $seconds > 0 ? max(10, min(86400, $seconds)) * 1000 : 0);
        $this->SetStatus(102);
    }

    public function Discover(): string
    {
        try {
            $op = match (self::KIND) {
                'Device','PoE' => 'devices', 'Access' => 'users', default => 'clients'
            };
            $options = [];
            foreach ($this->query($op) as $row) {
                if (isset($row['mac'])) {
                    $ports = [];
                    if (self::KIND === 'PoE') {
                        foreach ($row['port_table'] ?? [] as $port) {
                            if (isset($port['port_idx']) && (!empty($port['port_poe']) || isset($port['poe_mode']))) {
                                $ports[] = $port['port_idx'];
                            }
                        }
                    }
                    $suffix = $ports ? ' · PoE: '.implode(', ', $ports) : '';
                    $options[] = ['caption' => ($row['name'] ?? $row['hostname'] ?? 'Gerät').' · '.$row['mac'].$suffix, 'value' => $row['mac']];
                }
            }
            $this->SetBuffer('Choices', json_encode($options));
            $this->ReloadForm();
            return count($options).' Geräte gefunden';
        } catch (Throwable $e) {
            return 'Abruf fehlgeschlagen – Controller prüfen';
        }
    }

    public function GetConfigurationForm()
    {
        $elements = [['type' => 'NumberSpinner', 'name' => 'Interval', 'caption' => 'Abfrage in Sekunden (0 = manuell, mindestens 10)', 'minimum' => 0, 'maximum' => 86400]];
        $actions = [['type' => 'Button', 'caption' => 'Jetzt aktualisieren', 'onClick' => 'echo '.self::PREFIX.'_Refresh($id) ? "Aktualisiert" : "Einstellungen und Meldungen prüfen";']];
        if (self::KIND === 'Internet') {
            $elements[] = ['type' => 'ValidationTextBox', 'name' => 'InternetFields', 'caption' => 'Nur diese Variablen-Idents (Kommaliste, leer = alle aktiven Gruppen)'];
        } else {
            $choices = json_decode($this->GetBuffer('Choices'), true) ?: [];
            $columns = [
                ['name' => 'Label', 'caption' => 'Bezeichnung', 'width' => '40%', 'add' => '', 'edit' => ['type' => 'ValidationTextBox']],
                ['name' => 'Mac', 'caption' => 'MAC-Adresse', 'width' => 'auto', 'add' => '', 'edit' => $choices ? ['type' => 'Select', 'options' => $choices] : ['type' => 'ValidationTextBox']]
            ];
            if (self::KIND === 'PoE') {
                $columns[] = ['name' => 'Range', 'caption' => '1 bis Port', 'width' => '100px', 'add' => false, 'edit' => ['type' => 'CheckBox']];
                $columns[] = ['name' => 'Port', 'caption' => 'Port', 'width' => '100px', 'add' => 1, 'edit' => ['type' => 'NumberSpinner', 'minimum' => 1, 'maximum' => 1024]];
            }
            $elements[] = ['type' => 'Label', 'caption' => in_array(self::KIND, ['Device', 'Client'], true) ? 'Genau ein Gerät eintragen' : 'Eine Zeile pro Gerät oder PoE-Port'];
            $elements[] = ['type' => 'List', 'name' => 'Targets', 'caption' => 'Geräte', 'rowCount' => 5, 'add' => true, 'delete' => true, 'columns' => $columns];
            $actions[] = ['type' => 'Button', 'caption' => 'Geräte laden (vorher Änderungen speichern)', 'onClick' => 'echo '.self::PREFIX.'_Discover($id);'];
            $actions[] = ['type' => 'Button', 'caption' => 'MAC manuell eingeben', 'onClick' => self::PREFIX.'_Manual($id);'];
        }
        if (self::KIND === 'Presence') {
            $elements[] = ['type' => 'NumberSpinner', 'name' => 'MaxAge', 'caption' => 'Veraltete Clients nach Sekunden ignorieren (0 = aus)', 'minimum' => 0, 'maximum' => 86400];
            $elements[] = ['type' => 'NumberSpinner', 'name' => 'Delay', 'caption' => 'Abwesenheit verzögern (s)', 'minimum' => 0, 'maximum' => 86400];
        }
        foreach ($this->groups() as $key => $label) {
            $elements[] = ['type' => 'CheckBox', 'name' => $key, 'caption' => $label];
        }
        if (self::KIND === 'Presence') {
            $fields = array_column($elements, null, 'name');
            $advanced = [$fields['Interval'], $fields['MaxAge'],
                ['type' => 'CheckBox', 'name' => 'Diagnostics', 'caption' => 'Zusätzliche Diagnosevariablen anzeigen'],
                $fields['Notify']];
            $elements = [$fields['Targets'], $fields['Delay'],
                ['type' => 'ExpansionPanel', 'caption' => 'Erweitert', 'expanded' => false, 'items' => $advanced]];
            if (!$choices) {
                array_pop($actions);
            }
        }
        $actions = UTSForm::actions($actions);
        return json_encode(['elements' => $elements, 'actions' => $actions, 'status' => [
            ['code' => 200, 'icon' => 'error', 'caption' => 'Geräteliste, MAC oder Port prüfen'],
            ['code' => 201, 'icon' => 'error', 'caption' => 'Abruf fehlgeschlagen – Meldungen prüfen']
        ]]);
    }

    public function Manual(): void
    {
        $this->SetBuffer('Choices','');
        $this->ReloadForm();
    }
}
