# Beitragsentscheidungen im Einzel- und Saisonlauf

## DEV-Abschluss am 01.12.2026

Inzwischen auf DEV installiert:17 gezielt zusammengefuehrte Quellen und
Journalmigration050010 nach verschluesselter Sicherung, vollstaendigem Restore
mit322 Tabellen und nativer DDL-Rollbackprobe. 21 native Entscheidungs-/Journal-/
Rechte-/DEEN-Pruefungen mit vollstaendigem Fixture-Rollback erfolgreich.
Remote-Bexioanpassungen bleiben gesperrt. Angemeldete Desktop-/Mobilendabnahme
und echter Sandbox-Schreibtest sind weiterhin offen; Stage/PROD unveraendert.
Die folgenden Abschnitte enthalten den historischen lokalen Erststand.
[Aktuelle Auslieferung, Belege und Rueckweg](CLUBUNIO-DEV-CLOSURE-20261201.md).

01.12.2026. Neuer Fachvertrag nach ausdruecklichem Benutzerwunsch. Die bisherige
Regel, bestehende Saisonbeitraege unveraendert zu lassen, bleibt der Standard.
Ein ausdruecklicher Webentscheid kann nun einen Vergleich und eine kontrollierte
Aenderung verlangen. Kein stilles Neuberechnen bestehender Rechnungen.

## Entscheidungsdialog

- Einzelberechnung und jede Zeile des auf 25 Datensaetze begrenzten Saisonlaufs
  fuehren in denselben Dialog. Keine unkontrollierte Sammelaenderung.
- Mitglied, Saison und alle aktiven Mannschaftszuordnungen anzeigen. Im Teammodus
  vorhandene gueltige Hauptmannschaft bzw. einzige Mannschaft vorbelegen.
  Bei mehreren Mannschaften ohne gueltige Vorgabe zuerst ausdruecklich waehlen.
- Die gewaehlte Mannschaft bestimmt diese bestaetigte Berechnung. Ihre Auswahl
  aendert keine vereinsweite Saisonstrategie und keine Spielerzuordnung.
  Auch die Auswahl selbst erst nach erfolgreicher Bestaetigung speichern.
- Jahrgangsmodus bleibt unveraendert; dort entsteht keine neue Hauptteam-Pflicht.
- Tarif, Brutto, Rabatt, Netto und Ehren-/Freimitgliedschaft/Familienrabatt
  anzeigen. Eindeutige bestehende Beitragsposition danebenstellen, Differenz
  ausweisen und aktuellen Bearbeitbarkeitsgrund anzeigen.
- Entscheidungen: neuen Entwurf erstellen, bestehenden Beitrag behalten oder
  bestehende Beitragsposition anpassen. Behalten ist bei vorhandenem Beitrag
  die sichere Standardauswahl, nie stillschweigend eine Erhoehung bestaetigen.
- Mehrdeutige Rechnungszuordnungen, fehlende Tarife oder ungueltige Mannschaften
  nicht raten. Ein vorhandener Beitrag kann ohne Betragsaenderung erhalten
  bleiben; eine unklare Mehrfachrechnung braucht zuerst fachliche Bereinigung.

## Sicherheitsvertrag

HMAC bindet persoenlichen Actor, Mandant, aktuellen Tag, Mitglied/Saison,
Spielerzuordnungen, Saisonpolicy, Tarife/Revisionen, Rabattgrundlagen und aktuelle
Rechnungs-/Positionsdaten einschliesslich Bearbeitbarkeitsnachweis. Bei Auswahl-
oder Grundlagenwechsel neue Vorschau statt alte Betraege bestaetigen.

Vor Apply frische Rechte, Mandanten-/Mitgliedssperre und vollstaendiger Neuabgleich.
Eine veraltete Vorschau darf weder Hauptmannschaft noch Rechnung veraendern.
Erstellung braucht Beitrags-/Rechnungserstellungsrecht; Aenderung braucht
Beitrags-/Rechnungsbearbeitungsrecht. Keine Schreibentscheidung in einer
Benutzersimulation. Es entstehen keine neuen Benutzerrechte.

Bestehende API-/Service-Erstellung behaelt ihren bisherigen Doppelrechnungsschutz.
Nur der neue ausdrueckliche Entscheidungsweg darf eine Anpassung anfordern.
Historische oder fremde Positionen nicht loeschen/ersetzen. Keine Zahlung,
Freigabe, Stornierung, Gutschrift, E-Mail oder Push als Nebenwirkung.

## Bexio-Grenze

Eine lokal gespeicherte Statusbezeichnung allein beweist keine Aenderbarkeit
einer bereits uebertragenen Rechnung. Bexio-Zuordnung, aktuelle Status-/
Versionsnachweise und der vorhandene sichere Aenderungsvertrag muessen geprueft
werden. Bezahlt, teilbezahlt, storniert, freigegeben oder nicht sicher geprueft
bedeutet keine Anpassungsfreigabe. Unbekannte Providerantworten sperren.
Der Dialog nennt die Sperre; bestehende Rechnung bleibt erhalten.

Kein automatisches Entsenden/Stornieren zum Erzwingen der Bearbeitbarkeit.
Provider-Effekt und lokale Abbildung duerfen nicht durch einen blossen
Datenbankrollback als global atomar dargestellt werden. Fuer echte externe
Anpassungen sind stabile Positionszuordnung und ein nachpruefbarer Wiederholungs-
und Konfliktvertrag erforderlich. Reale Bestandsbuchungen werden bei der
Entwicklung oder durch Tests nicht angefasst.

### Dauerhafter Sandbox-Aenderungsauftrag

Optionaler zweiter Pfad: ContributionBexioAdjustmentService bereitet zuerst
einen dauerhaften Auftrag und Ereignisnachweise vor, bevor ein Remote-POST
ausserhalb jeder lokalen Schreibtransaktion ausgefuehrt wird. Nur eine eigene,
nachweisbar uebertragene Rechnung mit genau einer Beitragsposition, eindeutiger
Remote-Positions-ID, ohne Steuer-/Rundungs-/Zahlungs-/Gutschriftkonflikt und
frisch bestaetigtem Bexio-Entwurf. Importierte und nicht zuordenbare Positionen
bleiben schreibgeschuetzt; neue Nullbeitraege im Remote-Pfad separat klaeren.

Verbindungsbindung, Sandboxidentitaet und CHF werden vor dem Schreiben geprueft.
Ausfuehrung braucht zusaetzlich invoices.send und bexio.sync, nicht nur lokale
Bearbeitungsrechte. Vorlage und echte Faelle bleiben getrennt. Status running
wird vor POST dauerhaft gespeichert. Unklares Ergebnis niemals erneut senden:
GET-Abgleich, dann lokaler Abschluss samt Hauptmannschaft und Audit. Bei lokaler
Quellenabweichung oder Rechteentzug bleibt die Remote-Bestaetigung erhalten;
keine falsche Behauptung eines globalen Rollbacks.

Ein offener Auftrag blockiert neue Entscheidungen und Finanzfolgeaktionen.
Der Dialog bietet fuer passende bereits ausgefuehrte Auftraege einen separaten
Ergebnisabgleich; er versendet keinen neuen POST. Noch nicht ausgefuehrte oder
fachlich konfliktbehaftete Auftraege brauchen einen kontrollierten Operatorlauf,
keine zweite Rechnung. Der urspruengliche Versandpayload bleibt unveraendert;
spaetere Freigabe-/Statuspruefungen verwenden die nachgewiesene letzte Anpassung
als rein lesende Projektion mit aktuellem Betrag und Position.

Operatorwerkzeug (immer derselbe berechtigte persoenliche Actor des Auftrags,
kein neues Profil oder Servicekonto dafuer anlegen):

```text
php artisan clubunio:reconcile-contribution-adjustment <tenant> <actor> <operation>
```

Standard fuehrt ausschliesslich den Provider-Ergebnisabgleich aus, keinen
neuen POST. Nur bei nachweislich noch ungesendetem pending-Auftrag kann nach
Pruefung von Auftrag/Quellen ausdruecklich --execute-pending verwendet werden.
running/uncertain werden auch mit diesem Schalter niemals blind erneut gesendet.
Sandboxtarget, Schalter, Allowlist und frische Fachrechte gelten weiterhin.

Schalter in config/clubunio-contribution-adjustments.php:

```ini
CLUBUNIO_CONTRIBUTION_ADJUSTMENTS_ENABLED=false
CLUBUNIO_CONTRIBUTION_ADJUSTMENTS_TENANT_IDS=
```

Standard ist gesperrt; Allowlist leer. sandbox_only ist fest true und darf nicht
zum Umgehen des Sandboxnachweises veraendert werden. In diesem Auftrag keine
Env-Aenderung oder externe Aktivierung. Neue Quellen allein aktivieren nichts.

## Migration und Auslieferung

Zunaechst lokale Umsetzung und synthetische Abnahme; keine DEV-/Stage-/PROD-
Auslieferung oder Bestandskorrektur durch diese Dokumentation. Bestehende
Migration2026_11_30_020030 samt Hauptmannschafts-/Tariftabellen bleibt Grundlage.
Neue additive Migration2026_12_01_050010_contribution_bexio_adjustments:
Auftrags-/Ereignistabelle, mandanten- und rechnungsgebundene Fremdschluessel,
Idempotenz und eindeutiger offener Auftrag pro Rechnung. Owner-DDL separat
ausfuehren. Runtime nur SELECT/INSERT/UPDATE auf Auftraege, SELECT/INSERT auf
Ereignisse und USAGE/SELECT auf die zugehoerigen Identity-Sequenzen; kein DELETE,
kein PUBLIC und keine DDL-Rechte. Ereignisse nach Moeglichkeit append-only.
Schemaqualifizierung und vorhandene zusammengesetzte Schluessel nativ pruefen.

Keine nachtraegliche Aenderung des alten Migrationsledgers oder von Rechnungen
beim Ausrollen. Instanzgebundene Auth-/Schema-/Betriebsvarianten erhalten.

Vor spaeterer freigegebener Auslieferung verschluesselt sichern und exakten
Quell-/Schemaabgleich ausfuehren. Erste Sandbox-Abnahme mit rein synthetischen
Mitgliedern, mindestens zwei Mannschaften, verschiedenen Tarifen und einer
bestehenden Entwurfsrechnung. Einen externen Schreibtest separat freigeben.

Pflichtfaelle: Einzel- und Saisonlauf, zwei Teams ohne Vorbelegung, gespeicherte
Hauptmannschaft, Familie/Ehren/Frei, bestehender Beitrag mit anderer Berechnung,
Behalten ohne Rechnungswrite, stale Kontext, fremder Mandant, widerrufene Rechte,
schreibgeschuetztes Profil/Simulation und gesperrter/unbekannter Providerstatus.
DE/EN, Desktop und Mobile gemeinsam pruefen. Anbieter-/Geraeteabnahme separat
von lokalen Fixtures ausweisen; keine pauschale Gesamtfreigabe.

Rueckweg: neue Dialogquellen gezielt zuruecknehmen und Remote-Feature sperren.
Auftrags-/Ereignistabellen und belegte lokale Aenderungen erhalten; keine
down-Migration und kein pauschaler DB-Restore. Vor einem Code-Rueckweg muessen
offene Remote-Auftraege abgeglichen oder dokumentiert kontrolliert gesperrt
werden. Aktuelle Dispatch-Projektion fuer schon akzeptierte Aenderungen nicht
blind entfernen: sonst wuerden spaetere Finanzpruefungen wieder alte Betraege
erwarten. Stage/PROD brauchen eigene Freigabe und Sicherungs-/Konfigurationsplaene.

## Lokaler Pruefstand am 01.12.2026

Gemeinsamer synthetischer Nachlauf: 240 Tests, 2121 Assertions, keine Fehler;
27 bestehende native PostgreSQL-Bexiofaelle uebersprungen, somit 213 ausgefuehrte
Tests. Enthalten sind Beitragsbasis, Entscheidungsservice, Filament-/Livewire-
Dialoge, lokale Rechnungsanpassung, Remote-Saga, HTTP-Vertrag, nachgelagerte
Dispatch-Projektion, Operatorbefehl und bestehender Bexio-Versand.
Sprachkataloge DE/EN und Platzhalter sowie gezielte PHP-Formatpruefung bestanden.

Alle Providerantworten in diesen Tests sind synthetisch. Keine echten
Bexio-Aufrufe, Buchungen, Migrationen auf Instanzdatenbanken oder Auslieferungen.
Die neue DDL einschliesslich Runtime-Grants, Parallelitaet und Fremdschluesseln
muss noch nativ auf PostgreSQL geprueft werden. Angemeldete Sichtpruefung auf
Desktop/Mobile und echter Sandbox-Roundtrip bleiben ausdruecklich offen.
