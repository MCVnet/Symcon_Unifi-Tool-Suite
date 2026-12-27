# Prüfung für IP-Symcon · Build 7

Stand 28.12.2026. Geprüft wurde die gesamte Bibliothek mit einem Splitter und sieben Geräteinstanzen. Keine Store-Einreichung oder Freigabe. Die Prüfung deckt die öffentlich zugänglichen SDK-Vorgaben und die unten beschriebenen lokalen Tests ab.

| Bereich | Ergebnis |
|---|---|
| Bibliothek und Module | Die Methoden validateLibrary und validateModule aus dem [Symcon-Validator](https://github.com/symcon/SymconStubs/blob/be1e942/Validator.php) liefen für die Bibliothek und alle acht Module erfolgreich. |
| Datenwege | Eigene Prüfung mit `php tests/structure.php` für eindeutige IDs und Präfixe, Modultypen und übereinstimmende Schnittstellen in beiden Richtungen. Die Symcon-Stubs verbinden alle sieben Geräteinstanzen mit dem Splitter. |
| Objektbaum | Keine Kategorieerzeugung im Modulcode. Für neue Gerätevariablen werden Ident und Objekt-ID zusammen erfasst. Der Test beim Wechsel des Geräts prüft, dass eine selbst erstellte Variable mit gleichem Gerätepräfix erhalten bleibt. Ältere Bestände werden nicht rückwirkend als Eigentum der Suite eingestuft. |
| Variablen und Aktionen | [MaintainVariable](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/module/maintainvariable/) wird für dynamische Werte bei der Anlage aufgerufen. Bestehende Werte werden direkt aktualisiert. Aktionsschalter akzeptieren nur boolesche Werte oder 0 und 1. Neue Gerätebezeichnungen können bei schon vorhandenen Detailvariablen eine manuelle Umbenennung erfordern. |
| Protokollierung | [LogMessage](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/module/logmessage/) und SendDebug ohne beabsichtigte Ausgabe von Zugangsdaten. Aufeinanderfolgende identische Fehler werden je Instanz einmal protokolliert. Nach erfolgreicher Abfrage wird ein neuer Fehler wieder gemeldet. |
| Datenumfang | Bei laufenden Geräteabfragen filtert der Splitter nach den angeforderten MAC-Adressen. Für Anwesenheit werden nur MAC, Online-Status und letzter Kontakt weitergegeben. Der Controller liefert weiterhin die vollständige Liste an den Splitter. Die Geräteauswahl benötigt ebenfalls die Liste. |
| Konfiguration | JSON und Eigenschaftsbindungen getestet. Darstellung, Bedienung und tatsächliche Berechtigungen müssen in einer echten Konsole geprüft werden. Die Suite ist deutschsprachig. |

## Offene Prüfung

Die kontogebundene Prüfung über den [Symcon-MCP-Server](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/ki-agenten/mcp-server/) war nicht verfügbar. Vor einer Einreichung die aktuellen Store-Richtlinien einschließlich der Anforderungen an Beschreibung, Sprachen, Rechte und Veröffentlichungsdaten im Entwicklerkonto abgleichen. Eine Lizenzentscheidung für die Suite steht noch aus.

Die [Live-Abnahme](Tests.md) umfasst insbesondere den Wechsel von Build 6 auf 7 mit bestehenden Variablen und Ereignissen, erneute Anmeldung, Änderungen am Standort und Betrieb mit realen Geräten. Last und Zeitverhalten wurden nicht auf einem produktiven Symcon-System gemessen.
