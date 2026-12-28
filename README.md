# UniFi Tool Suite für IP-Symcon

**Autor:** Matthias Vogel

**Version 1.0 · Build 12** — Ein zentraler Controller und sieben Funktionsinstanzen für UniFi Network. Die Kommunikation läuft lokal über HTTPS. Kein Home Assistant, kein Cloud-Dienst, keine zusätzlichen PHP-Pakete. Die erste Version wurde mit Testdaten geprüft. Die Abnahme mit echter Hardware und Symcon-Konsole steht aus.

[Funktionsvergleich und Schnittstellen](docs/Analyse.md) · [Symcon-Prüfung](docs/Symcon.md) · [Prüfprotokoll und Abnahme](docs/Tests.md) · [Änderungen](CHANGELOG.md)

**[Installation](#installation) · [Screenshots aller Module](#rundgang-durch-die-acht-module) · [WAN-Variablen](#internet-mit-wan-1-und-wan-2) · [PHP-Beispiele](#steuerung-und-skripte) · [Fehlerbehebung](#fehlerbehebung)**

Mit der UniFi Tool Suite kannst du in IP-Symcon beispielsweise die Anwesenheit über Smartphones erkennen, den zweiten Internetanschluss überwachen oder einen PoE-Verbraucher neu starten. Eine gemeinsame Controller-Instanz verwaltet die Anmeldung. Du legst nur die Funktionsinstanzen an, die du brauchst.

[![Vorschau der Anwesenheitserkennung mit zwei Beispielgeräten](docs/screenshots/Presence.png)](#2-anwesenheit-erkennen)

*Formularvorschau mit Beispieldaten. Der [Rundgang](#rundgang-durch-die-acht-module) zeigt alle acht Instanzen.*

## Installation

1. In der IP-Symcon-Verwaltungskonsole **Kerninstanzen → Modulverwaltung (Module Control)** öffnen. Als Git-Repository hinzufügen und den Zweig `main` wählen.

   `https://github.com/MCVnet/Symcon_Unifi-Tool-Suite.git`

2. Eine Instanz **UniFi Tool Suite – Controller** (UTS Controller) erstellen. Alternativ zuerst eine Funktionsinstanz anlegen und den automatisch verbundenen Splitter öffnen. Bei mehreren Controllern die Zuordnung der übergeordneten Instanz unbedingt prüfen.
3. DNS-Namen oder IPv4-Adresse ohne Protokoll und Pfad eintragen. Das HTTPS-Zertifikat muss zum Namen passen und auf dem Symcon-Host vertrauenswürdig sein. Lokales Network-Konto mit Leserechten und Passwort hinterlegen. Für UniFi OS zunächst Port 443 verwenden. Für einen klassischen Network-Server unter **Erweitert** die Option „Klassischen Network Server ohne UniFi OS verwenden“ wählen und dessen HTTPS-Port eintragen, häufig 8443.
4. Standortkürzel zunächst auf `default` belassen, speichern und **Verbinden** drücken. Das passende Kürzel aus der Liste wählen und speichern. Für einen zweiten Standort einen weiteren Controller anlegen. Zeitlimit pro HTTP-Anfrage 2–20 Sekunden, Standard 8. Eine Anmeldung und mehrere Abfragen können zusammen länger dauern.
5. Die gewünschte Funktionsinstanz hinzufügen. Einstellungen speichern, **Geräte laden** drücken und in der Liste eine Zeile mit Bezeichnung und MAC ergänzen. Alternativ **MAC manuell eingeben** wählen, etwa für einen gerade abwesenden Client. Schreibweise `02:00:00:00:00:01` (synthetisch). Vor einem Neuladen des Formulars Änderungen speichern.
6. Speichern und **Jetzt aktualisieren** drücken. Bei Anwesenheit den Gerätestatus prüfen, sonst „Letzte erfolgreiche Abfrage“ (`Updated`). Standardintervall 60 Sekunden (Anwesenheit 15 Sekunden), 0 für manuell, sonst 10–86400 Sekunden. Bei mehreren Instanzen und großen Netzen längere Intervalle wählen. Jede Instanz fragt separat ab, die Sitzung ist gemeinsam.

Zielplattform ist IP-Symcon ab 7.2 mit PHP 8 und cURL. Die Mindestversion ist eine Entwicklungsentscheidung. Es gibt noch keine bestätigte Kombination aus Symcon-, Network- und Firmware-Version und keine Store-Freigabe.

## Instanzen und Visualisierung

| Instanz | Präfix | Konfiguration und Ergebnis |
|---|---|---|
| UTS Controller | UTSC | Standort, Server, Konto, Zeitlimit und zwei unabhängige Schreibfreigaben. `UTSC_Sites` prüft den Standort. |
| UTS Presence | UTSP | Liste von MAC-Adressen. Jeweils `Present` mit Profil ~Presence. Abwesenheit ab erster erfolgreicher Fehlbeobachtung verzögern, Standard 30 s, 0 für sofort. Optional ist `Changed` bei einer Änderung für einen Abfragezyklus wahr. |
| UTS Internet | UTSI | System, WAN 1, WAN 2 und Speedtest einzeln aktivieren. Optional nur ausgewählte Idents aktualisieren, z. B. `wan_ip,WAN2_availability,www_status`. Gruppenschalter bleiben wirksam. |
| UTS Device | UTSD | Genau ein Infrastrukturgerät. Basis, CPU/Speicher, Lüfter/Temperatur, Leistung und WAN-Zähler nach Bedarf aktivieren. `Online` entspricht Gerätestatus 1. |
| UTS Client | UTSE | Genau ein Endgerät. `Online` und die Gruppen Netzwerk, Verbindung und Datenverkehr. |
| UTS Clients | UTSM | Dieselben Daten für mehrere Endgeräte in einer gemeinsamen Abfrage. LAN/WLAN wird aus den gelieferten Feldern ermittelt. |
| UTS Access | UTSA | Pro MAC ein Schalter `Allowed` mit ~Switch. Ein erlaubt den Zugang, Aus sperrt ihn. Nur bei `Known=true` wurde der Wert vom Controller bestätigt. |
| UTS PoE | UTSW | Switch-MAC und physische Portnummer. „1 bis Port“ erzeugt je Port von 1 bis einschließlich der Nummer einen Auslöser. Sonst gilt genau dieser Port. `Cycle` auf Ein startet den Stromzyklus und springt nach Annahme zurück. |

Geräte-Idents beginnen mit M und der kleingeschriebenen MAC ohne Doppelpunkte, bei PoE zusätzlich P und Portnummer, dann Unterstrich. Beispiel `M020000000001_Online`. Beim Entfernen eines Gerätes aus einer gültigen Liste löscht die Suite nur Variablen, die sie ab Build 7 selbst angelegt und anhand ihrer Objekt-ID erfasst hat. Ältere Variablen bleiben erhalten und können nach dem Entfernen des Gerätes veraltete Werte anzeigen. Vorher betroffene Ereignisse und Archivierung prüfen. Für eine Pause das Intervall auf 0 setzen.

Messwerte entstehen erst bei verfügbaren Daten. Fehlende, abgewählte und veraltete Detailwerte behalten ihren letzten Stand. Bei Wechsel zwischen LAN und WLAN können deshalb alte Funkwerte sichtbar bleiben. Immer `Updated`, Instanzstatus und `Online` bzw. `Known` mit auswerten. Ein nicht erreichbarer Controller ist keine Abwesenheitsmeldung. Nach einem Neustart kann die Abwesenheitsfrist neu beginnen. Private wechselnde WLAN-Adressen und schlafende Geräte können die Erkennung verfälschen.

## Rundgang durch die acht Module

Die folgenden **Screenshots zeigen eine lokale Formularvorschau mit erfundenen Beispieldaten**. Sie basieren auf den Konfigurationsformularen von Build 10. Die Darstellung in der IP-Symcon-Konsole kann je nach Version und Fenstergröße abweichen.

### 1. Controller einrichten

![Controller mit lokaler Anmeldung, Standort und eingeklappten Berechtigungen](docs/screenshots/Controller.png)

Der Controller stellt die Verbindung für alle untergeordneten Instanzen her. Für die Anwesenheit, die Messwerte und die Geräteüberwachung reichen Leserechte. Lass **Berechtigungen** für den ersten Test geschlossen und die Schreibfreigaben ausgeschaltet.

1. Ersetze die Beispieladresse durch den Namen oder die IPv4-Adresse deiner Konsole. Trage den Port separat unter **Erweitert** ein.
2. Speichere die lokalen Zugangsdaten und klicke auf **Verbinden**. Bei einem unbekannten Zertifikat folge der [Anleitung zum Fingerabdruck](#lokale-zertifikate-bei-curl-60).
3. Prüfe den zurückgemeldeten Standort. Ist ein anderer Standort ausgewählt, ändere die Auswahl und speichere sie. Prüfe danach erneut die Verbindung.

Bei mehreren Standorten lohnt es sich, die Controller-Instanzen nach dem Standort zu benennen. Kontrolliere vor allem bei Schreibaktionen, welcher Controller der jeweiligen Instanz zugeordnet ist.

### 2. Anwesenheit erkennen

[Formularvorschau der Anwesenheit in voller Größe](docs/screenshots/Presence.png)

Im Beispiel werden die Smartphones von Alex und Kim überwacht. Nach **Geräte laden** legst du pro Telefon eine Zeile an und wählst die MAC-Adresse aus. Als Bezeichnung genügt der Vorname. Die Variable übernimmt diesen Namen.

Zum Testen WLAN auf einem Telefon ausschalten und prüfen, wann der Client in UniFi verschwindet. Erst dann beginnt die Verzögerung. Beim Wiederverbinden genügt die nächste erfolgreiche Erkennung. Unter [Anwesenheit](#anwesenheit) findest du Hinweise zu Zeitverhalten und Diagnose.

### 3. Internetanschlüsse vergleichen

![Internetformular mit Systemdaten, WAN 1, WAN 2 und Speedtest](docs/screenshots/Internet.png)

Für einen Hauptanschluss mit Ausfallsicherung aktiviere **WAN 1** und **WAN 2**. Lass die Liste der Variablen-Idents beim ersten Abruf leer. So siehst du, welche Angaben dein Gateway tatsächlich liefert. Mit dem Filter `WAN1_isp_name,WAN2_isp_name,WAN1_status,WAN2_status` kannst du die Aktualisierung später auf Anbieter und Internetstatus beschränken.

Ein aktiver Link zum Modem kann auch bei einem Internetausfall bestehen. Prüfe deshalb den Internetstatus des Anschlusses und den Zeitpunkt der letzten Messung. Die [WAN-Tabelle](#internet-mit-wan-1-und-wan-2) ordnet die Variablen beiden Leitungen zu.

### 4. Gateway, Switch oder Access Point überwachen

![Netzwerkgerät mit auswählbaren Gruppen für Systemlast, Temperatur, Leistung und WAN](docs/screenshots/Device.png)

Lege pro Infrastrukturgerät eine Instanz an. **Basisdaten** ist ein guter Einstieg für Modell, Firmware und Laufzeit. Ergänze die Gruppen je nach Gerät.

| Gerät | Sinnvolle Auswahl | Beispiel für die Auswertung |
|---|---|---|
| Gateway | Basisdaten, CPU und Speicher, WAN-Zähler | Nehmen die Empfangsfehler am WAN-Port zu? |
| PoE-Switch | Basisdaten, Temperatur und Lüfter, Leistung | Wie viel Leistung beziehen die angeschlossenen Geräte insgesamt? |
| Access Point | Basisdaten, CPU und Speicher | Wie viele Clients sind verbunden? |

Bleibt eine Gruppe leer, prüfe zuerst, ob das Modell den jeweiligen Sensor besitzt und Network den Wert meldet.

### 5. Ein Endgerät untersuchen

![Einzelüberwachung eines Notebooks mit drei Messwertgruppen](docs/screenshots/Client.png)

Wähle genau einen Client, etwa ein Notebook. **Netzwerk** liefert unter anderem IP-Adresse und Hostname. **Verbindung** zeigt bei WLAN beispielsweise Access Point, Kanal und Signalstärke, bei LAN gegebenenfalls Switch und Port. **Datenverkehr** ergänzt Zähler für gesendete und empfangene Bytes und Pakete.

Für die Fehlersuche zuerst den Online-Status prüfen. Beim Wechsel auf LAN können zuletzt gemeldete WLAN-Werte erhalten bleiben. Die Byte-Zähler zeigen Datenmengen. Für eine Übertragungsrate brauchst du die Differenz zwischen zwei Messzeitpunkten.

### 6. Mehrere Endgeräte zusammenfassen

![Gemeinsame Clientliste für Notebook und Drucker](docs/screenshots/Clients.png)

Eine gemeinsame Instanz eignet sich für Geräte mit identischem Abfrageintervall und denselben Messwertgruppen. Notebook und Drucker erhalten eigene Variablen, die Clientliste wird pro Zyklus einmal abgefragt. Für reine Erreichbarkeit kannst du alle drei Detailgruppen deaktivieren. Wenn du eine verzögerte Abmeldung benötigst, verwende die Anwesenheitsinstanz.

### 7. Netzwerkzugang steuern

![Netzwerkzugang mit zwei getrennt steuerbaren Testgeräten](docs/screenshots/Access.png)

Wähle nur die Geräte aus, die über die Visualisierung steuerbar sein sollen. Aktiviere am zugehörigen Controller unter **Berechtigungen** die Freigabe für Gerätesperren und PoE. Diese Freigabe gilt gemeinsam für beide Funktionen.

| Zugang erlaubt | Sperrstatus bekannt | Bedeutung |
|---|---|---|
| Ein | Ja | Der Controller meldet das Gerät als freigegeben. |
| Aus | Ja | Der Controller meldet eine Sperre. |
| Ein oder Aus | Nein | Der letzte Schaltwert ist unbestätigt. Prüfe den Status in UniFi. |

Teste die Funktion mit einem separaten Endgerät. Halte einen unabhängigen Verwaltungszugang bereit, damit du die Sperre jederzeit zurücknehmen kannst.

### 8. PoE-Port neu starten

![PoE-Konfiguration für die einzelnen Ports 3 und 4 desselben Switches](docs/screenshots/PoE.png)

Verwende die MAC-Adresse des **Switches**. Im Beispiel werden nur Port 3 und Port 4 steuerbar. Dazu stehen zwei Zeilen mit derselben Switch-MAC und unterschiedlichen Portnummern in der Liste. Für alle Ports von 1 bis 4 genügt stattdessen eine Zeile mit Port 4 und aktiviertem **1 bis Port**.

Der Schalter **PoE neu starten** unterbricht kurz die Stromversorgung. Er springt nach Annahme des Befehls zurück. Prüfe anschließend am Gerät, ob es wieder erreichbar ist. Verwende den Test nur an einem unkritischen PoE-Verbraucher.

## Internet mit WAN 1 und WAN 2

In **UTS Internet** die gewünschten WAN-Anschlüsse und für Messwerte zusätzlich **Speedtest** aktivieren. Das Feld „Nur diese Variablen-Idents“ leer lassen oder die gewünschten Idents ergänzen. Speichern und **Jetzt aktualisieren** wählen.

| Wert | WAN 1 | WAN 2 |
|---|---|---|
| Anbieter | WAN1_isp_name | WAN2_isp_name |
| Organisation | WAN1_isp_organization | WAN2_isp_organization |
| Internetstatus | WAN1_status | WAN2_status |
| Physischer Link | WAN1_up | WAN2_up |
| Linkgeschwindigkeit (Mbit/s) | WAN1_speed | WAN2_speed |
| Speedtest Download | WAN1_xput_down | WAN2_xput_down |
| Speedtest Upload | WAN1_xput_up | WAN2_xput_up |
| Messzeitpunkt | WAN1_speedtest_lastrun | WAN2_speedtest_lastrun |

Die Linkgeschwindigkeit beschreibt die Verbindung zum Modem. Der tatsächliche Internetdurchsatz stammt aus dem letzten zuordenbaren Speedtest. Die Suite startet keine Tests. Bei fehlenden Angaben bleiben frühere Werte erhalten. Die allgemeinen Anbieter- und Speedtest-Variablen bleiben unabhängig davon bestehen. Für die neuen Daten braucht das lokale Konto Leserechte auf Gateway und gegebenenfalls Speedtest-Verlauf.

## Anwesenheit

Geräte auswählen, benennen und speichern. Pro Gerät entsteht eine Variable mit dem gewählten Namen und dem Zustand anwesend oder abwesend. Der Ident bleibt unverändert. Die Abwesenheitsverzögerung ist direkt einstellbar.

Unter **Erweitert** befinden sich Abfrageintervall, Altersprüfung und optionale Diagnosevariablen. Vorhandene Diagnosevariablen bleiben für bestehende Ereignisse erhalten und werden bei deaktivierter Diagnose ausgeblendet. In der Verwaltung können ausgeblendete Objekte weiterhin sichtbar sein.

### Optionale Diagnose

Bei vorhandenen Instanzen bleiben gespeicherte Intervalle erhalten. Neue Instanzen verwenden 15 Sekunden Intervall und 30 Sekunden Verzögerung. Ab dem Verschwinden aus der aktiven Clientliste dauert die Abmeldung damit normalerweise 30–45 Sekunden. UniFi kann getrennte Geräte noch länger führen. Die Rückkehr wird bei der nächsten erfolgreichen Erkennung gemeldet.

- Für eigene Ereignisse die jeweilige Gerätevariable bei Änderung auswerten. **Anwesenheit geändert** kann bei direkt aufeinanderfolgenden Wechseln wahr bleiben. **Anzahl der Anwesenheitswechsel** (ChangeCount) zählt jeden beobachteten Übergang einschließlich der ersten Erkennung eines anwesenden Geräts.
- **Erkennung** zeigt den Grund und die Restwartezeit zum Abfragezeitpunkt. **Letzter Wechsel** und **Letzter Controller-Kontakt** erscheinen bei verfügbaren Daten.
- Wenn ein getrennter Client weiter als verbunden gilt und der letzte Kontakt veraltet, kann **Veraltete Clients nach Sekunden ignorieren** z. B. auf 180 gesetzt werden. Erst prüfen, wie häufig der Controller last_seen bei verbundenen Geräten aktualisiert. Standard 0 deaktiviert die Altersprüfung. Fehlende Zeitstempel allein bewirken keine Abmeldung.
- Bleibt **Letzte erfolgreiche Abfrage** stehen, Intervall, Controller und Instanzmeldungen prüfen. Bei Verbindungsfehlern bleiben die letzten Zustände erhalten.

## Steuerung und Skripte

Unter **Berechtigungen** sind beide Schreibfreigaben anfangs aus. Für Sperren und PoE die erste, für Portweiterleitungen die zweite Freigabe am Controller einschalten. Das lokale Konto benötigt zusätzlich Änderungsrechte für die jeweilige Funktion im gewählten Standort. Die Rollen hängen von der installierten Network-Version ab. Möglichst geringe Rechte vergeben und den Zugriff auf Instanzen, Skripte, Backups und Visualisierungen beschränken. Das Passwortfeld maskiert die Eingabe. Ein Administrator mit Konfigurationszugriff kann die Property auslesen. Sitzungscookies und CSRF-Werte bleiben im Instanzpuffer. Die Suite schreibt keine Anmeldedaten oder Rohantworten ins Log.

Nur für bewusst ausgewählte Testgeräte verwenden. Eine Sperre kann den eigenen Verwaltungszugang unterbrechen. Ein PoE-Zyklus schaltet die Versorgung kurz aus. Keine Uplinks, kritischen Geräte oder produktiven Ports zum Testen verwenden. Eine aktivierte Weiterleitung kann einen Dienst aus dem Internet erreichbar machen.

```php
// Beispiel-IDs durch lokale Instanz-IDs ersetzen.
$ok = UTSP_Refresh(12345);
$present = GetValue(IPS_GetObjectIDByIdent('M020000000001_Present', 12345));
$rules = UTSI_GetPortForwardRules(23456); // _id, name, enabled, soweit geliefert

// Beispiele mit Nebenwirkungen einzeln und bewusst ausführen.
// UTSA_Block(34567, '02:00:00:00:00:01');
// UTSA_Unblock(34567, '02:00:00:00:00:01');
// UTSW_Cycle(45678, '02:00:00:00:00:02', 3);
// UTSI_PortForwardRule(23456, 'ID_AUS_DER_REGELLISTE', false);
// RequestAction(56789, true); // Variablen-ID des gewünschten Schalters
```

Alle Funktionsinstanzen bieten `<Präfix>_Refresh(InstanzID)` mit booleschem Ergebnis. Steuerfunktionen melden bei Annahme true, bei Fehlern können sie eine Ausnahme auslösen. In Automationen mit try/catch abfangen. Ein angenommener Befehl bestätigt noch keine physische Wirkung. Für die Visualisierung die Aktionsvariable direkt verwenden. Ein einfaches SetValue löst keinen Befehl aus.

## Lokale Zertifikate bei cURL 60

Wenn möglich einen passenden DNS-Namen und eine vertrauenswürdige Zertifikatskette verwenden. Alternativ lässt sich der öffentliche Schlüssel des Controllers fest hinterlegen.

1. Einstellungen speichern und **Verbinden** wählen. Bei cURL 60 ohne hinterlegten Pin erscheint der Fingerabdruck automatisch.
2. Fingerabdruck unabhängig mit einer vertrauenswürdigen Kopie vergleichen. Nur bei Übereinstimmung **Fingerabdruck stimmt überein – verbinden** wählen. Damit wird der Pin direkt gespeichert und die Verbindung erneut geprüft. Bei Unsicherheit abbrechen.

Der [cURL-Schlüsselabgleich](https://curl.se/libcurl/c/CURLOPT_PINNEDPUBLICKEY.html) ersetzt bei gesetztem Pin die Prüfung von Zertifikatskette, Gültigkeitszeitraum und Hostnamen. Ein anderer Schlüssel wird abgewiesen. Bei Schlüsselwechsel erneut unabhängig prüfen. Ein leeres Feld stellt die normale TLS-Prüfung wieder her.

## Fehlerbehebung

- **Clientliste** — Bei HTTP 500 oder einer unbrauchbaren HTTP-200-Antwort folgt ein zweiter Leseversuch. Bleibt der Fehler bestehen, behält die Anwesenheit ihren letzten Stand. Prüfe den Instanzstatus und die Controller-Meldung. Bei wiederholten Serverfehlern vergleiche die Uhrzeiten mit dem Ereignisprotokoll von UniFi Network. Eine erfolgreiche leere Liste bleibt eine gültige Beobachtung.

- **200** — Konfiguration, eindeutige MAC-Adressen, Anzahl der Geräte oder Portnummern prüfen.
- **201** — Meldungen der Instanz und des Controllers prüfen. Bei cURL 60 Zertifikatskette und DNS-Namen, bei 28 Erreichbarkeit und Zeitlimit prüfen. Standardmäßig sind Zertifikatskette und Name erforderlich.
- **Anmeldung scheitert** — lokales Konto, Controller-Modus und Port prüfen. Interaktive Anmeldung und MFA-Dialoge werden nicht unterstützt. Bei HTTP 401 erfolgt einmalig eine neue Anmeldung. Bei Verbindungsfehlern erfolgt der nächste Versuch im folgenden Abfragezyklus. Schreibbefehle nach einem Timeout zuerst am Controller prüfen.
- **403 oder fehlende Werte** — Standortrechte, Gerätefähigkeiten, Network-Version und Firmware prüfen. Eine leere aktive Clientliste gilt als gültige Momentaufnahme. Fehlende WAN-Statistiken sind kein Nachweis eines Ausfalls.
- **Keine PoE-Wirkung** — angezeigte Portinformationen mit dem Switch abgleichen. Nur tatsächlich PoE-fähige Ports verwenden. Ohne Porttabelle ist ausschließlich manuelle Zuordnung möglich.
