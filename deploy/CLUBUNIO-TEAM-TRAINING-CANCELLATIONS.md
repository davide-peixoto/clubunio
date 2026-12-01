# Trainingsabsage und datierte Platzfreigabe

01.12.2026. Lokaler Folgeausbau zur automatischen Teamplanung.
Keine Auslieferung auf DEV/Stage/PROD durch diesen Arbeitsschritt.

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
