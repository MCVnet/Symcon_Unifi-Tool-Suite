# Prüfprotokoll für 0.1 Build 10

## Lokal bestanden

- PHP 8.3.31 CLI auf macOS arm64. Syntax aller PHP-Dateien und JSON-Dekodierung geprüft.
- 56 synthetische Prüfungen mit `php tests/run.php`. Enthalten sind Eigenschaftsbindungen der Formulare, eindeutige IDs, Geräteauswahl, Anwesenheit mit Ausfall und Verzögerung, LAN, WLAN, mehrere Clients, große Zähler, CPU und WAN, Standortfilter, bestätigter Sperrstatus, Schreibschutz, Befehlsdaten, PoE-Bereich, Regeländerung, HTTP 401 mit Neuanmeldung und HTTP 403. Zusätzlich geprüft wurden zwei Anbieter, unterschiedliche Link- und Internetzustände, die Reihenfolge der Messungen, ein fehlender Verlauf und nicht zuordenbare Tests. Keine Verbindung zu einem UniFi-Gerät.
- `python3 tests/https.py` mit PHP/cURL und OpenSSL. Lokaler HTTPS-Testserver auf Loopback, temporäres Zertifikat, Negativtest mit nicht vertrauenswürdigem Zertifikat, erfolgreicher Login mit Test-CA, Cookie, CSRF-Header und simulierter Portbefehl. Keine Zertifikate im Projekt.
- [SymconStubs](https://github.com/symcon/SymconStubs) Stand be1e942. `php tests/symcon.php /Pfad/zu/SymconStubs` lädt die Bibliothek, erzeugt acht Instanzen, wendet Einstellungen an, prüft Elternverbindungen und dekodiert die Formulare. Die Methoden validateLibrary und validateModule aus Validator.php wurden mit PHPUnit-Assertions direkt ausgeführt. Alternativ mit kompletter PHPUnit-Installation und gesetzter Umgebungsvariable SYMCON_STUBS die Datei tests/ValidationTest.php ausführen.
- Prüfung im Hinblick auf den Store anhand der [Symcon-Entwicklerdokumentation](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/) und des Validators. Eigene GUIDs, Präfixe und Metadaten, zentrale Splitter-Verbindung, keine Kategorien unter Instanzen, Instanzprotokollierung über LogMessage und SendDebug, keine globalen Log-Aufrufe. Die statische Prüfung ersetzt weder die Freigabe noch eine vollständige Store-Prüfung. Keine Einreichung erfolgt.

## Abnahme vor produktiver Nutzung

1. Symcon-Version, Betriebssystem, Network-Version, Controller-Modus und Gerätemodelle lokal notieren. Nur Leserechte verwenden. Installation, Formularfelder, Standortwechsel, richtige Splitter-Zuordnung und Wiederanmeldung nach Neustart kontrollieren.
2. Je einen Testclient per LAN und WLAN auswählen. Anwesenheit, Verzögerung und Änderungssignal beim Trennen und Wiederverbinden prüfen. Bei unterbrochener Controller-Verbindung müssen alte Werte erhalten bleiben. Nach Wiederkehr müssen Zeitstempel und Status wieder aktuell werden.
3. AP, Switch und Gateway vergleichen. CPU, Temperatur, Portnummern, Durchsatz, WAN-Reihenfolge, Zeiteinheiten und Verfügbarkeit mit der Network-Oberfläche abgleichen. Auch den Fall ohne WAN 2 und ohne Speedtest prüfen.
4. Eine separate Test-MAC mit unabhängigem Verwaltungszugang sperren und wieder freigeben. Status am Controller und Known vergleichen. Schreibrechte danach zurücknehmen.
5. Nur an einem freigegebenen Testport mit unkritischem Verbraucher den PoE-Zyklus und die Wiederkehr der Versorgung prüfen. Keine produktive Netzverbindung unterbrechen.
6. Portweiterleitungen zuerst nur lesen. Für den Schreibtest ausschließlich eine eigens isolierte Testregel verwenden, deren Aktivierung keinen Produktivdienst öffnet. Rückstellung kontrollieren und Freigabe deaktivieren.
7. Darstellung, Aktionsrechte, Archivverhalten, Wiederanlauf, Last bei vielen Geräten und Dauerbetrieb in der echten Symcon-Umgebung prüfen. Vor Weitergabe von Diagnosen Namen, MACs, Adressen, Cookies und Zugangsdaten entfernen.
