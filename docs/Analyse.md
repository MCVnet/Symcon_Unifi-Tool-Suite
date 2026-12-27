# Funktionsvergleich und technische Entscheidungen

Untersucht wurde [elueckel/Unifi-Toolbox, Stand f27f27a](https://github.com/elueckel/Unifi-Toolbox/tree/f27f27a563b46655e186c1feb95556ffce703c16), Bibliothek 1.6. Zwischen main und beta bestand beim Abruf kein Dateiunterschied. Gegenstand waren die sieben Modulverzeichnisse mit PHP, Formularen, Metadaten, Sprachdateien und Dokumentation, die gemeinsame Bibliothek, Tests, Submodule und Workflow-Konfiguration. Maßgeblich für den Vergleich ist der aktive Code. Auskommentierte Werte gelten nicht als garantiert.

## Rechte und Abhängigkeiten

Im geprüften Stand wurde keine ausdrückliche Lizenz zur Weiterverwendung gefunden. Auch für die eingebundenen Teststände von SymconStubs und UnifiControllerStub wurde keine eindeutige Freigabe zur Übernahme festgestellt. Siehe [GitHub zum Fehlen einer Lizenz](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/licensing-a-repository). Quelltext, Tests, Texte und Bilder der Toolbox wurden nicht übernommen. Die Suite hat eigene IDs, Formulare, Tests und Implementierungen. Sie nutzt PHP, cURL und die Symcon-Laufzeit. Externe Entwicklungswerkzeuge und Teststubs werden nicht mitgeliefert. Dieses öffentliche Projekt erteilt derzeit keine gesonderte Open-Source-Lizenz. Für eine weitergehende Lizenzvergabe ist eine Entscheidung des Rechteinhabers erforderlich.

## Zuordnung

Gemeinsame Eigenschaften der Referenz sind Server, Port, lokaler Benutzer, Passwort und Standort sowie je nach Modul Controller-Typ und Timer. Die Standortprüfung ist zentralisiert. Die Suite bietet gezielte Funktionen statt eines freien API-Pfads. Vorhandene Skripte und Variablen müssen auf die neuen IDs und Präfixe umgestellt werden.

| Referenz und Schnittstelle | Umsetzung und Datenpunkte | Voraussetzungen und Unterschiede |
|---|---|---|
| Presence Manager, CheckPresence | Presence, Liste Name/MAC, je Gerät anwesend, gemeinsames optionales Änderungssignal | Aktive Clients am Standort. Zusätzliche Abwesenheitsfrist. Eine leere erfolgreiche Liste zählt mit. |
| Internet Controller, GetInternetData | Internet, Network-Version und Vorversion, Update verfügbar/geladen, Laufzeit, Gerätetyp, UDM- und Gateway-Version, Anbieter und Organisation, aktive IP, WAN 1/2 IP, Verfügbarkeit, mittlere Latenz, Zeitraum, letzter Speedtest, Up-/Download, WAN-/WWW-Status | Gateway und vorhandene Messungen erforderlich. IP-Reihenfolge aus ip_addrs ist bei Multi-WAN zu prüfen. Filter über Gruppen und Idents. Keine Auslösung eines Speedtests. |
| Internet Controller, GetPortForwardRules / PortForwardRule | Internet, Regeln lesen und vorhandene ID ein-/ausschalten | Nur ID, Name und Aktivstatus werden zurückgegeben. Keine Rohdatenausgabe. PUT mit enabled muss von der Firmware unterstützt werden. |
| Device Monitor, DeviceMonitor | Device, Modell, Firmware, Name, IP, Status, letzter Kontakt, Laufzeit, Clientzahl, Qualität, CPU/RAM, Leistung, Lüfter, Temperatur, WAN 1/2 IP, Link, TX/RX-Bytes, Pakete, Fehler | Gateway, Switch, AP und weitere adoptierte Geräte je nach Feldern. Automatische Feldauswahl statt festem Typ. |
| Endpoint Monitor, EndpointMonitor | Client, verbunden, IP, Hostname, Name, Qualität, letzter Kontakt, Laufzeit, AP-MAC, Kanal, Funkband, SSID, RSSI, Rauschen, Signal, TX/RX-Bytes und Pakete | Aktive LAN-/WLAN-Clients, zusätzlich Switch-MAC und Port soweit gemeldet. |
| Multi Endpoint Monitor, EndpointMonitor | Clients, gleiche Daten je benannter MAC, letzter Uplink | Verbindungsart automatisch. Gemeinsame Liste statt Einzelanfragen. |
| Endpoint Blocker, block / unblock | Access, Zugangsschalter und Skriptfunktionen, zusätzlicher Bestätigungsindikator | Lokale Clientverwaltung mit Schreibrecht. Fehlendes blocked bleibt unbekannt. MAC-Sperre ist keine allgemeine Firewall-Regel. |
| PoE Control, RequestAction | PoE, pro Switch einzelne Ports oder Bereich ab 1, Neustart, zusätzlich Link, Modus, Aktivität und Leistung | PoE-fähiger Switch, passende Portindizes, Gerätemanagement-Rechte. Dauerhaftes Ein-/Ausschalten war keine aktive Referenzfunktion. |

Laufzeiten werden in Sekunden, Zeitpunkte als Unix-Zeit mit Symcon-Profil und Datenmengen als Byte ausgegeben. Die Referenz verwendet teilweise Stunden, Startzeitpunkte oder MB. Die Variablen werden direkt an den Instanzen angelegt. Gemeinsame Profile sind ~Presence, ~Switch, ~UnixTimestamp und ~Intensity.100.

**Internet-Idents** — version, previous_version, update_available, update_downloaded, uptime, ubnt_device_type, udm_version, gw_version, wan_ip, isp_name, isp_organization, xput_up, xput_down, speedtest_lastrun. Präfixe WAN1_ und WAN2_ mit ip, availability, latency_average, time_period, isp_name, isp_organization, status, up, speed, xput_up, xput_down und speedtest_lastrun. Präfixe wan_ und www_ mit status, latency und drops. Angaben zu Einheiten und Zeitstempeln sind am realen Controller zu vergleichen.

## Lokale Schnittstellen

[Ubiquiti erläutert die lokalen Application APIs](https://help.ui.com/hc/en-us/articles/30076656117655-Getting-Started-with-the-Official-UniFi-API). Die installierte Network-Anwendung zeigt die für ihre Version geltende Integrationsdokumentation. Die [offizielle Port-Aktion](https://developer.ui.com/network/v10.6.102/executeportaction) beschreibt POWER_CYCLE mit Geräte-ID, Portindex und API-Key. Die offizielle Integrations-API ist ein eigener Vertrag. Für alle benötigten Legacy-Felder, Sperren und Portweiterleitungen wurde keine durchgängige Gleichwertigkeit belegt.

Diese Version nutzt ausschließlich die **inoffizielle lokale Network-Webschnittstelle**. Kein API-Key-Modus, kein Site-Manager-Proxy. UniFi OS verwendet POST /api/auth/login und das Präfix /proxy/network, klassische Server POST /api/login ohne Präfix. Sitzung über Cookies, CSRF aus Antwortheader oder TOKEN-Cookie. Standorte über /api/self/sites. Unter /api/s/{Standort}/ werden folgende Pfade verwendet.

| Pfad | Zweck |
|---|---|
| stat/sta, stat/alluser | Aktive Clients, bekannte Clients einschließlich Sperrstatus |
| stat/device | Infrastruktur, Porttabelle und WAN-Daten des Gateways |
| stat/sysinfo, stat/health | System und Internet, bei leerer Health-Antwort oder HTTP 404 zusätzlich /api/stat/sites nach Standortkürzel |
| cmd/stamgr, cmd/devmgr | POST block-sta, unblock-sta und power-cycle |
| rest/portforward | GET Liste und PUT auf vorhandene Regel-ID |

Die Referenz nennt unter anderem Cloud Key der ersten und zweiten Generation sowie Dream Machine. Dies sind Hinweise für die Auswahl des Anmeldemodus. Die Suite hat diese Geräte bisher nicht im Labor geprüft. Bei Updates können sich interne Pfade, Rechte und Feldnamen ändern.

### Anschlussbezogene Auswertung ab Build 10

Bei einem eindeutig erkannten Gateway werden wan1 und wan2 sowie geo_info, active_geo_info, last_geo_info und last_wan_status ausgewertet. Für IP-Adressen hat die Schnittstelle Vorrang vor ip_addrs. Die Zuordnung WAN bzw. WAN1 und WAN2 wird getrennt behandelt. Bei UniFi OS liest die Suite zusätzlich GET /proxy/network/v2/api/site/{Standort}/speedtest, wenn Speedtest aktiv ist. Pro Anschluss zählt die jüngste vollständige Messung. Ohne Verlauf kann ein über source_interface zuordenbarer Gateway-Test genutzt werden. Die Datenformate wurden mit [öffentlichen Beispielen der Network-Schnittstelle](https://github.com/holdestmade/Unifi-WAN/tree/main/tests_ha) abgeglichen. Der Zugriff per lokaler Sitzung und die Feldbelegung müssen am eigenen Gateway geprüft werden.
