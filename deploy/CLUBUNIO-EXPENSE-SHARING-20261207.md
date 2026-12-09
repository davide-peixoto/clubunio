# Geteilte Belege und vereinsweite SFV-Spesenprüfung

Betreiberauftrag 07.12.2026: vollständig umsetzen, nach erfolgreichen vollständigen
Tests bis PROD ausliefern. Native Storeveröffentlichung ist kein Bestandteil
dieses Auftrags; iOS-Gerätebuild bleibt am Mac.

## Fachlicher Vertrag

Ein reguläres SFV-Spiel darf je Verein genau eine aktive Schiedsrichterposition
und eine aktive Dresswäscheposition haben. Die Regel gilt über alle Spesenbelege,
Trainer und Staffkonten hinweg. Entscheidend ist die externe SFV-Spielnummer,
nicht Name, Datum, Belegnummer oder erfassendes Konto. Die zwei Kategorien
sind unabhängig. Offene, eingereichte, freigegebene und bezahlte Belege belegen
den Schlüssel weiterhin. Endgültiges Ablehnen bzw. Deaktivieren gibt ihn frei;
Wiedereröffnen und Reaktivieren müssen ihn atomar neu erwerben.

Ein Spiel wird aus dem berechtigten Team-/Saisonkontext gewählt. Unbekannte,
vereinsfremde und nicht passende Spielnummern werden abgelehnt. Turniere und
andere Anlässe benötigen eine ausdrückliche Ausnahme mit Anlassbezeichnung und
Begründung (mindestens zehn Zeichen); diese Angaben bleiben im Prüfprozess
sichtbar. Einmalige Ausnahmen werden nicht anhand von Freitext automatisch
angenommen. Bestehende Positionen bleiben unverändert und werden nicht geraten
oder nachträglich automatisch einem Spiel zugewiesen. Materielle Änderungen
und die Einreichung benötigen die neue Zuordnung; reine Dateipflege bleibt möglich.

Spesentypen haben die explizite semantische Kategorie `referee`/`laundry`.
Bestehende eindeutig bekannte SV-Sissach-Typen werden über freigegebene
Legacy-ID bzw. `amount_source=team_laundry` klassifiziert, fremde Typnamen nicht.
Neue bzw. andere Vereine pflegen die Kategorie in der Spesentypverwaltung.

Die Serviceprüfung hält eine Vereinssperre. Die zusätzliche Tabelle
`expense_match_claims` erzwingt UNIQUE(Verein, SFV-Spielnummer, Kategorie).
PostgreSQL-Trigger halten Ansprüche bei Positions-, Beleg- und Statusänderungen
nach; konkurrierende Transaktionen können den Schutz nicht umgehen. Keine
Bankzahlung, externe Buchhaltungsübertragung oder Änderung an SFV-Quelldaten.

## Teilen-Wizard

Android empfängt PDF, Bilder, explizit geteilten Text/HTML und exportierte EML.
Die App führt durch Verein, vorhandenen offenen oder neuen Spesenbeleg und
neue Position. Vereinsbuilds behalten ihre feste Vereinsbindung. Core bietet
bei mehreren Vereinen eine ausdrückliche Auswahl. Noch vor dem ersten Upload
wird der Entwurf an Origin, Konto und Verein gebunden. Ein Wechsel übernimmt
keine fremden Entwürfe oder bereits hochgeladenen Belege.

Eine Mail braucht keinen Anhang: sichtbarer Text wird mit vorhandenen Quell-
Kopfzeilen als PDF erzeugt. HTML wird in Text umgewandelt; Skripte, versteckte
Inhalte und externe Ressourcen werden entfernt. Keine Mailbox-Anmeldung und
kein Abruf geteilter URLs. Quelle/Absender sind unbestätigte Benutzerangaben.
Betrag, Spieldatum, Spielnummer, Schiedsrichter und Bezahler sind unverbindliche
Vorschläge; unklare Beträge/IDs werden nicht geraten. Die bekannte Spielnummer
wird vor dem Speichern serverseitig erneut geprüft. Bestehende asynchrone
OCR/KI-Kosten-, Einwilligungs- und Herkunftsprüfungen bleiben erhalten.

Die App-Beleganalyse ist zusätzlich an die bereits vorhandene zentrale,
verifizierte OpenAI-Verbindung des Vereins angeschlossen. Importierte alte
OpenAI-Parameter sind vorhanden; die vorherige Azure-only-Anbindung war die
eigentliche Lücke. Neue v2-Clients verwenden die freigegebene Vereinsverbindung
mit lokalem202-Worker, einmaligem kostenpflichtigem Versuch und zentralem Budget,
ohne die alten Parameter aus der Quarantäne zu nehmen. Azure bleibt separat
verwendbar. [Anbieter-, Einwilligungs- und Kostenvertrag](CLUBUNIO-MOBILE-EXPENSE-OCR.md).

Bilder werden vor Upload neu kodiert, von Metadaten befreit und verkleinert;
PDFs werden unverändert geprüft. Jede Datei wird einzeln einer Position
zugeordnet; weitere Dateien werden nicht still verworfen. Stabile Client- und
Auftragsschlüssel überstehen App-Neustart, Timeout und Wiederholung. Bereits
gespeicherte Quellen werden nach aktueller Rechteprüfung als gespeichert erkannt.

Privater Geräteposteingang: höchstens acht Lieferungen/fünf Dateien pro Lieferung,
64 MiB, 48 Stunden ab Eingang. Bilder vor Verarbeitung maximal20 MiB, andere
Dateien5 MiB. Serverbelege maximal5 MiB, Virenscan zwingend, verschlüsselte
Zwischenablage24 Stunden, begrenztes Vereinskonto-Kontingent. Source-Kind und
Source-SHA sind serverseitige Metadaten, keine vom Dateinamen abgeleitete Freigabe.

iOS verwendet eine echte Share Extension mit eigener App Group je Kennung.
Die öffentliche Apple-API erlaubt dieser Erweiterung keinen automatischen
Start der Haupt-App. Die Erweiterung bestätigt das sichere Vormerken und bittet
zum Öffnen der App; dort startet der Wizard. Apple Mail stellt nicht immer den
ganzen Mailtext zum Teilen bereit: alternativ den Text teilen/einfügen oder
Drucken → PDF-Vorschau → Teilen nutzen. Mac-Provisionierung, Geräteschritte
und Abnahmegrenzen: `mobile/docs/EXPENSE-SHARING-NATIVE.md`.

## API

Persönlicher, frisch authentifizierter Kontext `api/mobile/v1/clubs/{tenant}`:

* `GET expenses/matches?expense_id=…&q=…&limit=30`: berechtigte Spiele mit
  `sfv_match_id`, `label`, `date`, `team_season_id` und Belegtstatus pro Kategorie;
  keine Namen/Belege anderer Trainer.
* `POST expenses/shared-receipts`: UUID `client_id`, `kind=text|html|eml|file`,
  `text` bzw. Multipart-`file`, optional `subject/from/sent_at`. Liefert den
  bestehenden Belegvertrag plus `sourceKind/sourceSha256/suggestion` und bei
  gespeichertem Beleg `boundExpenseId/boundLineId` nach aktueller Zugriffskontrolle.
* Positionsschreiben ergänzt `sfv_match_id` oder die drei `match_exception_*`
  Angaben. Maschinenfehler `expense_match_required`, `expense_match_duplicate`
  und `expense_match_unavailable` bleiben von übersetzten Feldmeldungen getrennt.

## Tests und Freigabe

Gezielte Offline-Abnahme zunächst24 Tests/100 Assertions grün: MIME/HTML/PDF,
Mehrdeutigkeit, Wiederholung und Fälschungsversuche, Rechteentzug, Scannerfehler,
Anspruchsfreigabe und teamübergreifende Doppelprüfung. Dieser Einzelstand ersetzt
keine vollständige Push- oder native Releaseprüfung.

Nach Anschluss der zentralen OpenAI-Verbindung:32 gezielte Tests/149 Assertions;
zusätzlicher Gateway-/KI-/Clubhaus-Kompatibilitätslauf60 Tests/351 Assertions,
vollständige DE/EN-Prüfung und zwölf Release-Vertragsprüfungen grün. Diese
Prüfungen verwenden synthetische Quellen und abgefangene Anbieteranfragen;
echte Anbieteraufrufe werden nur ausdrücklich begrenzt mit synthetischen
DEV-Belegen geprüft, ohne automatische Wiederholung.
Der CLI-Prüfhelfer ist auf DEV, die tatsächliche App-Datenbankrolle, einen
berechtigten Operator, ein begrenztes vorhandenes Budget und eine vorgegebene
UUID beschränkt. Er erfasst tatsächliche KI-Kosten, erzeugt keinen Spesenbeleg
und sendet ausschließlich einen synthetischen Prüfbeleg.

Releasehelfer: `tools/build-expense-share-release.py`,
`tools/expense-share-release.py`, `deploy/expense-share-{copy,install}.py`.
Nur geprüfte eigene Dateien werden mit nativen Vorherständen zusammengeführt;
Konfiguration, Versandregeln und fremde Änderungen bleiben erhalten. Native
DDL-/Parallelitätsprüfung zunächst auf isolierter frischer Kopie, danach DEV,
Stage und PROD über den verbindlichen SV-Sissach-Releasevertrag. PROD-`inspect`
prüft exakt zwölf neue Spalten, eine Migration und ausschließlich additive
Schemaobjekte, bevor `seal/apply` erlaubt ist. Bereinigte Releasebelege werden
unter `deploy/evidence/expense-share-20261207/` nachgeführt.

## Auslieferung und Abschlussnachweise (08.12.2026)

DEV, Stage und PROD verwenden den geprüften Backendstand
`47a045f5d72b2a40da563f42df52acc6c7c55b1c` mit38 eigenen Dateien. Private
Konfiguration, bestehende Versandregeln und fremde Änderungen blieben erhalten.
Alle drei Healthchecks liefern200; neue Spiele-/Belegschnittstellen ohne
Anmeldung401. Die vollständige isolierte Offlineprüfung bestand2866 Tests /
155049 Assertions;1296 unveränderte native Opt-in-Skips werden durch die
separaten nativen Nachweise ergänzt. DE/EN3092 Schlüssel,13 Release-Vertragstests
und beide GitHub-Prüfungen desselben Commits grün.

Frische native Stage-/PROD-Kopien bestanden jeweils38 Prüfungen mit neun
gebundenen Runtimequellen, ohne echte Anbieteranfragen oder Versand. Alle
Originalspalten von Spesen, Positionen, Belegentwürfen und SFV-Spielcache blieben
unverändert. PROD:500 Belege,3884 Positionen,242 Spiele; Stage:966 Belege,
7666 Positionen,0 Spiele. Die leere Stage-SFV-Liste stammt aus weiterhin
inaktiven importierten Providereinstellungen; dieses Release aktiviert keine
zusätzlichen Importjobs. Für reguläre Spiele bleibt ein bekannter SFV-Eintrag
Pflicht; die begründete Turnier-/Andere-Ausnahme ist kein stiller Ersatzimport.

PROD wurde ausschließlich durch den bestehenden SVS-Vertragswrapper aktiviert:
Release`0e0fd4ea0eb44d6a9335640502993c81`, Migration199, versiegeltes Schema
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`.
Erneuter Delta-/Wiederholungs-/Fachdatenerhaltungstest vor Liveaktion; kein
zusätzlicher Live-Datenimport durch das Release. Nachweis: [Aktivierung](evidence/expense-share-20261207/prod-apply.json)
und [Instanzbelege](evidence/expense-share-20261207/release.json).

Der abschließende echte DEV-Test bestand mit dem vorhandenen Vereinszugang:
CHF42.30, ISO-Datum2026-12-07, SFV123456, genau eine Responses-Anfrage und eine
bestätigte Dateilöschung; keine Spese angelegt. Zwei vorherige ausdrücklich
begrenzte Diagnoseaufträge fanden eine Formatabweichung beim Schweizer Datum.
Die korrigierte, kalendergeprüfte Umwandlung ist zusätzlich ohne Anbieteraufruf
mit der beobachteten synthetischen Antwort getestet. Alle drei Testaufträge
bleiben im Kostenjournal (51+50+55 Mikro-USD); keine automatische Wiederholung.
[Ursache und Korrektur](CLUBUNIO-EXPENSE-OCR-DATE-COMPATIBILITY-20261208.md),
[finale Anbieterabnahme](evidence/expense-share-20261207/dev-openai-final.json).
Der Verwaltungsweg zum Speichern der Kategorie wurde ebenfalls berichtigt und
mit echten Katalog-/Audit-Schreibregressionen geprüft.

Mobile: ursprüngliche vollständige Abnahme`7cbcd60` mit1483 bestandenen Tests,
einem bestehenden Skip, Analyse, fünf Katalogen und26 Pythonprüfungen (ein
bestehender Skip). Android-Compilerproben und isolierte native Übergabeprüfung
von Text, HTML, PNG/PDF sowie Wiederaufnahme/Trennung für Core und SVS-Test
beziehen sich auf den funktionalen Stand`d69fac1`; es waren keine Release-
oder Firebase-Artefakte. [Native Übergabeabnahme](evidence/expense-share-20261207/android-intake-smoke.json).
Die zusätzliche Integration`5c7bc4ba0d4d5028cb6089c10e5411b232ab4849` führt genau
diese Wiederaufnahmekorrektur auf den inzwischen aktuellen App-Branch zurück;
der Geräteschutz und sämtliche bisherigen Sprachwerte bleiben erhalten.
Die verbindliche vollständige Analyse-/Sprach-/Testsuite läuft vor dem Push
gegen exakt diesen Commit; [Commit-Checks](https://github.com/davide-peixoto/clubunio_mobile/commit/5c7bc4ba0d4d5028cb6089c10e5411b232ab4849/checks)
und `mobile/docs/EXPENSE-SHARE-INTEGRATION-20261208.md` dokumentieren den
separaten App-Nachweis.

Für Wizard und Pflichtauswahl ist ein neuer App-Build erforderlich; ältere
Clients ohne Spielauswahl umgehen die Pflichtprüfung nicht. Signierter iOS-
Build mit App Groups/Share Extension, authentifizierter vollständiger
Geräteprozess und echter Mail-Teilen-Dialog bleiben am Mac/iPhone abzunehmen.
Die Android-Prüfung vor Login ersetzt diese Geräteabnahme nicht. Die native
UI-/Fachlogik wird vollständig getestet, aber keine Storeveröffentlichung oder
PROD-Katalogänderung behauptet. PROD-Updatekatalog erst nach tatsächlicher
Store-Verfügbarkeit aktualisieren. Temporäre eigene Emulatorartefakte sind
ignoriert lokal erhalten; der Testemulator ist beendet, bestehende Geräte
blieben unverändert.
