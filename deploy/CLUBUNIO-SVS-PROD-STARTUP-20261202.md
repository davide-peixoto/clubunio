# SV Sissach: PROD-Startpaket vom 02.12.2026

Nach abgeschlossenem Bexio-OAuth auf einer frischen PROD-Kopie vorbereitet,
geprueft und um 18:40 Uhr Europe/Zurich auf PROD uebernommen. Nur Mandant12
betroffen. Keine PHPMaker-Rueckschreibung, keine Einladungen oder Zahlungen.
Der separate [Bexio-Historienabgleich](CLUBUNIO-BEXIO-HISTORY-PROD-20261202.md)
ist abgeschlossen:2'937 neue Rechnungen,424 fachliche Prueffaelle bleiben offen.

## Konfiguration und Zugriffe

- SMTP-Werte aus der ausdruecklich freigegebenen PHPMaker-PROD-Konfiguration
  ausgelesen und in der nativen Mandantenkonfiguration verschluesselt abgelegt.
  Versand bleibt deaktiviert; keine Testmail verschickt. Rueckantwortadresse
  unveraendert. Keine Zugangsdaten in Git oder Protokollausgaben.
- `my.svsissach.ch` als inaktive Custom Domain vorbereitet. Besitz-, DNS- und
  TLS-Pruefungen bleiben offen. Kein DNS-, RunCloud- oder TLS-Wechsel erfolgt;
  die Domain erreicht derzeit weiterhin das alte Backend.
- `/signage` nutzt ausschliesslich einen bereits verifizierten Custom-Domain-
  Kontext und die vorhandene oeffentliche Signage-Logik. Zentrale Domain und
  unbestaetigte Domains erhalten404; ein fremder Mandantenparameter wird nicht
  uebernommen. `/signage/sv-sissach` auf app.clubunio.com funktioniert weiter.
  Vor Aktivierung: DNS/TLS/RunCloud und OIDC-Ursprung/Callbacks passend zum
  tatsaechlichen Custom-Domain-Login pruefen, dann native Verifikation ausfuehren.
- Alban Zeqiri (Konto88) und Kiona Degen (Konto130) aktiviert und beim SV Sissach
  als Vereinsadmins eingetragen. Vorhandene eindeutige Keycloak-Identitaeten
  mit PROD verknuepft; keine globale Plattformadmin-Rolle. Passwoerter, MFA,
  Portalflags und andere Kontoeigenschaften erhalten. Kionas E-Mail ist
  bestaetigt, Albans E-Mail-Verifikation bleibt offen. Keine Einladung gesendet.

## Planung und laufende Jobs

Alle28 Mannschaften der aktuellen Saison2026/27 fuer automatische Termine
aktiviert.374 neue zukuenftige Termine erzeugt,14 bestehende Termine verknuepft
und geschuetzt. Vorhandener Horizont56 Tage; Wiederholung erstellt/aendert0,
meldet374 unveraendert,14 geschuetzt und0 Prueffaelle.

Die bestehende Teilflaechenzuordnung war bereits konfliktfrei:1'480 Trainings-
vorkommen bis30.06.2027 geprueft,0 Aussenplatzkonflikte. Keine Trainingszeit,
Mannschafts- oder Platzzuordnung geaendert.422 Hallen-Konfliktreferenzen aus
Verfuegbarkeit/Ueberlappung unveraendert, entsprechend der Benutzeranweisung.

Zwei gezielte systemd-Timer sind aktiv; kein allgemeiner Laravel-Scheduler
wurde aktiviert, bestehende andere Jobs bleiben erhalten:

| Job | Europe/Zurich | Wirkung |
| --- | --- | --- |
| `clubunio-prod-svs-sfv` | 02:15,08:15,14:15,20:15 | Bestehende SFV-Spieldaten lesen,14 Tage zurueck/120 Tage voraus |
| `clubunio-prod-svs-planning` | alle15 Minuten | Automatische Termine, bestehende geschuetzte Termine erhalten |

Ausfuehrung als `clubunio-prod`, Mandant12/Akteur2 mit frischer Rechtepruefung.
SFV verwendet vorhandenen Token-Endpunkt und lesenden Spielplanabruf, keine
fachlichen Provider-Schreibaktionen. Pro Mandant Cache-Sperre. Beide Dienste
haben NoNewPrivileges/PrivateTmp und beschraenkte Schreibpfade. Planung laeuft
mit `--without-notifications`; SilentTeamPlanningService unterdrueckt dabei
Nachrichten. Normale manuelle Planung bleibt unveraendert.

Echter PROD-Probelauf beider Dienste: Result=success/Exit0, SFV27 Spiele,
Planung28 Mannschaften/0 Fehler/0 neue oder geaenderte Termine. Keine E-Mail-
oder Planungsbenachrichtigung durch den Rueckstandslauf. Kein regelmaessiger
Bexio-Import aktiviert.

## Pruefungen und Release-Gate

- Lokal26 Tests/134 Assertions; Custom-Domain-Isolation, SFV-Rechte/Sperre/
  Grenzen und bestehende automatische Planung. DE/EN-Katalogpruefung bestanden.
- Native PROD-Kopie:323 andere Tabellen erhalten; Wiederholung ohne neue
  Termine, SMTP-Verschluesselung und Identitaetszuordnungen geprueft. Verifizierte
  Custom Domain nur innerhalb zurueckgerollter Testtransaktion simuliert.
- Release-Gate:257 Erhaltungspruefungen, eingefrorener PHPMaker-Delta-Merge
  und Wiederholung jeweils0 Writes/0 Konflikte. Kein Live-Delta im Release.
  Schema unveraendert; bestehender Delta-Vertrag weiterhin gueltig.
- Ein erster Gateversuch stoppte vor Live-Aenderungen an unterschiedlich
  formatierten Zeitstempel-Hashes. Vorbereitung/Pruefung nutzen jetzt dieselbe
  bestehende DB-Zeitzone Europe/Lisbon; keine globale Zeitzonenaenderung oder
  Lockerung der Erhaltungspruefung. Timer sind explizit Europe/Zurich.
- Native Dateiaenderungen auf sieben benoetigte Dateien begrenzt. Geschuetzte
  Konfiguration nur um zwei Identitaetszuordnungen erweitert. Routecache in
  privater QA-Instanz erstellt, PHP-FPM anschliessend schonend neu geladen.
- PROD `/up`200, zentrale alte Signage-Adresse200, zentraler Alias404 wie
  vorgesehen; beide neuen Jobs tatsaechlich ausgefuehrt.

Quellcommit: `74786f6406d7026b0845a5d827a9fb9209391681`.
Schema: `a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`.
Privater Gate-Nachweis:
`/root/clubunio-svs-production/release-checks/86003c93dd1540d9b1d5c3f8e776f7e5/apply-7f1fb38d993d42ce8df04be999b97380/proof.json`.

## Sicherung und gezielter Rueckweg

Private Belege, verschluesselte Vorherbilder, Konfigurations-/Code-Sicherungen,
exakte DML und Jobnachweise liegen unter
`/root/clubunio-releases/svs-startup-20261202`, root-only. Vorab-Dump-SHA256:
`09e921701e3891704c5877f49de931a5b5ebbdb086dddab68bb341ccb0cbe9dd`.

Nach Abschluss frischen Custom-Format-PROD-Dump direkt verschluesselt abgelegt,
vollstaendig entschluesselt gelesen und Klartext-Hash verglichen. Datei
`prod-after.dump.enc`, Cipher-SHA256:
`7f3ee116ca9644e10a445f93e995bc4918e2042ef5696b688f69ba9b8bdc182e`.
`backup-cleanup.json` bestaetigt Pruefung und Loeschung ausschliesslich der drei
eigenen temporaeren Bexio-/Startup-Kopie-Datenbanken. SMTP-Transport-Keypair
verschluesselt archiviert und rohe temporaere Datei entfernt.

Bei Ruecknahme zuerst nur die zwei neuen Timer stoppen. Ausschliesslich die
belegten Aenderungen anhand aktueller Revisionen/Hashes und Vorherbilder
zuruecknehmen; spaetere Fachbearbeitung, neue Auditzeilen und andere Jobs
erhalten. Native Datei-/Cache-Sicherungen gezielt einsetzen. Kein pauschales
PROD-Restore und keine Loeschung spaeter bearbeiteter automatischer Termine.
