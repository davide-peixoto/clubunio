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

### Performance-Pendenz

Der synthetische CLI-Save mit echtem Inbox-/Push-Fanout benoetigte rund
9,1 bis 9,5 Sekunden bei 187 bis 189 SQL-Abfragen; erneutes Speichern desselben
abgesagten Status rund 6,1 Sekunden bei 120 Abfragen. SQL-Zeit dominiert.
Der komplette Smokenachweis enthaelt zudem viele reine Vergleichs-/Snapshot-
Abfragen (1031 insgesamt) und ist kein HTTP-/iPhone-Latenzbenchmark.
Rechte-/Empfaengerabfragen innerhalb eines gesperrten Schreibvorgangs gezielt
buendeln; keine globalen Berechtigungscaches oder Herkunftspruefungen entfernen.
Diese Performance-Pendenz ist nicht als behoben oder als Lastabnahme auszugeben.
