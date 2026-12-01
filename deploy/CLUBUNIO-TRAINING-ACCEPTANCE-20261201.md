# Trainingsabsage: Web-, App- und Push-Teilabnahme

Stand 01.12.2026, nur ClubUnio DEV. **Keine vollstaendige Endabnahme.**
Stage/PROD durch dieses Paket unveraendert. Kein Runtime-/App-Deployment,
kein Build, keine Rechte-/Konfigurationsaenderung und keine echte Nachricht.

## Gesicherte Ergebnisse

23 native Checks ueber die auf DEV installierten Web-/Mobile-Controller und
Services erfolgreich. Ausschliesslich synthetischer Verein, Trainer, Termine,
Anlagen und temporaere Sitzung in einer zurueckgerollten Transaktion. Keine
Testanmeldung eines echten Kontos, kein Auslesen oder Nachbauen seiner Tokens.
Providerzustellung im isolierten CLI-Prozess deaktiviert, externe HTTP-/Mail-/
Queue-/Notification-Aufrufe ausgeschlossen.

- Web-Controller: Status Abgesagt speichert den Termin und gibt exakt dessen
  datierten Slot frei. Status Aktiv stellt die eigene Ausnahme wieder her;
  die Platzprojektion zeigt danach wieder genau dieses Training.
- App-Controller: Absage mit aktueller Revision und scope=single funktioniert
  einschliesslich persoenlicher Session-Authentifizierung und frischen Rechten.
- Web stellt eine per App-Controller ausgesprochene Absage wieder her. Das
  anschliessend geladene Mobile-DTO zeigt Aktiv sowie die passenden Aktionen.
- Belegte eigene Haelfte verhindert die Wiederherstellung. Terminstatus,
  Revision, Ausnahme, Verlauf und Nachrichteneintraege bleiben durch Rollback
  unveraendert. Der woechentliche Plan wird durch keinen dieser Schritte geaendert.
- Zwei Checks charakterisieren ausdruecklich die aktuelle App-Luecke, nicht
  eine erfolgreiche App-Wiederherstellung: CanRestore fehlt und ein PATCH mit
  Status=AKTIV belaesst den abgesagten Status.

Der Controllerlauf umfasst 1248 SQL-Abfragen inklusive Fixtures, DTOs und
Vergleichssnapshots, SQL-Zeit 65478,9 ms. Kein Save-/HTTP-Latenzbenchmark.
Werkzeug: `tools/team-training-cancellations-dev-qa.php dev controllers` nach
der bestehenden nativen Schemanormalisierung. Nur als private CLI-Datei unter
/var/tmp ausgefuehrt, nicht als neue Webroute oder produktiver Autoload-Override.

Grenze: direkte Controllerintegration mit echten Services und nativer DB ist
keine vollstaendige HTTP-/CSRF-/OIDC-/Browser- oder physische App-Abnahme.
Der Webactor ist ausschliesslich das synthetische Fixture; der Mobile-Bearer
existiert nur im Prozess fuer die ebenfalls synthetische Sitzung. Alles zurueckgerollt.

## Lokale Regression

88 PHP-Tests / 948 Assertions bestanden: TeamTrainingOccurrenceTest,
TeamTrainingStatusIntegrationTest, SelectedPushDeliveryTest und
PitchPlanningFanoutPerformanceTest. Enthalten Herkunft, Wiederholungen,
Revisionen, Wiederherstellung, Belegungs-/Sperrkonflikte, Audit-/Nachrichtenrollback
und ausgewaehlte Pushzustellung ohne Sammeln fremder Arbeit. Keine Provideraufrufe.

84 Fluttertests erfolgreich: team_planning_attendance,
personal_planning_capabilities, personal_planning_transport, pitch_planning,
push_envelope und profile_push_registrar. Absagebestaetigung, gesperrte Aktionen,
persoenlicher Transport, Planprojektion, Fehler ohne automatischen Schreibretry
und Konto-/Mandantenwechsel. Tests verwenden synthetische Antworten/Widgets;
kein Nachweis einer iPhone-Anzeige oder FCM-/APNs-Zustellung.
DE/EN-Pruefung: 3076 Schluessel, kein dokumentierter Literalrueckstand.

## Konkrete offene Funktionen

1. **Wiederherstellen direkt in der App fehlt.** Die aktuelle Oberflaeche zeigt
   bei abgesagten Terminen nur Entfernen. MobilePlanningCapabilities liefert
   kein CanRestore und sperrt Edit; Transport/Controller kennen keine explizite
   Restore-Operation. Ein normales PATCH uebernimmt den vorhandenen Status,
   nicht einen neu uebermittelten Status. Diese Luecke weder als getestet noch
   als behoben ausgeben. Vorlaeufiger Weg: im Web bearbeiten, Status Aktiv,
   unveraenderte Uhrzeit/Ort/Terminart speichern, App anschliessend aktualisieren.
2. **Veraltete App-Pushwarnung.** MobilePlanningController::cancel berechnet
   pushWarning aus clubunio-mobile.push_enabled. Auf DEV ist dieses alte Flag
   false, waehrend beide clubunio-mobile-push-Flags true sind. Eine Warnung
   belegt damit keinen tatsaechlichen FCM-Fehler. Korrektur muss die neue
   transaktionale Outbox/Faehigkeit abbilden, ohne Providerannahme als gesicherte
   Geraetezustellung darzustellen; den alten Schalter nicht pauschal einschalten.

## Browser und gemeldeter Verbindungsfehler

Der eigene Chrome-Tab fuer /planning zeigte zuerst HTTP503. Parallel lief die
Material-Inventar-Auslieferung mit nativer QA im DEV-Wartungsmodus. Kein fremder
Prozess beendet und kein Maintenance-Marker entfernt. /up lieferte bereits200,
waehrend Fachseiten weiterhin503 lieferten: Health allein war hier kein
Nachweis der Verfuegbarkeit fuer die App. Die erste entsprechende Zwischenmeldung
wurde unmittelbar korrigiert.

Nach regulaerem Ende: Maintenance-Marker fehlt, /planning anonym302. Der
Browser erreicht wieder die Keycloak-Anmeldung fuer DEV; die fruehere
Verbindungsmeldung des Benutzers faellt in den beobachteten Wartungszeitraum.
Ohne Diagnose des konkreten iPhone-Requests ist das keine abschliessende
Ursachenfeststellung fuer jeden App-Verbindungsfehler. Angemeldete Browser-
Bedienung von Absage/Restore noch offen. Keine Credentials/MFA automatisiert,
keine bestehende Browser- oder App-Sitzung aus der Datenbank rekonstruiert.

## Push nur an das freigegebene eigene Konto

Rein lesende, REPEATABLE-READ/READ-ONLY-Pruefung des exakt freigegebenen Kontos
davide.peixoto@svsissach.ch: aktiv, nicht API-only, Admin im SV-Sissach-DEV-
Mandanten. Vier nicht widerrufene, zeitlich gueltige mobile Sitzungszeilen, aber **null Geraetebindungen und null
eigene Outboxeintraege**. Eine Sitzung ist kein Push-Opt-in und kein gueltiger
FCM-Token. iOS-Core-Registry fuer dev.clubunio.ch vorhanden, private Credential-
Datei fuer den Worker lesbar, beide neuen Pushflags aktiv. Ein lesender
Faehigkeitscheck mit personal-push-v1-Header ergibt true. Der Benutzer hat
inzwischen die App-Anmeldung bestaetigt; auch danach ist die Bindung noch leer.
In-App-Konto-Opt-in unter Profil / Mitteilungen einstellen sowie konkrete
Appkennung/Build/Origin sind daher noch am Geraet abzugleichen. Keine Keys, Tokens,
Sessiongeheimnisse oder fremden Konten ausgegeben/gespeichert.

Kein echter Versandversuch: ohne eigene Bindung keinen Token erfinden, keine
fremde Bindung uebernehmen und keinen allgemeinen Worker fuer einen Test starten.
Auch Adminrolle bedeutet nicht automatisch Empfang einer Trainingsabsage:
beide realen Empfaengerkreise werden durch Team-/Mitgliederverknuepfungen
bestimmt. Fuer dieses Konto gibt es aktuell keinen genehmigten Selbstlink.
Daher keine reale Mannschaft absagen und keine Rollen-/Mitgliederrechte fuer
den Test nachtraeglich erraten oder pauschal vergeben.

Readinesswerkzeug: `tools/team-training-acceptance-dev-read.php dev`, fest auf
DEV-Release, APP_URL, Datenbank und Runtime-Rolle begrenzt; nur lesende Transaktion.
Ausgegeben werden Konfigurationsbooleans und eigene Bindungsmetadaten, niemals
Tokenwerte oder Credentialinhalte. Zeitgebundene Ausfuehrung ausserhalb des Webroots.

## Fortsetzung und Migrationsplan

- [x] Native Controller/DB-Freigabe, Web-Restore und App-Neuladen synthetisch pruefen.
- [x] Aktuelle App-Restore-Luecke und alte Pushwarnungsquelle reproduzierbar festhalten.
- [x] Eigene Pushbereitschaft ohne Seitenwirkungen pruefen.
- [x] Benutzer bestaetigt App-Anmeldung nach beendeter DEV-Wartung; eigener
  Bindungsnachweis fehlt trotzdem, dies nicht als erfolgreiches Push-Opt-in ausgeben.
- [ ] DEV-Webanmeldung fuer die Sichtpruefung, aktuelle Appversion/Origin und
  explizites In-App-Mitteilungs-Opt-in abgleichen.
- [ ] Angemeldeten Web-/App-Ablauf mit isoliertem Testtermin abnehmen, nicht
  mit einer echten Mannschaft. Keine neue Zustimmung/Vertretung oder fremde
  Mannschaftszuordnung allein fuer diesen Nachweis erzeugen.
- [ ] Fuer reine Transportprobe optional bestehende Einzelkonto-Pushfunktion
  mit eindeutigem TEST-Text an genau das freigegebene Konto verwenden; als
  Transportprobe kennzeichnen, nicht als Trainingstrigger-Abnahme.
- [ ] Fachlicher Trainingstest braucht vor dem Speichern zwei gepruefte
  Empfaengerlisten, beide ausschliesslich eigenes Konto. Bei fehlender
  Selbstzuordnung zuerst einen abgesprochenen synthetischen Testaufbau waehlen.
  Wiederholungen durch feste Ereignis-/Outboxidentitaet verhindern.
- [ ] Nur vorhandene, vorab dem eigenen Konto zugeordnete Outbox-UUID selektiv
  zustellen: --dispatch --outbox=<UUID>, kein Sammellauf/Watch und keine fremden
  offenen Auftraege. Bereits laufenden Worker beachten, nicht erneut senden,
  wenn provider_accepted/attention/sending. Kein blindes Retry.
- [ ] FCM-Annahme, iPhone-Vorder-/Hintergrundanzeige und Tap/Routing getrennt
  bestaetigen; Kalender/Termin muss nach Tap frische Rechte und Status laden.
- [ ] App-Restore separat ergaenzen: explizite Capability/Operation, Update-
  und Restore-Rechte, Revision, Einzelterminbestaetigung, gemeinsamer saveEvent-
  Schutzvertrag; anschliessend App-Transport/DEEN/UI und neuer nativer Build.
- [ ] Pushwarnung auf den neuen Vertrag nachziehen und beide Faelle testen.

Keine DDL oder Datenmigration durch die heutige Pruefung. Ein spaeterer App-
Restore-Ausbau benoetigt einen abgestimmten API-/App-Release und eigene Tests;
keine bestehenden Statuswerte, Wochenplaene oder Benutzerrechte migrieren.
Stage/PROD und ihre Versand-/Anmeldekonfiguration bleiben in diesem Auftrag unberuehrt.
