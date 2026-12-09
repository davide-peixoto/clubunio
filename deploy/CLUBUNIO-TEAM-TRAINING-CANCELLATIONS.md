# Trainingsabsage und datierte Platzfreigabe

01.12.2026. Folgeausbau zur automatischen Teamplanung, nach separater Freigabe
auf DEV bereitgestellt. Stage/PROD unveraendert.

## Fachvertrag

- Eine Absage im Mannschaftstermin gibt die explizit verknuepfte datierte
  Platzbelegung frei. Die woechentliche Trainingszeit, alle anderen Wochentermine
  und die Mannschaftszuordnung bleiben unveraendert.
- Dasselbe gilt beim Entfernen eines verknuepften Termins. Einzel-/Serien-
  sowie Web-/Mobile-Schreibwege benutzen den gemeinsamen TeamPlanningService.
- Platz und Teilflaeche kommen ausschliesslich aus SlotID plus Originaldatum.
  Ein vorher im Planner verschobenes Training behaelt seine effektive Belegung.
  Haelften, Drittel und Viertel verwenden die gemeinsame Flaechengeometrie.
- Freie Kapazitaet kann ueber den bestehenden Anfrage-/Genehmigungsprozess von
  einer anderen Mannschaft angefragt werden. Keine automatische Uebernahme,
  neue Freigaberechte oder Benachrichtigung an alle Mannschaften.
- Nicht verknuepfte manuelle Termine bleiben reine Mannschaftstermine. Keine
  Zuordnung durch Titel, Ort oder aehnliche Uhrzeiten raten; keine unbekannte
  Platzbelegung freigeben. Unstimmige bekannte Zuordnungen zuerst bereinigen.
- Historische managed=false-Schutzlinks allein sind kein Herkunftsnachweis:
  erforderlich ist eine verwaltete Quelle, der eindeutige automatische
  Erstellungsbeleg fuer diesen Termin oder ein eigener bereits gepruefter
  Herkunftsnachweis. Keine nachtraegliche Vereinnahmung heuristischer Altlinks.
- Training ohne raeumliche field_id, z.B. ein bisher nur als Hallenfreitext
  gepflegter Termin, hat keinen reservierten Flaechenslot. Hallen mit eigener
  Anlagen-ID werden genauso behandelt wie andere Anlagen.

## Wiederherstellung

Nur ausdruecklich und nur bei unveraenderter eigener Freigabe: letzter Nachweis
im Aenderungsverlauf muss zu Termin, Quelle, Ausnahme-ID, Ausnahme- und
Trainingsrevision sowie dem Hash der gespeicherten Ausnahme passen.
Die Quelle muss weiterhin zu genau dieser Mannschaft gehoeren und der effektive
Zeitbereich muss zum wiederherzustellenden Termin passen. Zusaetzlicher
Terminplatzierungshash bindet Identitaet, Terminart, Uhrzeiten und Ort; ein bei
abgesagtem Status unabhaengig geaenderter Terminort wird nicht still uebernommen.

Neue Belegung, Sperrblock, nicht verfuegbarer Platz, ungueltige Teilflaeche,
gewechselter aktiver Trainingsplan/Szenario oder eine unabhaengige Aenderung
verhindern die automatische Wiederherstellung. Ein anderer Termin darf seinen
Platz nicht verlieren. Bereits begonnene Termine nicht automatisch reaktivieren.
Eine urspruenglich im Planner ausgesprochene Absage wird nicht vom Trainer als
eigene Freigabe beansprucht und dadurch rueckgaengig gemacht.

## Transaktion, Historie und Nachrichten

TeamPlanningService haelt denselben Mandantenlock wie die Platzplanung.
Terminstatus, datierte Ausnahme, eigener Nachweis und bestehender Platz-
Aenderungsverlauf werden in derselben Datenbanktransaktion gespeichert.
Eine fehlgeschlagene Pruefung rollt auch Terminrevision und Nachrichten zurueck.
Andere aktive Termine mit derselben Quellbelegung verhindern die Freigabe.
Wiederholtes Speichern desselben Status erzeugt keine erneute Platzfreigabe.

Bestehende Mannschaftsnachrichten und PitchPlanningNotificationService werden
weiterverwendet; Push-Outbox nur transaktional vorbereiten, kein eigener
Provideraufruf. Platzabsage erzeugt keine E-Mail (E-Mail weiterhin nur fuer neue
Platzanfragen). Keine Firebase-/SMTP-/Workerfreigabe oder Templateaenderung.

Webkalender, App-Platzkalender und Signage lesen dieselben datierten Ausnahmen
ueber PitchPlanningProjection. Die Wochenplanansicht zeigt weiterhin die
regulaeren Trainingszeiten; sie ist keine Liste einzelner Durchfuehrungen.
PlanningChangeSignal wird erst nach Commit erneuert. Kein neuer App-Build oder
API-Vertragswechsel fuer die serverseitige Freigabe erforderlich; native
Geraete-/Pushabnahme bleibt separat.

## Migration und Auslieferung

Keine neue Tabelle, kein Backfill und keine Aenderung historischer Absagen.
Bestehende Tabellen automatic_team_planning_sources, pitch_training_exceptions,
object_changes und die vorhandene Platznachrichten-Infrastruktur erforderlich.
Ohne Quellverknuepfung keine neue Buchungswirkung. Bestehende Runtime-Rechte
nativ pruefen; keine Fachrollen um pauschale Anlagenrechte erweitern.

Gemeinsam ausliefern: TeamTrainingOccurrenceService, TeamPlanningService,
PitchPlanningService und DE/EN-Katalog team_training_occurrences. Native
Dateivarianten vorher vergleichen; keine fremden Aenderungen ueberschreiben.
Bestehenden Konfigurationscache/Secrets/Composer-Lock erhalten. Kein allgemeiner
Scheduler-, Mail- oder Pushschalter ist fuer diese Aenderung anzupassen.

Rueckweg ohne Datenrestore: Quellen gezielt zuruecknehmen, gespeicherte datierte
Absagen und Nachweise behalten. Bereits freigegebene/neu belegte Zeitfenster
niemals durch Loeschen der Ausnahmen oder blindes Reaktivieren zuruecknehmen.
Bei Ruecknahme der Restorepruefung Wiederherstellungen kontrolliert sperren.

## Abnahme

Synthetische Tests fuer Einzel-/Serienabsage, Entfernen, Rollback bei Konflikt,
Quellen- und Mandantentrennung, veraltete Revisionen, unveraenderte Wochenplaene,
verschobene Vorkommen, Teilflaechen, Wiederholungen und Wiederherstellung.
Native PostgreSQL-Sperr-/Rechteabnahme, angemeldete Webpruefung und echter
Geraete-/Pushnachweis werden getrennt vom lokalen Teststand ausgewiesen.

Lokaler Nachlauf: 98 Tests / 867 Assertions erfolgreich (60 neue Domainfaelle,
acht neue Schreib-/Transaktionsfaelle plus bestehende Automatik-, App-Lese-,
UI- und Geometrietests). Separat 24 bestehende transaktionale Platznachrichten-
Tests / 133 Assertions erfolgreich. DE/EN-Katalog- und Platzhalterpruefung gruen.
Alle Daten sind synthetisch; keine echte Datenbank, E-Mail oder Pushzustellung.

Der vollstaendige alte PitchPlanningNotificationServiceTest hat unabhaengig
davon fuenf fehlgeschlagene Mailworkerfaelle (drei Assertions, zwei Mockery-
Transporterwartungen). Mit der unveraenderten HEAD-Version des PitchPlanningService
erneut identisch reproduziert. Die alten Mailfixtures erwarten clubunio_test,
waehrend TenantMailSettings inzwischen an PlatformTenantSmtp delegiert. Dies ist
keine Abnahme des Mailworkers und kein Nachweis eines aktuellen SMTP-Ausfalls;
Testadapter und Mandanten-SMTP separat nachziehen. Keine breite Mailaenderung
oder Abschwaechung der Guards im Trainingspaket.

## DEV-Release am 01.12.2026

Fuenf Laufzeitdateien aus Featurecommit `0c3cc71c` auf dem bestehenden Release
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1` installiert,
dazu `tools/team-training-cancellations-dev-qa.php`. Geschlossene Dateiliste,
expliziter Git-Quellstand, Schema-Normalisierung clubora zu clubunio und
Dreiwegeabgleich erhalten alle vorhandenen nativen Anpassungen.
Keine neue Migration und keine fachliche Altbestandsaenderung.

Vorbereitungswerkzeuge: `package-team-training-cancellations-dev.py` und
`install-team-training-cancellations-dev.py`. Installer prueft Host, Release,
Quelldigests und geschuetzte Konfigurationsbytes, sichert Originale privat und
installiert erst neue Klasse/Kataloge, zuletzt die aufrufenden Services.
Kurzer DEV-Wartungsmodus, anschliessend PHP-FPM-Konfiguration pruefen und
graceful laden. Keine globale Cacheleerung, kein Composer-/Queue-/Versandschalter.

Praktisch gepruefter Rueckweg: erste Versuche stoppten vor Sourcewrites wegen
paralleler Wartung bzw. zwischenzeitlich geaenderter MFA-Konfiguration. Danach
fuehrten unpassende synthetische Profil-/Statusfixtures zu automatischem
Source-Rollback und Freigabe von DEV. Die Fixtures wurden an die vorhandenen
PostgreSQL-Constraints angepasst, nicht umgekehrt. Keine echten Daten betroffen.

Der erste vollstaendige Lauf ueberschritt 180 Sekunden. Sources wurden
automatisch zurueckgenommen, der exakt identifizierte eigene CLI-Testprozess
beendet; andere Prozesse unberuehrt. Der erweiterte Lauf mit hashgepruefter
Kandidaten-Classmap wurde danach ausserhalb der Webwartung erfolgreich beendet:
**71 Checks**, echte native Services/Trainerrechte/Audit-/Inbox-/Outbox-Intents,
vollstaendiger Datenrollback, null externe Aufrufe. Keine produktive Classmap-
Aenderung durch diesen isolierten Prozess. Der Installer verwendet nun einen
prozessgruppenbegrenzten GNU-timeout vor dem aeusseren Timeout, damit kein
verwaister QA-Prozess eine offene Transaktion behalten kann.

Nach Installation **24 native Smokechecks** ueber die regulaer geladenen
Runtimeklassen: Freigabe genau eines Vorkommens, unveraenderter Wochenplan und
Folgewoche, JSONB-Herkunftsnachweis, reale Trainer-Inbox/ausstehende synthetische
Push-Intents, Replay und Wiederholungen sowie blockierte Wiederherstellung auf
belegter Haelfte einschliesslich vollstaendigem Status-/Nachrichtenrollback.
Alle synthetischen Objekte und Intents wieder entfernt durch Rollback;
keine E-Mail oder Pushzustellung. Laufzeitkonfiguration unveraendert.

Finaler Nachweis: alle sechs Quelldigests stimmen, `.env`, Configcache und
Composer-Lock bytegleich zur zuletzt abgestimmten Basis. `/up` HTTP200,
Teamplanung anonym302, Mobile-Kontext anonym401; kein offener Wartungsmodus.
Native Variante und Receipt/Sicherungen:
`/root/team-training-cancellations-dev-20261201-1796159305817039301`.
Physische App-/Pushzustellung und angemeldete Browserabnahme bleiben offen.

Die Sprachpruefung war vor der Auslieferung gruen. Der abschliessende globale
Nachlauf meldet inzwischen unfertige Texte aus parallel bearbeiteten Material-
Inventar-Dateien, die nicht Teil dieses Pakets sind. Eigene DE/EN-Kataloge
unveraendert, Schluesselsymmetrie separat bestaetigt; keine fremden WIP-Dateien
mit ausgeliefert oder fuer diesen Commit angepasst.

## Performance-Folgepaket am 01.12.2026

Quellstand `cdfda049`, native QA-Fixturekorrekturen bis `7025d30b`.
Auf DEV installiert, vollstaendiger nativer Konfliktlauf und Runtime-Smoke
bestanden. Stage/PROD unveraendert.

### Messung und Ursache

Identische synthetische Trainer-/Termin-/Anlagen-/Nachrichtenfixtures mit und
ohne issuergebundene Keycloak-Verknuepfung auf der nativen DEV-Datenbank.
Vollstaendiger Rollback, keine echten Mitglieder, E-Mails oder Pushzustellungen.
Gemessen wird `saveEvent` mit Status ABGESAGT einschliesslich eines frischen
Terminreads fuer das Eingabeformular, Audit und transaktionalem Inbox-/Outbox-
Fanout. Dies ist kein HTTP-, iPhone- oder Mehrbenutzer-Lastbenchmark.

| Fall | Vorher Sekunden / SQL-Abfragen | Kandidat Sekunden / SQL-Abfragen |
| --- | --- | --- |
| Erste Absage, Trainer ohne Keycloak-Link | 10,559 / 189 | 5,423 / 98 |
| Wiederholtes Speichern, ohne Link | 6,159 / 120 | 2,649 / 50 |
| Erste Absage, Keycloak-Trainer | 13,506 / 253 | 5,542 / 108 |
| Wiederholtes Speichern, Keycloak-Trainer | 8,787 / 170 | 3,277 / 59 |

Einzelmessungen mit wechselnder Datenbank-/Netzwerklatenz, keine Perzentile oder
garantierten Antwortzeiten. Rund 49 bis 63 Prozent kuerzere Save-Zeit in diesen
vier Vergleichen. SQL-Rundreisen dominieren weiterhin; unverzichtbare frische
Empfaenger-/Zielpruefungen und einzelne Inbox-/Outboxwrites bleiben bestehen.
Die gesamte QA-Abfragezahl enthaelt zusaetzlich Fixtures und Vergleichssnapshots
und darf nicht mit der Abfragezahl eines Saves verwechselt werden.

### Unveraenderter Schutzvertrag

- Aktives Konto, Mandantenmitgliedschaft und exakte Login-Issuerbindung in einer
  frischen SQL-Abfrage; aktuelle Saison-/Trainer-/TL-Zuordnung in einer zweiten
  CASE-/EXISTS-Abfrage. TL hat weiterhin Vorrang. Keine neue Cache-Lebensdauer,
  keine abgeleiteten Rollen aus untrusted Eingaben und kein Vertrauen in einen
  veralteten Account im Arbeitsspeicher.
- Persoenliche Mitgliederabfragen pruefen Konto und Nicht-Profil-Mitgliedschaft
  unmittelbar im SQL mit WHERE EXISTS. Selbst-/Vertreterrechte, Altersgrenzen,
  gueltige Zeitraeume, E-Mail-Nachweis und Volljaehrigen-Einwilligung bleiben
  unveraendert. GET-Lesekontext sowie Owner-Support-/Simulationregeln behalten
  ihre bisherigen Grenzen. Schreibzugriff wird nicht durch einen Lesecache erlaubt.
- Eintritt bei Schreibaufrufen fasst denselben Admin-/Geschaeftsstelle- oder
  persoenlichen Portalzugang in einer frischen SQL-Abfrage zusammen. Profilkonten
  werden dadurch nicht zu Portalbenutzern. Entzogene Mitgliedschaft, Kontoaktivitaet,
  Portalflag oder persoenlicher Link wirken weiterhin sofort.
- Aktive Termin-Lookupcodes gemeinsam laden; Benachrichtigungsroster als
  mandanten-/saisongebundene Subquery statt vorab geladener ID-Listen verwenden.
  Bestehende Fachautorisierungen, Mandantenlock und Revisionspruefungen bleiben.
- Anlagen-/Account-/DEEN-Vorlagen fuer vorhandene Empfaenger gebuendelt lesen.
  Keine zusaetzlichen Empfaenger, keine pauschalen Versandfreigaben; Enqueue-
  Berechtigung, idempotente Ereignisse, Audit, Inbox, Push-Outbox und spaetere
  Zielrechte bleiben erhalten. Deaktivierte Sprachvorlagen werden nicht umgangen.
  Fehlende Empfaenger oder ungueltige Varianten rollen weiterhin alles zurueck.

### Regression und native Abnahme

234 lokale Tests / 3104 Assertions erfolgreich, neun bewusst ausgelassene native
Support-/Simulationsfaelle. Darin frische Mitgliedschaft/Entzug, Keycloak-Issuer,
aktuelle Saison, Eltern-/Vertreterprivacy, MFA, Training und Teamautomatik.
Zusaetzlich 24 bestehende transaktionale Platznachrichtentests / 133 Assertions
gruen. Neue Fanoutfaelle pruefen 1/10/50 Empfaenger, DE/EN, vorlagenbezogenen
Rollback, Idempotenz und entzogene Versand-/Zielrechte. Die oben dokumentierten
alten SMTP-Workerfixturefehler bleiben separat und wurden nicht als behoben ausgegeben.
Sprachpruefung: 3076 Schluessel in DE/EN, keine offenen Literaltexte.

Die native QA verifiziert nicht nur Manifesthashes, sondern per Reflection auch
die tatsaechlich geladenen Kandidatenklassen. Eigene Loginfixtures respektieren
insert-only Issuerbindungen und bestehende Mitgliedschafts-Fremdschluessel;
keine Grants, Constraints oder echten Benutzerrechte fuer Tests aendern.

88 native Kandidatenchecks erfolgreich: frische Admin-/Profil-/Portalgrenzen,
Issuerbindung, aktuelle Trainer-/TL-Zuordnung, Prioritaet und unmittelbare
Entzuege; danach alle Absage-, Herkunfts-, Teilflaechen-, Sperr-, Planwechsel-,
Idempotenz- und Rollbackfaelle. Alle synthetischen Daten zurueckgerollt, null
Provideraufrufe. Zusaetzlich 24 Runtimechecks nach Installation ohne Kandidaten-
Autoloader bestanden. Dabei erster Save 4,999 Sekunden/98 SQL-Abfragen, erneuter
Save 2,431 Sekunden/50 Abfragen; dies ist ein separater synthetischer Lauf,
kein Ersatz fuer die noch offene angemeldete Web-/Geraete-/Pushabnahme.

### Auslieferung und spaetere Migration

Keine DDL, Datenmigration, Altbestandsaenderung, App-Version oder neue Konfiguration.
Erforderlich bleiben die vollstaendigen bestehenden Vertreter-/Planungs-/Nachrichten-
Tabellen, da die geschachtelte Eintrittsabfrage auch deren SQL-Schema aufloest.
Vor jedem spaeter freigegebenen Zielrollout Rollen-/Saison-/Vertreterschema und
Mail-/Pushvertrag separat pruefen; keine Teilmigration aus diesem Paket ableiten.

Geschlossenes Delta: KeycloakSportRole, MemberAccessService,
PitchPlanningNotificationService, TeamPlanningService und das DEV-QA-Werkzeug.
Performance-Packager/-Installer verwenden den vorhandenen Dreiwegeabgleich,
expliziten Featurecommit und Hashschutz fuer native Quellen, Env, Configcache
und Composer-Lock. Vorhandene MFA-/Materialarbeiten nicht mit ausliefern.
QA-Kandidaten ausserhalb der Webwartung testen; Installation nur mit kurzem
DEV-Wartungsmodus und Runtime-Smoke, Source-Rollback bei Fehler.
Rueckweg sind die vier zuvor gesicherten Servicevarianten gemeinsam, nicht das
Loeschen von Audit, Absagen, Nachrichten oder datierten Ausnahmen. Bei einem
Testabbruch erst den eigenen begrenzten QA-Prozess beenden; keine fremden
Maintenance-Marker oder parallelen Deployments uebergehen.

DEV-Installation: vier Laufzeitdateien plus QA, Originale/Manifest/Receipt unter
`/root/training-cancellation-performance-dev-20261201-1796161442146796929`.
Fuenf installierte SHA256-Digests erneut bestaetigt; Env, Configcache und
Composer-Lock bytegleich zum vorab gelesenen nativen Stand. PHP-FPM geprueft und
graceful neu geladen, kein offener Wartungsmodus. Externe GETs: `/up` HTTP200,
`/planning` anonym302, `/api/mobile/v1/context` anonym401. Keine neue Migration,
keine Cacheleerung, keine Aenderung an Rollen, Templates oder Versandschaltern.

## Web-/App-/Push-Teilabnahme

Nachlauf01.12.2026: 23 native Controllerchecks, 88 PHP-Tests/948 Assertions und
84 Fluttertests erfolgreich. App absagen, Web wiederherstellen und Mobile-DTO
neu laden nativ geprueft. Kein vollstaendiger Browser-/iPhone-Endnachweis:
direkte Wiederherstellung in der aktuellen App fehlt, Pushwarnung nutzt altes
Flag und eigenes Konto hat noch keine Geraetebindung. Kein echter Push gesendet.
[Befunde, Grenzen und konkreter Fortsetzungsplan](CLUBUNIO-TRAINING-ACCEPTANCE-20261201.md).
