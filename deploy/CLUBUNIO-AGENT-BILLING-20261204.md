# Rechnungsagent: erster lokaler Ausbau

Stand: 04.12.2026. Auf DEV und Stage bereitgestellt und nativ abgenommen.
Kein PROD-Deployment, keine echten Provideraufrufe, Nachrichten oder Zahlungen;
synthetische Rechnungsentwuerfe ausschliesslich in zurueckgerollten Testtransaktionen.

## Bedienung und Umfang

Der vorhandene Backoffice-Assistent bekommt vier zusaetzliche Werkzeuge:

- `read_contribution_seasons(after)`: aktive Saisons des eigenen Vereins mit
  exakten IDs, maximal 20 pro Seite; Startcursor 0, danach `next_after`.
- `read_contribution_audit(season_id, after)`: vorhandene Beitragsvorschau mit
  maximal 25 aktiven Saisonspielern pro Seite. Unterscheidet vorhandene Rechnung,
  fehlenden positiven Entwurf, Nullbeitrag und Klaerfall. Bestehende Aufnahme- und
  Lizenzblockaden bleiben verbindlich. Zaehler gelten ausschliesslich pro Seite.
- `prepare_contribution_draft(id, season_id)`: Mitglieds-ID und Saison, Vorschau
  mit CHF-Rappenbetrag; bestehende konten-/mandantengebundene Einzelbestaetigung,
  Ablauf, Ausfuehrungsclaim und Audit des Assistenten bleiben erhalten.
- `read_invoice_bexio_check(invoice_id)`: bestehender Status-/Betragsabgleich,
  lokaler `bexio_checks`-Beleg, keine automatische Uebernahme. Keine Wiederholung
  einer Uebertragung bei fehlender Bexio-ID. Ein positives Ergebnis bestaetigt
  ausschliesslich den vorhandenen Status-/Betragscheck, keine vollstaendige
  Empfaenger-/Positionspruefung. Parallele Aenderungen machen das Ergebnis ungueltig.

Beispiel: „Pruefe die fehlenden Beitragsrechnungen der Saison 2026/27 und zeige
die Klaerfaelle.“ Der Assistent muss die Saison eindeutig bestimmen und Seiten
nachladen. „Bereite den fehlenden Entwurf fuer Mitglied 123 vor.“ Erst die
separate angezeigte Bestaetigung erzeugt einen lokalen Rechnungsentwurf.

Keine zusaetzlichen Rechte: Admin/Office und frische Modulrechte werden geprueft;
Entwurf braucht Beitraege erstellen, Rechnungen anzeigen/erstellen und Mitglieder
anzeigen. Domaenenservice prueft erneut und sperrt Verein/Mitglied. Berechnung
und Mitgliedszustand sind an die Vorschau gebunden. Bestehende Rechnungen,
Nullbeitraege und Blockaden lassen sich nicht als fehlender Entwurf bestaetigen.
Keine Berechnung von Betraegen durch das Sprachmodell.

## Bewusste Grenzen und naechste Ausbauschritte

Die vorhandene Beitragslogik deckt aktive Saisonspieler ab; sie ist keine
vollstaendige Soll-Liste aller Vereinsmitglieder. Sponsoren, passive Mitglieder
und weitere Beitragsarten brauchen eigene fachliche Soll-Regeln.

Die vorhandene Uebertragung `BexioInvoiceTransferService` benutzt weiterhin den
registrierten Sandboxpfad. Dieser wird fuer Produktivrechnungen nicht umgangen.
Produktive Uebertragung, Empfaenger-/Positionsabgleich, persistente Arbeitsauftraege
ueber mehrere Chats, Hintergrundueberwachung und Planungskorrekturen sind offen.
Das bestehende Limit von vier KI-Runden pro Anfrage bleibt erhalten; grosse
Bestandspruefungen brauchen mehrere Anfragen und sind kein unbeaufsichtigter Lauf.

Naechste Schritte: produktiven Bexio-Pfad und Firmenbindung separat erweitern und
mit sicheren Wiederholungsregeln abnehmen; danach dauerhafte Arbeitsauftraege mit
Ausnahmequeue, vollstaendiger Soll-Pruefung und expliziten Freigaben entwickeln.

## Migration und Rueckweg

Keine Schema- oder Konfigurationsmigration. Die drei geaenderten Assistantklassen,
die zwei neuen Werkzeugklassen, beide JSON-Kataloge und beide
`assistant_billing.php`-Kataloge gemeinsam bereitstellen. Bestehende KI-Freigaben
und Budgets unveraendert. Kein Scheduler oder Providerzugang wird aktiviert.
Vor Instanzfreigabe native Rollen-/Rechnungsabnahme mit synthetischen Daten.
PROD benoetigt zwingend den bestehenden Release-Gate samt frischer Kopie.

Rueckweg: diese Werkzeugdefinitionen und Implementierungen gemeinsam zuruecknehmen;
bereits bewusst erstellte Entwuerfe und Auditbelege erhalten, nicht automatisch
loeschen. Alte unbestaetigte Vorschlaege nicht nachtraeglich ausfuehren.

## Validierung

SQLite-Tests fuer Seitencursor, Mandantengrenzen, Ausnahmen/Befreiungen,
Datensparsamkeit, entzogene Mitgliedschaft, bestaetigten Entwurf, geaenderte
Berechnung, vorhandene Rechnung, fehlende Bexio-Verknuepfung und parallele Aenderung.
Bestehende Assistenten-/Beitrags-/Bexio-Regressionen sowie DE/EN-Katalogpruefung.
PostgreSQL-Opt-in- und native Instanzabnahme sind nicht durch lokale Tests ersetzt.

Gezielter Gesamtlauf:159 Tests/1890 Assertions bestanden,26 Opt-in-Tests
uebersprungen. Neun neue isolierte Rechnungsagententests eingeschlossen.
DE/EN:3082 JSON-Schluessel geprueft, neue PHP-Kataloge syntaktisch geprueft.

## DEV-/Stage-Release und native Abnahme

Quelle `108261ad`, zehn Dateien pro Instanz. Drei-Wege-Abgleich mit den nativen
Dateivarianten; JSON-Kataloge nur um die drei neuen Texte ergaenzt, vorhandene
instanzeigene Texte erhalten. Keine Migration, keine Cache-/ENV-Umschaltung.
Neue Dateien fuer den jeweiligen Runtimebenutzer lesbar, bestehende ACLs erhalten.
PHP-FPM nach Abnahme neu geladen, `/up` auf beiden Instanzen HTTP200.

`tools/agent-billing-native-qa.php` ist auf beiden Instanzen vorhanden und hat
jeweils **40 Checks bestanden**. Lauf ausschliesslich als passende Runtime-Rolle
auf `clubunio_dev` bzw. `clubunio_stage`; PROD wird vor Bootstrap abgewiesen.

- DE/EN-Saisonwahl, Mandantengrenzen, zwei Pruefseiten mit29 synthetischen
  Saisonspielern, getrennte Fehlbeitraege, Befreiungen und Klaerfaelle.
- Keine Rechnung durch Vorschau, keine personenbezogenen Kontakte in Ergebnissen.
- Trainer, fremde Saison, negativer Cursor, Nullbeitrag und fehlerhafte Berechnung
  abgewiesen. Geaenderter Betrag blockiert veraltete Bestaetigung.
- Echter `BackofficeAssistantService::confirm` mit verschluesseltem Vorschlag:
  fremder Eigentuemer abgewiesen, exakt CHF300.00 als Entwurf erstellt,
  zweite Bestaetigung erzeugt keine zweite Rechnung. Neue Vorschau derselben
  Beitragsrechnung blockiert; Pruefliste erkennt den vorhandenen Entwurf.
- Unverknuepfte Rechnung wird nicht uebertragen oder wiederholt. Deaktivierter
  Bexio-Pfad wird angezeigt. Simulierte Providerantwort mit passendem Betrag
  erfolgreich, abweichender Betrag als Fehler erkannt. Keine automatische
  Statusuebernahme und keine Behauptung eines vollstaendigen Transfers.
- Deaktiviertes Konto sofort abgewiesen. Mail, Queue, Notifications gefakt,
  fremde HTTP-Aufrufe verboten. Vollstaendiger Rollback und anschliessend
  `persistent_fixture_rows=0`, `outbound=0` auf beiden Instanzen.

Dies ist eine native Serviceabnahme, keine Browser-/Loginabnahme oder echte
Bexio-/KI-Providerabnahme. Testrollen, Konten und Rechnungen bleiben nicht bestehen.
Sequenzluecken durch PostgreSQL-Rollbacktests sind moeglich und werden nicht korrigiert.

Einige Vorlaeufe haben ausschliesslich Fehler des neuen QA-Skripts aufgedeckt
(Tabellenname der Nachkontrolle, Pflichtfelder der synthetischen Einstellung,
PHPUnit-Abhaengigkeit der Mail-Assertion). Das Installationsskript hat diese
Laeufe automatisch zurueckgenommen; Daten wurden jeweils zurueckgerollt. Der
abschliessende identische QA-Stand ist auf beiden Instanzen erfolgreich.

Belege: [DEV](evidence/agent-billing-20261204/dev.json),
[Stage](evidence/agent-billing-20261204/stage.json). Im DEV-Beleg bedeutet
`prod_files_preserved=false`, dass dort kein PROD-Dateivergleich moeglich war
(getrennter Host), nicht eine PROD-Aenderung. Der Stage-Beleg bestaetigt den
tatsaechlichen PROD-Dateivergleich mit `true`.

Private Rueckwegkopien:
DEV `/root/clubunio-releases/agent-billing-dev-1796389048069093289`,
Stage `/root/clubunio-releases/agent-billing-stage-1796389112191133087`.
Ruecknahme nur bei unveraenderten aktuellen Datei-Hashes gemaess Beleg, vorhandene
Dateien samt Metadaten/ACLs aus `before/` wiederherstellen, neue Dateien nur gemaess
`metadata.json` entfernen, danach passenden FPM-Dienst neu laden. Keine Fachdatensaetze
loeschen. `deploy/agent-billing-dev-stage.py` enthaelt den geprueften automatischen
Fehlerrueckweg; `tools/agent-billing-release.py` bereitet das gezielte Paket vor
und fuehrt es ausschliesslich fuer DEV/Stage aus.
