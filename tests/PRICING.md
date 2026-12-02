# Paketpreisstaffeln

Die Komponenteneinstellungen enthalten unter Preiseinstellungen die Auswahl
`Tagesabhängige Preise` / `Staffelpreise nach Anzahl der Paketgäste`.
Standard und Rückfall für bestehende Installationen ist die Tagespreisberechnung.
Die Auswahl betrifft ausschließlich `visitorsPackage`, nicht `visitors`.

Staffeln bestehen aus `persons` (Mindestanzahl) und `price` (Euro pro Paketgast).
Eine Staffel ab 1 ist erforderlich; doppelte Grenzen, negative Preise und mehr
als zwei Nachkommastellen werden abgewiesen. Komma und Punkt sind als
Dezimaltrenner zulässig. Die Reihenfolge der Zeilen spielt keine Rolle.
Die höchste erreichte Grenze gilt für alle Paketgäste, nicht nur für den
über der Grenze liegenden Teil der Gruppe. Bei null Paketgästen ist der
Paketgesamtpreis null.

Raumpreis, zusätzliche Besucher und Extras werden weiterhin separat berechnet.
Die bestehenden Datumsprüfungen bleiben für Raum- und Eintrittstarife sowie
Verfügbarkeit notwendig. Die Paketstaffel selbst hängt nicht vom Datum ab.

## Einheitliche Ausgaben

`PricingHelper` berechnet die Positionen und rundet Geldbeträge auf Cent.
`DnbookingHelper::reservationPricing` löst sie für die folgenden Ausgaben auf:

- Buchungsvorschau im Frontend
- Gespeicherter Buchungspreis und Buchungsliste
- Detailansicht im Backend und Tagesübersicht
- Preisübersicht der E-Mail-Vorlagen (auch für Abrechnungsmails)
- Einzelblatt-PDF für die Kasse

Tagesraster- und Wochen-PDF enthalten keine Preise. Unbenutzte Preisberechnungen
im Tagesraster wurden entfernt. Die Prüfung umfasst die im Repository
vorhandenen Ausgaben; kundenspezifische externe Schnittstellen sind hier nicht
enthalten.

Neue und preisrelevant bearbeitete Buchungen speichern ihre berechneten
Positionen einschließlich Extras als serverseitiges `_pricing`-Objekt im
vorhandenen JSON-Feld `additional_info`. Es ist keine Schemaänderung notwendig.
Formulareingaben können diesen Preisstand nicht überschreiben. Bei Änderungen
an Datum, Raum, Gästezahlen oder Extra-Mengen wird mit den dann aktuellen
Tarifen neu berechnet. Änderungen nur an Status, Kundendaten, Kommentar,
Rabatt usw. behalten den gespeicherten Preisstand. Rabatt und bestehende
Anzahlungslogik werden weiterhin nach der Grundsumme angewandt.

Alte Buchungen ohne Preisstand werden bei der Anzeige weiterhin mit der alten
Tagespreislogik aufgeschlüsselt, auch wenn der Standort inzwischen Staffeln
nutzt. Die gespeicherte Gesamtsumme bleibt bei administrativen Änderungen und in
Dokumenten erhalten. Historische Einzelpreise, die nie gespeichert wurden, lassen sich bei
zwischenzeitlich geänderten Alt-Tarifen nicht rekonstruieren. Vor einem
Tarifwechsel sollten deshalb bestehende offene Buchungen geprüft werden.

## Tests

`php tests/pricing.php` prüft Staffelgrenzen, ungültige Staffeln, Sondertage,
Rundung, JSON-Eingaben und die Erkennung preisrelevanter Änderungen.

`tests/joomla_pricing.php` prüft in einer lokalen Joomla-Installation das echte
Konfigurationsformular, Speichern und Bearbeiten von Buchungen sowie gerenderte
Backend-, Mail- und Kassen-PDF-Ausgaben. DB-Schreibvorgänge erfolgen in einer
Transaktion mit abschließendem Rollback. Die Komponententarife werden nur im
Speicher des Testprozesses geändert. Der Test versendet keine E-Mails.

Beispiel für die lokale Containerinstallation:

```
docker exec -e BOOKING_TEST_OUTPUT=/srv/git/dn_booking/tests/output dn-booking-web php -d auto_prepend_file= /srv/git/dn_booking/tests/joomla_pricing.php
```
