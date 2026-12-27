# ClubUnio · Zentrale Anleitungen und Modulhilfe

## Redaktion

Die [Plattformredaktion](https://app.clubunio.com/platform/support?tab=knowledge&library_surface=web&library_lang=de&guide_key=login#library)
führt die öffentlichen Anleitungen unter **Support → Wissen → Anleitungen für Web und App**.
Kanal und Sprache wählen, Anleitung öffnen, die einzelnen Schritte und Hinweise
bearbeiten und den Entwurf speichern. Die übrigen drei Kombinationen aus
Sprache und Kanal bleiben unabhängig. Die bisherige Veröffentlichung ist
bis zur Ablösung sichtbar. Der Vergleich steht über der neuen Fassung.

Die Autorin oder der Autor reicht den Entwurf zur Prüfung ein. Eine zweite
berechtigte Person prüft ihn, gibt ihn frei und veröffentlicht ihn. Bei
Korrekturbedarf die eingereichte Fassung zurückziehen und einen neuen Entwurf
erstellen. Nur das Plattformkonto mit gültiger Keycloak-MFA-Sitzung und
eindeutiger Zuordnung hat Zugang. Auf DEV und PROD fehlt noch die zweite
persönliche Zuordnung. Es wurden keine zusätzlichen Konten eingerichtet.

Die Redaktion betrifft ausschliesslich bereits öffentliche Anleitungen.
Keine Vereins-, Personen- oder Ticketdaten eintragen. Die sechs geschützten
SV-Sissach-Fassungen bleiben in der separaten Vereinsredaktion. Geänderte
Texte blenden die bisherigen Illustrationen aus, damit Bild und Anleitung
einander nicht widersprechen. Die bisherigen statischen FAQ-Kurztexte
bleiben eigenständig. Die bisherigen Bilddateien bleiben öffentlich abrufbar.

## Bestand und Verweise

- [Web](https://app.clubunio.com/help?tab=knowledge&surface=web) hat 82,
  [App](https://app.clubunio.com/help?tab=knowledge&surface=app) 46 Anleitungen.
  DE und EN ergeben 256 Sprachfassungen mit 908 Schritten. Die
  [Übernahme](owner-support-pilot/library-data/seed.php) bewahrt Schlüssel,
  Reihenfolge, Texte und Hinweise der bereits veröffentlichten Revision 1.
- Die Tabelle `clubunio.help_library` ist die redaktionelle Quelle. Die Dateien
  dienen als migrationsfähiger Ausgangsstand und als Referenz für Medien.
  Pro Sprache, Kanal und Schlüssel gibt es höchstens eine Veröffentlichung
  und eine offene Überarbeitung. Der Rückzug sperrt die Anleitung in der
  Liste, Suche und Kontextauswahl. Es gibt dann keinen Dateiersatz.
- 198 benannte GET-Routen verweisen auf 58 Webthemen. Die Hilfe übergibt
  keine Objektkennungen oder Formularwerte. Ohne passendes Thema bleibt
  der allgemeine Support verfügbar. Die App-API liefert in `module_help`
  für 17 Module geordnete Schlüssel aus dem jeweils sichtbaren Ergebnis
  von `faq`. Der Index erteilt keine Modulrechte. Kein Store-Release.
- Für die fachliche Abnahme mit zwei Personen auf Stage einen Entwurf
  speichern, den bisherigen Stand als Gast prüfen, Eigenfreigabe ablehnen,
  die zweite Person vergleichen lassen und nur fachlich geprüfte Texte
  veröffentlichen. Sprachwechsel, Direktlink, Suche und Rückzug nachprüfen.

Der [Flutter-Quellstand](https://github.com/davide-peixoto/clubunio_mobile/commit/4238bab1ee745ffb5d3ded81f54e79e693052726)
verknüpft die verfügbaren Bereiche des aktuellen Vereins mit der Antwort
der App-API. Der Filter im Wissenstab nutzt vorhandene übersetzte Modultitel.
Alle 227 versionierten Testdateien ergaben zusammen 1’538 bestandene Tests
und einen optionalen Skip. Die Analyse aller 524 versionierten Dart-Dateien
war grün. Ein separater unversionierter Spesenentwurf verursachte beim
Arbeitsordnerlauf vier Timeouts und eine Analysewarnung. Er ist im Commit
nicht enthalten. Installierte Apps benötigen einen neuen Build für den Filter.

## Technische Abnahme vom 26.12.2026

Die DEV-Sicherung vor dem Abgleich liegt auf dem Pi unter
`/root/clubunio-releases/owner-library-data-20261226`. Auf DEV fehlten
68 PNG-Dateien. Sechs weitere und acht Sprachdateien wichen ab. Nach dem
Abgleich mit Stage und PROD stimmten alle 272 Prüfsummen überein.
Auf DEV und Stage liefen die [Migration und Aktivierung](owner-support-pilot/library-release/README.md)
zunächst mit SQL-Rollback, danach mit beidseitigem Mengenvergleich. In vier
separaten zurückgerollten Transaktionen pro Testinstanz verschwand die
Login-Anleitung aus Katalog und Suche und war anschliessend wieder sichtbar.

Der Offline-Test verwendet zwei synthetische Identitäten für Freigabe,
Konflikte, Sprachtrennung, Veröffentlichung und Widerruf. Die öffentlichen
HTTPS-Tests verwenden keine persönlichen Sitzungen. Eine manuelle Abnahme
mit zwei echten Konten oder auf einem Mobilgerät steht aus.

| Nachweis | Wert |
| --- | --- |
| Backend-Commit | `d6d564ff9675e47960501a9db0802c33751073b7` |
| Release | `530ec7df156d4ee8a79d90fb1b0ed1b0` |
| Plan SHA-256 | `94f2841c0df3ce8b81d82448e7a7a2bb7d158c5dbbbb826f76cecb48355bbda0` |
| Schema SHA-256 | `94d2f77e9cc751cf0ea9644bb0e052565c8fb747534d15629f2f828a98f796f8` |
| Gate | `inspect-fc28ef4a5e8b468f924f01a7ad6442e8`, `check-b36af405c9f549beb889ea26c3ec56c4`, `apply-5405071c1d3f41c3bd6c8bf6e3cf824c` |

Die Backend-Regression für diesen Commit bestand mit 3’075 erfolgreichen
Tests und 163’714 Assertions. 1’297 Tests wurden im Offline-Modus übersprungen.
Alle drei GitHub-Prüfungen waren vor der Aktivierung grün. Die letzte Probe
vor der Aktivierung bestand mit 376 Prüfungen ohne Änderungen an bestehenden
Tabellen oder Abweichungen von der bisherigen Runtime. Das Gate bestätigte
`activated`. Der private Beleg liegt unter
`/root/clubunio-svs-production/release-checks/<Release-ID>/<Gate-Lauf>/`.

Alle drei Instanzen bestanden je 269 öffentliche HTTPS-Prüfungen inklusive
256 Bildhashes. Der zusätzliche Vergleich bestätigte die Skriptfassung,
Direktlinks und die Weiterleitung an die Plattformanmeldung. Die native
Leseprobe verglich je Instanz 256 Fassungen mit der vorherigen Implementierung,
256 Illustrationen, acht Bildschirmbeispiele, 16 Suchabfragen und die vier
Redaktionsansichten. Das neue Schema ergänzt nur die Anleitungstabelle mit
elf Spalten, elf Constraints und drei Indizes.

## Rückweg

Einzelne Fassungen über die Redaktion zurückziehen. Bei einer offenen
Überarbeitung zuerst diese abschliessen oder zurückziehen. Den letzten
gültigen Text über eine neue, separat geprüfte Fassung wiederherstellen.
Bei technischen Fehlern die Tabelle und die Versionshistorie erhalten.
Vor einem Software-Rollback zurückgezogene Schlüssel gegen den alten
Dateikatalog abgleichen und sperren. Die acht Vorgänger und fünf neuen
Dateien anhand von Manifest und `before/` prüfen. In PROD jede Rücknahme
über einen neuen versiegelten Plan und das Release-Gate durchführen.
