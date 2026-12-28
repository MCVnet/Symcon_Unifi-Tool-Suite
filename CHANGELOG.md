# Änderungen

## 1.0 – Build 12

Clientliste bei HTTP 500, 502, 503, 504 oder fehlerhafter HTTP-200-Antwort einmal nach 350 ms erneut abrufen. Ungültige Antworten lösen keine Abwesenheit aus. Der Controller meldet die Fehlerart ohne doppelte Warnung in der Funktionsinstanz. Keine zusätzliche Wiederholung von Steuerbefehlen.

## 1.0 – Build 11 · 28.12.2026

Erstes reguläres GitHub-Release (v1.0.0). Enthält alle Funktionen bis Build 10 und die bebilderte Anleitung für acht Instanzen. Gegenüber Build 10 bleiben Modul-IDs, Einstellungen und Funktionscode unverändert. Die vollständige Abnahme mit echter Hardware und die Store-Prüfung stehen aus.

## 0.1 – Build 10

UTS Internet zeigt Anbieter, Organisation, Internetstatus, Link und die letzte zuordenbare Geschwindigkeitsmessung getrennt für WAN 1 und WAN 2. Bestehende allgemeine Variablen bleiben erhalten.

## 0.1 – Build 9

Der Link zur GitHub-Dokumentation steht neben den Aktionsbuttons. Der Autor steht in einer eigenen Zeile darunter.

## 0.1 – Build 8

Alle acht Instanzformulare zeigen den Autor und einen Button mit Buchsymbol zur GitHub-Dokumentation.

## 0.1 – Build 7

Weniger Daten zwischen Instanzen und weniger wiederholte Logeinträge. Schutz fremder Variablen beim Gerätewechsel, strengere Prüfung der Schaltwerte und zusätzliche Strukturtests. Hinweise zur Migration im Symcon-Prüfbericht.

## 0.1 – Build 6

Einfacheres Controller-Formular mit separaten Berechtigungen, erweiterten Einstellungen und konkreten Hinweisen bei Verbindungsproblemen.

## 0.1 – Build 5

Anwesenheit mit einer Statusvariable pro Gerät. Diagnose und zusätzliche Einstellungen unter Erweitert. Bestehende Diagnosevariablen werden ausgeblendet und weiter aktualisiert.

## 0.1 – Build 4

Automatischer Zertifikatsabruf bei cURL 60 mit expliziter Bestätigung. Schnellere Anwesenheitsabfrage, Wechselzähler, Statusgrund und optionale Altersprüfung. Laufende Abwesenheitsfristen bleiben bei erneutem Anwenden erhalten.

## 0.1 – Build 3

Fingerabdruck in vier kurzen Zeilen und geprüften Schlüssel-Pin per Schaltfläche ins Formular übernehmen.

## 0.1 – Build 2

Zertifikatsanzeige ohne Anmeldung und optionaler Schlüssel-Pin für lokale Controller. HTTPS-Test mit passendem und falschem Schlüssel.

## 0.1 – Build 1 (27.12.2026)

Erste öffentliche Testversion. Zentraler lokaler Controller, Anwesenheit, Internet mit zwei WAN-Verbindungen und Portweiterleitungen, Infrastruktur, Einzel- und Mehrfachüberwachung, Zugangsschalter und PoE-Neustart. Deutsche Konfiguration, optionale Schreibfreigaben, synthetische Tests und Abnahmecheckliste.
