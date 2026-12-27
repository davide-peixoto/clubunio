# SV Sissach · Vereinswissen und Support-Assistent

26.12.2026 · [Roadmap](CLUBUNIO-ROADMAP.md) · [Inhalte](owner-support-pilot/guides/guides.json) · [Releaseverfahren](owner-support-pilot/kb-prod/README.md)

## Umfang und Freigabe

Die erste Ausgabe umfasst drei Anleitungen in Deutsch und Englisch.
Die Vereinsadministration und die Geschäftsstelle finden sie unter «Hilfe &
Support» → «Wissen». In dieser Stufe ist die neue Redaktion auf SV Sissach
begrenzt. Die drei Instanzen verwenden eigene Datenbanken und Vereins-IDs.
Die Artikel und Kategorien werden in ClubUnio gepflegt. Das separate Frappe
Wiki mit internen Entwürfen bleibt auf dem Test-Pi.

| Kategorie | Anleitung | Beispiel für den Assistenten |
| --- | --- | --- |
| Vereinstickets | Ein Ticket der Geschäftsstelle zuweisen | Wie kann ich ein Ticket der Geschäftsstelle zuweisen? |
| Vereinstickets | Eine interne Notiz im Vereinsticket hinterlegen | Wie hinterlege ich eine interne Notiz? |
| ClubUnio-Support | Eine Rückfrage von ClubUnio beantworten | Wie beantworte ich eine Rückfrage von ClubUnio? |

Der Auftraggeber hat nach Vorlage der sechs Sprachfassungen ausdrücklich
«Alle drei Anleitungen in DE/EN freigeben» bestätigt. Die [Erstausgabe](owner-support-pilot/knowledge-seed.py)
ist an den SHA-256 des Textpakets gebunden. Sie hat eine eigene Release-Referenz
und verwendet keine persönliche Konto-ID. Die Anwendung darf diese Referenz
nicht selbst vergeben. Auf DEV wurden die zuerst vorgemerkten Texte nach
Einzelvergleich aktiviert. Auf Stage wurde die freigegebene Fassung direkt
installiert. Nächster fachlicher Prüftermin ist der 26.03.2027 oder früher
bei Änderungen an den beschriebenen Funktionen.

## Weitere Artikel erstellen

1. Als zugeordnete Plattformperson über Keycloak mit MFA anmelden und in
   «Support» → «Wissen» den Abschnitt «Vereinsanleitungen» öffnen.
2. Sprache auswählen und bei Bedarf eine Kategorie anlegen. Kategorien und
   Artikel der anderen Sprache bleiben unabhängig. Es gibt keinen automatischen
   Rückgriff auf Texte einer anderen Sprache.
3. Artikel mit Kategorie, Titel und Text als Entwurf speichern und einreichen.
   Änderungen erhalten eine neue Versionsnummer. Die letzte veröffentlichte
   Fassung bleibt bis zur Ablösung oder Rücknahme sichtbar.
4. Eine andere berechtigte Person prüft die Fassung und veröffentlicht sie.
   Danach steht sie im Vereinswissen und bei passenden Fragen im Assistenten
   zur Verfügung. Bei «Zurückziehen» entfallen beide Verwendungen. Zurückgezogene
   Fassungen bleiben für die Nachvollziehbarkeit gespeichert.
5. Für reguläre Veröffentlichungen braucht es auf DEV und PROD noch eine
   zweite persönlich zugeordnete Redaktionsperson. Stage hat zwei Zuordnungen.
   Die Freigabe der Erstausgabe gilt ausschliesslich für die geprüften Texte.

## Suche und Trennung

Die lokale Suche vergleicht die Frage mit Titel, Kategorie und Text
veröffentlichter Artikel desselben Vereins und derselben Sprache. Bei einem
eindeutigen Treffer gibt der Assistent den geprüften Wortlaut mit Quelle,
Versionsnummer und Link aus. Dabei wird kein Text an externe Modelle gesendet.
Bei fehlendem oder mehrdeutigem Treffer bleibt der bisherige Hilfeweg bestehen.
Auf DEV und Stage kann zusätzlich die ältere freigegebene Wiki-Vereinsvorlage
berücksichtigt werden. Interne Wiki-Entwürfe und Ticketdaten werden nicht indexiert.

## Abnahme

- [DEV 4](https://dev-clubunio.svsissach.ch/support/club/4?tab=knowledge) und
  [Stage 3](https://stage-clubunio.svsissach.ch/support/club/3?tab=knowledge).
  Pro Ziel vier lokalisierte Kategorieeinträge und sechs veröffentlichte
  Sprachfassungen. Die sechs Beispielfragen je Ziel lieferten die passenden
  Antworten über den nativen Support-Controller. Die temporären Testkonten,
  Entwurfs- und Rücknahmeproben wurden zurückgerollt.
- Der Funktionstest umfasst Kategorien, Entwurf, Versionswechsel,
  Selbstfreigabesperre, Veröffentlichung, Entzug, Sprach- und Mandantentrennung.
  Es gab keinen persönlichen Browserdurchlauf mit MFA.
- Code-Commit `f14a923e0275e7dfc91efd062e1534ad5c5929cc`. Der isolierte
  Offline-Lauf bestand mit 3’070 Tests und 163’046 Assertions. 1’297 Tests
  waren im Offline-Profil ausgenommen. Die Sprachprüfung umfasste 3’093 Schlüssel.

## PROD-Release

Am 26.12.2026 wurde die Vereinshilfe für SV Sissach (ID 12) auf PROD
aktiviert. [Redaktion](https://app.clubunio.com/platform/support?tab=knowledge) ·
[Vereinswissen](https://app.clubunio.com/support/club/12?tab=knowledge).
Der Umfang beschränkt sich auf die neue ClubUnio-Wissensbasis und den
Assistenten. Das Test-ERP, die Aufgabenplanung, die Pilotzuweisungen und
der externe Frappe-Wiki-Zugriff wurden nicht übernommen.

| Nachweis | Wert |
| --- | --- |
| Release-ID | `95e13484ae5b4dd79b1aa3a72afa0fa9` |
| Versiegelter Plan SHA-256 | `3fb6875d2aee37237494082dfd4d922fb03f2c2b855d892585cecec4fd2a7292` |
| Schema SHA-256 | `ccb645dc5cd2ff791581e5b65fc9da1a0eadc30ce786a20f56be182608a3df77` |
| Gate | `inspect-ae371e7b57e44d4997b01f6873204cb7`, `check-ef22e429c3e4471b80ee7dd84fef340c`, `apply-715075e1fb474dd9a84ad719038d43d9` |

Die drei GitHub-Prüfungen bestanden vor dem Rollout. Der Wrapper prüfte
frische Wiederherstellungen und die geschützte Runtime. Alle 374
Bestandstabellen blieben im Abgleich unverändert. Der Status lautete
`activated`. Der private Nachweis liegt in der jeweiligen Gate-Ablage unter
`/root/clubunio-svs-production/release-checks/<Release-ID>/<Gate-Lauf>/`.
Die erneute native Leseprüfung bestätigte sechs veröffentlichte Fassungen
und 18 Ausschlüsse. Alle sechs Beispielfragen lieferten auf PROD den jeweils
passenden Titel und Version 1. HTTPS lieferte für Health und das hashgleiche
JavaScript 200, für die anonyme Vereinshilfe 401 und für die Redaktion eine
Weiterleitung zur Plattformanmeldung.

## Betrieb und Rücknahme

Die [Pilotinstallation](owner-support-pilot/knowledge-release.py) prüft
den Vorgänger `e988b20b`. Der [Anwendungstest](owner-support-pilot/knowledge-check.php)
ist für den unveränderten Ausgangsbestand gedacht. Das [Schema](owner-support-pilot/knowledge.sql)
ergänzt zwei Tabellen, drei Fachindizes und eingeschränkte Laufzeitrechte.
Bei fachlichen Problemen die betroffenen Anleitungen im Portal zurückziehen.
Für ein Software-Rollback die neun Dateihashes des jeweiligen Manifests
prüfen, vier Vorgänger wiederherstellen und fünf neue Dateien nur bei
Übereinstimmung entfernen. Beide Tabellen und die Freigabehistorie erhalten.
Auf PROD ausschliesslich den geprüften Releaseweg verwenden.
