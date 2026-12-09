# Restpruefung:47 Mitgliederfaelle und1 Anmeldung

Auftrag02.12.2026: verbleibende Faelle begruenden und weitere eindeutig
anwendbare Automatik nach bereits freigegebener Vater-/Mutterregel erledigen.
PROD vor Pruefung47 Mitglieder und1 Anmeldungs-Migrationsfall.

## Befund und enger Nachlauf

32 Mitglieder ohne Geburtsdatum, keine ausreichend nutzbaren Elternangaben;
15 Mitgliederart Passiv und17 Aktiv. Nur3 haben eine gueltige eigene E-Mail.
Aus Mitgliedsnummer, Typ oder importiertem created_at keine Volljaehrigkeit
ableiten. Keine bereits angenommene, direkt verknuepfte ClubUnio-Anmeldung
mit belegtem Geburtsdatum vorhanden; keine PHPMakerquelle oder andere Instanz
zur Identitaetsvermutung herangezogen.

15 Minderjaehrige:10 ganz ohne Elternangaben,1 nur mit Mobile-Angabe zum
Vater,1 mit benanntem Vater aber ungueltiger E-Mail. Bei3 weiteren ist ein
vollstaendiger Elternkontakt vorhanden; lediglich die unvollstaendige zweite
Elternangabe blockierte bisher die gesamte Uebernahme.

MemberParentReviewMigration bereitet jetzt jeden Elternkontakt unabhaengig vor.
Unbenannte Kontakte oder Kontakte mit ungueltiger E-Mail nur im fluechtigen
Entwurf auslassen; alle originalen Mutter-/Vaterfelder unveraendert lassen.
Erst wenn der verbleibende Kontakt die bestehenden Intake-/Rechnungsregeln
besteht, bisherigen gueltigen Empfaenger verwenden, sonst Vater, dann Mutter.
Ausgelassene Elternseite ohne PII im Objektaudit dokumentieren. Keine erfundene
Korrektur, kein Login, alle Zugriffsrechte false, manuelle kanonische Arbeit erhalten.
Damit3 Mitgliederfaelle auf PROD eindeutig erledigt; je1 Kontakt angelegt.

Die verbleibende Anmeldung war beim aktuellen Prueflauf mit den inzwischen
vorhandenen Angaben gueltig zuordenbar. Bestehenden gebundenen Migrationsdienst
unveraendert angewandt:1 konvertiert, danach22 offene Anmeldungen kanonisch und
kein Reviewmarker mehr offen. Dies ist keine fachliche Annahme der22 Anmeldungen.
Bestehende gesonderte Nacharbeit an Land-/Nationalitaetsreferenzen nicht ersetzt.

## Tatsaechlicher Rest auf PROD

| Anzahl | Fehlende Angaben / erforderliche Nacharbeit |
| ---: | --- |
|32|Geburtsdatum bzw. verlaesslicher Altersnachweis fehlt; bei29 auch keine gueltige eigene E-Mail.|
|10|Minderjaehrig: Elternname und Kontaktadresse fehlen.|
|1|Minderjaehrig: nur Mobile-Angabe des Vaters, Name/E-Mail fehlen.|
|1|Minderjaehrig: Vater benannt, aber E-Mail ungueltig.|

Summe44 Mitgliederfaelle. Keine weitere anwendbare Firmen-/Supplier-/Sponsor-/
Erwachsenen-/Elternregel. Weitere Zuordnung ohne zusaetzliche verlaessliche
Angaben waere eine Vermutung. Passiv ist kein Volljaehrigkeitsnachweis;
unter den verbleibenden Minderjaehrigen ist auch1 passives Mitglied.

## Auslieferung, Sicherung und Abnahme

Zwei-Dateien-Nachlauf auf DEV/Stage/PROD, aktuelle Quellhashes, private Sicherung
und Dateirueckweg. Keine DDL und keine Env-/DB-Env-/Configcache-/Lockaenderung.
129 gezielte Tests/791 Assertions, je48 native Rollbackchecks einschliesslich
teilweiser Elternangaben, bewahrter Originale und Rechte. DE/EN3078 Schluessel.
Keine synthetischen Daten belassen. Vor Bestandsapply je Instanz frisches
verschluesseltes Vollbackup entschluesselt und real isoliert wiederhergestellt.
Alle echten Laeufe per Vorschau-HMAC, Sperren, Revisionen und aktueller
Berechtigung abgesichert; abschliessend keine weiteren anwendbaren Aktionen.

Ergebnis: DEV3 weitere Mitgliederkontakte; Stage1:3 Mitglieder, Stage3:3 Mitglieder
und2 Anmeldungen; PROD3 Mitglieder und1 Anmeldung. Eigenempfaengerregeln erneute
Vorschau/Apply ohne weitere Aenderung. Keine externen Auftraege oder Zahlungen.
Rootbelege unter /root/clubunio-releases/remaining-parent-data-...:
DEV1796218296964990153, Stage1796218344548990590, PROD1796218378764819860.
Oeffentliche technische Evidenz: deploy/evidence/remaining-parent-rules-20261202,
nur Aggregate und Hashes. Personenbezogene Detailanalyse nicht committet.

Rueckweg nur objektbezogen, aktuelle Revision und zwischenzeitliche Nutzung
beachten. Originalfelder wurden nicht geaendert. Neue verwendete Vertreter
nicht pauschal loeschen, kein globaler Restore ueber neuere manuelle Arbeit.
