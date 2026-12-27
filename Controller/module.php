<?php

require_once __DIR__ . '/../libs/Bus.php';
require_once __DIR__ . '/../libs/Network.php';

class UTSController extends IPSModule
{
    use UTSNetwork;

    public function Create()
    {
        parent::Create();
        foreach (['Host' => '', 'User' => '', 'Password' => '', 'Site' => 'default'] as $name => $default) {
            $this->RegisterPropertyString($name, $default);
        }
        foreach (['Legacy', 'Write', 'Forwarding'] as $name) {
            $this->RegisterPropertyBoolean($name, false);
        }
        $this->RegisterPropertyInteger('Port', 443);
        $this->RegisterPropertyInteger('Timeout', 8);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetBuffer('Session', '');
        $this->SetBuffer('Sites', '');
        $this->SetStatus($this->configured() ? 102 : 200);
    }

    private function configured(): bool
    {
        $port = $this->ReadPropertyInteger('Port');
        return filter_var($this->ReadPropertyString('Host'), FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && $port > 0 && $port <= 65535
            && preg_match('/^[a-zA-Z0-9_-]+$/D', $this->ReadPropertyString('Site'))
            && $this->ReadPropertyString('User') !== '' && $this->ReadPropertyString('Password') !== '';
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__.'/form.json'), true);
        $options = json_decode($this->GetBuffer('Sites'), true);
        if ($options) {
            foreach ($form['elements'] as &$field) {
                if ($field['name'] === 'Site') {
                    $field['type'] = 'Select';
                    $field['options'] = $options;
                }
            }
        }
        return json_encode($form);
    }

    public function Sites(): string
    {
        $reply = json_decode($this->ForwardData(json_encode(['DataID' => UTSBus::REQUEST, 'op' => 'sites'])), true);
        if (isset($reply['error'])) {
            return $reply['error'];
        }
        $names = array_column($reply['data'], 'name');
        $options = [];
        foreach ($reply['data'] as $site) {
            if (isset($site['name'])) {
                $options[] = ['caption' => ($site['desc'] ?? 'Standort').' · '.$site['name'], 'value' => $site['name']];
            }
        }
        $this->SetBuffer('Sites', json_encode($options));
        $this->ReloadForm();
        return implode(', ', $names) . (in_array($this->ReadPropertyString('Site'), $names, true)
            ? ' – Standort gefunden' : ' – Standortkürzel prüfen');
    }

    public function ForwardData($JSONString)
    {
        if (!$this->configured()) {
            return json_encode(['error' => 'Controller konfigurieren']);
        }
        $lock = 'UTS.Controller.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 10000)) {
            return json_encode(['error' => 'Controller beschäftigt']);
        }
        try {
            $request = json_decode($JSONString, true);
            if (($request['DataID'] ?? '') !== UTSBus::REQUEST) {
                throw new DomainException('Unbekannte Schnittstelle');
            }
            $data = $this->route($request);
            $this->SetStatus(102);
            $this->SendDebug('UniFi', 'Anfrage erfolgreich', 0);
            return json_encode(['data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $e) {
            $message = $e instanceof UTSFailure ? $e->getMessage() : 'Ungültige Anfrage oder Antwort';
            if ($e instanceof UTSFailure) {
                $this->SetStatus(201);
            }
            $this->LogMessage($message, KL_WARNING);
            return json_encode(['error' => $message]);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }
}
