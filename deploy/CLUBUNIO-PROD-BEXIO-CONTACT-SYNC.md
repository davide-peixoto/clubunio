# Bexio-Kontaktabgleich beim SV Sissach

ClubUnio ist die Quelle für Kontaktänderungen. Bexio bleibt das führende
System für die dort erstellten Rechnungen. Die bestehende firmengebundene
Bexio-Verbindung wird vor dem Abgleich geprüft.

## Einmaliger Bestandsabgleich

Der Abgleich berücksichtigt alle ClubUnio-Dossiers und alle erreichbaren
Bexio-Kontakte. Bei aktiven Mitgliedern, Sponsoren und Lieferanten werden
eindeutige Zuordnungen anhand der bestehenden Bexio-ID und der Kontaktnummer
geprüft. Ein neuer Bexio-Kontakt benötigt eine eindeutige ClubUnio-Identität
und eine vollständige Postanschrift. Historische Dossiers bleiben im Bestand.
Bei der einmaligen Übernahme bleiben vorhandene Bexio-Werte erhalten, wo in
ClubUnio eine Angabe fehlt.

Die Freigabe läuft über das reguläre ClubUnio-PROD-Release-Gate. Die
Vorschau prüft die Zuordnungen ohne Provider-Schreibaufruf. Vor dem
vollständigen Lauf werden drei echte Aktualisierungen ausgeführt und
anhand eines erneuten Abrufs verifiziert. Die Verarbeitung verwendet das
bestehende ClubUnio-Protokoll für Kontaktaufträge.

## Laufender Betrieb

Der Timer `clubunio-prod-svs-bexio-contact-sync.timer` verarbeitet nach dem
Bestandsabgleich einmal pro Minute offene Kontaktaufträge für den SV Sissach.
ClubUnio prüft die Vereinszuordnung und bestätigt die gespeicherten
Änderungen mit einem erneuten Abruf. Historische Dossiers sind vom
automatischen Versand ausgenommen. Der Prozess schreibt Kontaktdaten.

Offene Zuordnungen lassen sich in ClubUnio anhand der Stammdaten und des
Rechnungsempfängers klären. Ein persönlicher Rechnungsempfänger braucht
eine gültige eigene E-Mail-Adresse. Aufträge mit ungewissem Provider-Ergebnis
bleiben im Protokoll zur Prüfung. Betriebsdetails stehen im Timer-Journal und
im privaten PROD-Releasebeleg.

[Verbindlicher PROD-Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md)
