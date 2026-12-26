# Artikelvorschläge und Antworten mit Quellen · 26.12.2026

## Anwendung

Im Vereinsbereich unter **Support → Neues Ticket** genügt ein Betreff wie
«Wie reserviere ich einen Bus?». Die Weboberfläche sucht ab vier Zeichen
nach einer Schreibpause von 650 Millisekunden. Sie zeigt bis zu drei
Anleitungen in einem neuen Tab verlinkt an. Der Entwurf bleibt erhalten.
Die Vorschläge sind optional. Ein Fehler oder eine erfolglose Suche blockiert
das Absenden des Tickets nicht. Die Suche legt weder Tickets noch Antworten an.

Der [Assistent](https://app.clubunio.com/help?tab=assistant) beantwortet
auch Fragen wie «Wie übersetze ich eine Nachricht im Chat?». Bei passenden
Anleitungen nennt er Titel, Kanal und Revision. Im Web öffnet die Quelle
die Anleitung. Bei «Wie weiter?» oder «What next?» liest er den aktuellen
Veröffentlichungsstand für den zuletzt referenzierten Schlüssel erneut.
Wenn die Fassung zurückgezogen wurde und keine neue veröffentlicht ist,
verweist er auf den Support.

Die [Flutter-Änderung](https://github.com/davide-peixoto/clubunio_mobile/commit/b54cbf3f95f3380911a7b71f1ecb084447844414)
ist in Mobile `main` enthalten. Beim Erstellen eines Tickets startet die
Schaltfläche «Artikel suchen» die Suche. Die Vorschläge öffnen ihre
Einleitung direkt im Dialog. Der Assistent nennt die Quelle. Ein neuer
Build aus diesem Commit oder neuer ist erforderlich. Die vorbereiteten
Buildnummern 38 und 58 sind unverändert. Keine Signierung oder Verteilung.

## Such- und KI-Verhalten

- `operation=suggest` verarbeitet nur den Betreff als `body` mit maximal
  160 Zeichen und den bevorzugten Kanal. Die Vorschau übermittelt weder
  Nachricht noch Dateien oder Diagnoseinhalt. Die Weboberfläche begrenzt
  die Suche auf sechs Anfragen je Minute und Formular. Geöffnete Entwürfe
  ignorieren überholte Suchergebnisse.
- `operation=ask` akzeptiert eine Frage mit maximal 500 Zeichen und bei
  Rückfragen `previous_guide` als Kanal und Schlüssel. Bereits berechtigte
  Vereinsantworten und exakt angefragte zugängliche Artikel haben Vorrang.
  Die gemeinsame Suche greift nur auf veröffentlichte Fassungen der
  aktuellen Sprache in `help_library` zu. Es gibt keinen Hintergrundindex.
- Der lokale Abgleich gewichtet Titel, Synonyme, seltene Begriffe und
  unterstützende Details in Schritten und Hinweisen. Er berücksichtigt
  einfache Tippfehler und bevorzugt den gewählten Kanal. Die 82 Web-
  und 46 App-Anleitungen sind in DE und EN verfügbar.
- Ohne ausdrückliche Freigabe für `support_help` gibt der Assistent
  Einleitung, Schritte und Hinweise aus der Redaktion zurück. Auf allen
  drei Instanzen war bei der Abnahme keine ausdrückliche Plattformfreigabe
  gesetzt. Es wurden keine KI-Einstellungen geändert.
- Bei freigegebener und konfigurierter KI-Kurzfassung gelten zusätzlich
  die vorhandenen Vereinsrechte. Nur Titel und Text der ausgewählten
  öffentlichen Anleitung gehen an den vorhandenen Dienst. Nutzerfrage,
  Betreff, private Artikel und Ticketverlauf gehören nicht zum Modellinput.
  Nach dem Aufruf werden Freigabe und Revision erneut geprüft. Die Antwort
  kennzeichnet Modelltext mit `ai=true`. Der Test des Providers verwendete
  simulierte Antworten.

## Release und Prüfung

| Nachweis | Wert |
| --- | --- |
| Backend | `b2ddbaf587d6c4eb8ae4af6f067193b05b97af54` |
| Release-ID | `9820170dd6cd4c63ae974ecb5a0bf5cf` |
| Plan SHA-256 | `5f6f981d234a849e7a31bf64b50bf9a40c2c3ac8c17122f3c475c67ed984d259` |
| Schema SHA-256 | `94d2f77e9cc751cf0ea9644bb0e052565c8fb747534d15629f2f828a98f796f8` |
| Gate | `inspect-ae3db4cbd699440fab69e2307a627fc5`, `check-abd2233afe9448e7b736741e317010b8`, `apply-ff146288331443d58bb8ef2bcb0a0e53` |

Der Release-Wrapper bestätigte `activated`. Jede der drei Prüfungen lief
mit frischer Kopie und 377 Kontrollen. Keine geänderten Tabellen, keine
Schema- oder Runtimeabweichungen. Der private Nachweis liegt unter
`/root/clubunio-svs-production/release-checks/<Release-ID>/<Gate-Lauf>/`.
Vor der Aktivierung waren alle drei Backend-Prüfungen und Flutter auf
GitHub grün. Die vollständige Offline-Suite des Backends bestand mit
3’082 Tests und 164’171 Assertions. 1’297 Tests waren im Offline-Modus
ausgenommen. Im Mobile-Commit bestanden 1’541 Flutter-Tests mit einem
optionalen Skip. Alle 524 versionierten Dart-Dateien waren fehlerfrei.

Die automatische Abnahme umfasst alle 256 Titel und Antworten pro
Instanz mit Quellenvergleich, unbekannte Themen und Folgefragen. Die
Offline-Tests enthalten 23 alltagssprachliche Fragen. Neun JavaScript-Tests
decken die Oberfläche ab. Öffentlich über HTTPS wurden Busreservationen
auf Deutsch und Chat-Übersetzung auf Englisch samt Sprungziel und Folgefrage
geprüft. Die Sprachläufe wurden zeitlich getrennt, nachdem die gemeinsame
Ratenbegrenzung den ersten kombinierten Durchlauf auf DEV gestoppt hatte.
Es wurde kein echtes Ticket versendet. Ein manueller Durchlauf mit
Vereinskonten im Browser und auf iOS und Android steht aus.

Für eine Rücknahme die fünf Vorgänger und vier neuen Dateien anhand
des Manifests prüfen. [Verfahren und Sicherungen](owner-support-pilot/suggestions-release/README.md).
Auf PROD auch für die Rücknahme einen neuen versiegelten Plan prüfen.
