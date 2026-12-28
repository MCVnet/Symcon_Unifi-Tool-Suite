<?php

require_once __DIR__ . '/../libs/Bus.php';
require_once __DIR__ . '/../libs/Form.php';
require_once __DIR__ . '/../libs/Network.php';

class UTSController extends IPSModule
{
    use UTSNetwork;

    public function Create()
    {
        parent::Create();
        foreach (['Host' => '', 'KeyPin' => '', 'User' => '', 'Password' => '', 'Site' => 'default'] as $name => $default) {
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
        $this->SetBuffer('Candidate', '');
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
        foreach ($form['elements'] as &$field) {
            if ($options && ($field['name'] ?? '') === 'Site') {
                $field['caption'] = 'Standort';
                $field['type'] = 'Select';
                $field['options'] = $options;
            }
            if (in_array('Write', array_column($field['items'] ?? [], 'name'), true)) {
                $field['expanded'] = $this->ReadPropertyBoolean('Write') || $this->ReadPropertyBoolean('Forwarding');
            }
        }
        unset($field);
        $candidate = json_decode($this->GetBuffer('Candidate'), true);
        if ($candidate) {
            $form['actions'][] = ['type' => 'Label', 'caption' => 'Vergleiche diesen Fingerabdruck mit dem Zertifikat deines Controllers. Bestätige nur, wenn beide übereinstimmen.'];
            foreach (explode("\n", $candidate['display']) as $line) {
                $form['actions'][] = ['type' => 'Label', 'caption' => $line];
            }
            $form['actions'][] = [
                'type' => 'Button', 'caption' => 'Fingerabdruck stimmt überein – verbinden',
                'onClick' => '$pin = UTSC_CheckedPin($id, "'.$candidate['fingerprint'].'"); '
                    .'if ($pin !== "") { IPS_SetProperty($id, "KeyPin", $pin); IPS_ApplyChanges($id); echo UTSC_Sites($id); } '
                    .'else { echo "Zertifikat erneut prüfen."; }'
            ];
        }
        $form['actions'] = UTSForm::actions($form['actions']);
        return json_encode($form);
    }

    public function CheckedPin(string $fingerprint): string
    {
        $candidate = json_decode($this->GetBuffer('Candidate'), true);
        return $candidate && $candidate['fingerprint'] === $fingerprint ? $candidate['pin'] : '';
    }

    public function FillPin(string $fingerprint): string
    {
        $candidate = json_decode($this->GetBuffer('Candidate'), true);
        if (!$candidate || $candidate['fingerprint'] !== $fingerprint) {
            return 'Zertifikat erneut abrufen und prüfen.';
        }
        $this->UpdateFormField('KeyPin', 'value', $candidate['pin']);
        return 'Schlüssel-Pin im Formular prüfen und Änderungen speichern.';
    }

    public function Certificate(): string
    {
        $this->SetBuffer('Candidate', '');
        if (!$this->configured()) {
            return 'Bitte Controller-Einstellungen zuerst speichern.';
        }
        // TLS handshake only. No HTTP request, login or session cookie is sent.
        try {
            $context = stream_context_create(['ssl' => [
                'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false
            ]]);
            $address = 'tls://'.$this->ReadPropertyString('Host').':'.$this->ReadPropertyInteger('Port');
            $socket = @stream_socket_client($address, $errno, $error, 5, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                return 'TLS-Verbindung fehlgeschlagen. Adresse und Port prüfen.';
            }
            $cert = stream_context_get_options($socket)['ssl']['peer_certificate'];
            fclose($socket);
            $fingerprint = openssl_x509_fingerprint($cert, 'sha256');
            $pem = openssl_pkey_get_details(openssl_pkey_get_public($cert))['key'];
            $der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem), true);
            if (!$der || !$fingerprint) {
                return 'Zertifikat konnte nicht gelesen werden.';
            }
            $pin = 'sha256//'.base64_encode(hash('sha256', $der, true));
            $display = implode("\n", array_map(static function ($part) {
                return strtoupper(implode(':', str_split($part, 2)));
            }, str_split($fingerprint, 16)));
            $this->SetBuffer('Candidate', json_encode(compact('pin', 'fingerprint', 'display')));
            $this->ReloadForm();
            return "SHA-256 des Zertifikats:\n".$display
                ."\nNur bei unabhängig bestätigtem Fingerabdruck den Pin im Formular übernehmen.\n"
                .implode("\n", str_split($pin, 20));
        } catch (Throwable $e) {
            return 'Zertifikatsabruf nicht verfügbar. OpenSSL auf dem Symcon-Host prüfen.';
        }
    }

    public function Sites(): string
    {
        $reply = json_decode($this->ForwardData(json_encode(['DataID' => UTSBus::REQUEST, 'op' => 'sites'])), true);
        if (isset($reply['error'])) {
            if (str_starts_with($reply['error'], 'cURL 60') && $this->ReadPropertyString('KeyPin') === '') {
                $info = $this->Certificate();
                return $this->GetBuffer('Candidate') !== ''
                    ? 'Bitte den Fingerabdruck im Formular unabhängig prüfen und bestätigen.' : $info;
            }
            return $reply['error'];
        }
        $this->SetBuffer('Candidate', '');
        $options = [];
        foreach ($reply['data'] as $site) {
            if (isset($site['name'])) {
                $options[] = ['caption' => ($site['desc'] ?? 'Standort').' · '.$site['name'], 'value' => $site['name']];
            }
        }
        $this->SetBuffer('Sites', json_encode($options));
        $this->ReloadForm();
        if (!$options) {
            return 'Angemeldet, aber kein Standort sichtbar. Prüfe die Standortrechte des UniFi-Kontos.';
        }
        foreach ($options as $option) {
            if ($option['value'] === $this->ReadPropertyString('Site')) {
                return 'Verbunden mit '.$option['caption'].'.';
            }
        }
        return 'Verbindung hergestellt. Wähle jetzt deinen Standort aus und speichere die Auswahl.';
    }

    public function ForwardData($JSONString)
    {
        if (!$this->configured()) {
            return json_encode(['error' => 'Bitte Controller-Adresse, Benutzername, Passwort und Standort prüfen und speichern.']);
        }
        $lock = 'UTS.Controller.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 10000)) {
            return json_encode(['error' => 'Der Controller ist beschäftigt. Versuche es gleich noch einmal.']);
        }
        try {
            $request = json_decode($JSONString, true);
            if (($request['DataID'] ?? '') !== UTSBus::REQUEST) {
                throw new DomainException('Unbekannte Schnittstelle');
            }
            $data = $this->route($request);
            $this->SetBuffer('LastError', '');
            $this->SetStatus(102);
            $this->SendDebug('UniFi', 'Anfrage erfolgreich', 0);
            return json_encode(['data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $e) {
            $message = $e instanceof UTSFailure ? $e->getMessage() : 'Ungültige Anfrage oder Antwort';
            if ($e instanceof UTSFailure) {
                $this->SetStatus(201);
            }
            if ($this->GetBuffer('LastError') !== $message) {
                $this->LogMessage($message, KL_WARNING);
                $this->SetBuffer('LastError', $message);
            }
            return json_encode(['error' => $message, 'logged' => true]);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }
}
