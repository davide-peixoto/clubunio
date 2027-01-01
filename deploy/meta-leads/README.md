# Meta-Lead-Anbindung an das Betreiber-CRM

Stand 01.01.2027: **Beide Formulare aktiv, Import alle fünf Minuten.**
Das neue Pilotformular `921305237728072` ist zusätzlich zum bestehenden
Demoformular angebunden. Getrennte Feldzuordnungen,
unveränderte Alt-Kennungen und DE/EN-Pilotnotizen; keine Kontaktbereinigung.
[Migrationsplan, Abnahme und Rückweg](PILOT-ROLLOUT.md).
[Releasebeleg der Erweiterung](pilot-release-proof.json).

Erstinstallation 31.12.2026: Vier genehmigte Meta-Rechte,
fest gebundene ClubUnio-Seite und Demo-Formular. Zwei Anfragen den bestehenden
CRM-Leads zugeordnet, Wiederholung ohne weitere Kontakte oder Notizen.
[Releasebeleg](release-proof.json), [Live-Abnahme](live-proof.json),
[Installation und Wiederholung](installation-proof.json), [Betrieb](OPERATIONS.md).

## Fachlicher Vertrag

Nur die eigene ClubUnio-Seite `1519240217937708`, das bestehende
Demo-Formular `1172330568829986` und das Pilotformular `921305237728072`
abrufen. Seite und beide Formulare sind zusätzlich im Code gebunden.
Ziel ist ausschliesslich `erp.clubunio.com`, DocType `Lead`
mit CRM-Notiz. Keine Vereinsdatenbank, Kundenanlage, Rechnung, Zahlung,
Newsletter-Anmeldung, ausgehende Nachricht oder Conversions-API-Rückmeldung.

Kontakt, Verein, E-Mail, Originaltelefon, vollständige Formularantworten,
Meta-Lead-/Formular-ID und UTC-Eingang übernehmen. DE/EN-Notizvorlagen liegen
in `copy.json`; dynamische Antworten bleiben unverändert. Neue Kontakte haben
die Quelle `Meta Lead Ads` und Owner `info@clubunio.com`. Bestehende Kontakte
genau einmal zur E-Mail zuordnen, nur eine Notiz ergänzen, vorhandene Quelle,
Stammdaten und insbesondere `Do Not Contact` erhalten. Mehrdeutige E-Mail
nicht automatisch zusammenführen. Die zwei bereits manuell übernommenen
Leads werden später per E-Mail wiedergefunden; eine erstmalige technische
Notiz ergänzt dann die eindeutige Meta-ID, ohne einen neuen Lead zu erzeugen.

Werbe-/Kampagnenattribute werden nicht aus dem Formularnamen geraten. Der
erste Abruf fordert nur `id,created_time,form_id,field_data` an. Anzeige und
Kampagne können nach gesonderter Rechteprüfung ergänzt werden. Ein Formular
kann in mehreren Anzeigen/Kampagnen verwendet werden.

## Vorbereiteter Betriebsweg

`bridge.py` ruft alle fünf Minuten die Graph API v27.0 ausschliesslich per GET
für die festgelegten Formulare auf. Keine Webhooks, kein neuer öffentlicher
Endpunkt und keine zusätzliche externe Automationsplattform. Der Page Token
steht nur im Authorization-Header. Weiterleitungs- und Paging-URLs werden
nie aufgerufen; nur der begrenzte Cursor wird zum festen Endpunkt übernommen.
Maximal zehn Seiten pro Formular mit je 100 Datensätzen und begrenzte Gesamtlaufzeit. Ein
Erreichen der Grenze gilt als Fehler, nicht als vollständiger Import.

Jeder gelesene Datensatz wird vor dem CRM-Schritt AES-GCM-verschlüsselt und
atomar in einer privaten Queue gespeichert. Fehlerhafte Antworten bleiben
dort zur Klärung. Erfolg erst nach CRM-Commit, dann ein Zustellbeleg ohne
Kontaktdaten. Wiederholung nach Verbindungsabbruch nutzt den bereits
vorhandenen eindeutigen `CRM Note.custom_clubunio_request_id`. Die Kennung ist
SHA-256 über die fest gebundene Seite/Formular/Meta-ID. Fehler einzelner Leads
verhindern nicht die Übernahme anderer Leads. Kein Fortschritts-Wasserzeichen,
das unzugestellte Anfragen überspringt. Meta-seitig verfügbare Bestände werden
wiederholt abgefragt; ein längerfristiger Ausfall über Metas Vorhaltezeit
kann damit nicht rückwirkend behoben werden.

Root-private Laufzeit `/opt/clubunio-meta-leads`, Zustand
`/var/lib/clubunio-meta-leads`, Verzeichnisse0700, Dateien0600. Separate
`credentials.json` mit `page_id` und `page_access_token` sowie separater
32-Byte-`queue.key`. Keine realen Zugangsdaten in diesem Repository. Das
ausgelieferte `config.example.json` ist deaktiviert und enthält absichtlich
gesperrte Frage-Key-Platzhalter. Die installierte `config.verified.json` enthält
die tatsächlich mit der Graph API und beiden Antworten abgeglichenen Schlüssel.

Der Host-Worker verwendet für den nativen ERP-Schritt die bestehende
CRM-Leser-/Schreiberrolle `website-crm@clubunio.com`, ohne ERP-API-Key im
Webprozess. `configure.py` legt beim späteren Owner-Release nur die neue
UTM-Quelle an und prüft die vorhandene eindeutige Notiz-ID und begrenzte Rolle.
Keine Schemaänderung ist vorgesehen. Der Worker druckt ausschliesslich feste
Fehlercodes und Zähler. `health.json` enthält keine Kontaktantworten. Die
Service-Templates sind installiert und der Timer ist aktiviert. Wiederanlauf alle fünf Minuten;
anhalten mit Timer-Stopp, Queue und ERP-Notizen erhalten.

Die stündliche Website-CRM-Sicherung enthält jetzt zusätzlich die private
Meta-Laufzeit, Zugang, Queue-Schlüssel und Zustellbelege. Der synthetische
Wiederherstellungstest und die Entschlüsselung des ersten echten erweiterten
Archivs sind bestanden. Die vorhandene tägliche verschlüsselte Offsite-Sicherung
übernimmt dieses Archiv vollständig. Keine neue Versand-/Newsletter-Automation.

## Tatsächlicher Meta-Stand und notwendige Freigabe

Die native CRM-Suche im ClubUnio-Portfolio findet kein ERPNext. Die bestehende
App `ClubUnio DEV` (`1698917725144120`) ist eine unveröffentlichte Login-App;
ihr Dialog zum Ergänzen eines Anwendungsfalls bietet nur App-Install-Ads und
ausdrücklich keine Marketing API. Diese App nicht umbauen oder veröffentlichen.

Neue App nach expliziter Zustimmung und persönlicher Passwortbestätigung des
Betreibers erstellt; im Dashboard nachgelesen:

- Name `ClubUnio CRM Leads`, Kontakt `info@clubunio.com`.
- App-ID `1463864755828833`.
- Ein Anwendungsfall: Anzeigen-Leads mit Marketing API erfassen und verwalten.
- Eigenes Business-Portfolio ClubUnio (`3039095839762343`), derzeit nicht verifiziert.
- Datenschutzrichtlinien-URL und Anleitung zur Datenlöschung nach Prüfung der
  bestehenden öffentlichen Hinweise auf `https://www.clubunio.com/de/privacy/`
  gesetzt. Meta bestätigt `Änderungen gespeichert`; danach zeigt die Seite
  `Veröffentlichen` alle notwendigen App-Einstellungen als abgeschlossen.
  Die App wurde noch nicht veröffentlicht. Keine API-/Produktivfreigabe ableiten.
- Die Meta-Bedingungen wurden mit ausdrücklicher Freigabe beim Erstellen
  bestätigt. Der Betreiber hat die persönliche Passwortbestätigung erledigt.
- Dashboard weiterhin unveröffentlicht; Marketing-API-Level `development_access`.
- Unter Anwendungsfall → Tools sind `leads_retrieval`, `pages_read_engagement`,
  `pages_show_list` und das separat genehmigte `pages_manage_ads` ausgewählt.
  `ads_management`, `ads_read` und `business_management` sind nicht ausgewählt.
- **Token nach konkreter Zustimmung angefordert.** `me/permissions` bestätigt
  die vier Rechte als erteilt (zuzüglich Metas automatischem `public_profile`).
  Ein daraus abgeleitetes Page-Token bestätigt per `me` die ClubUnio-Seiten-ID.
  Nur das Page-Token wird ausserhalb des Repositorys unter privaten Rechten
  zwischengesichert; das Bootstrap-Nutzer-Token wird nicht persistiert.
  Keine Zugangsdaten im Repository.
- Der Tools-Dialog erteilt Scopes für das App-/Nutzer-Token, ohne eine überprüfte
  einzelne Asset-Auswahl auszuweisen. Das Nutzer-Token ist deshalb ausdrücklich
  kein freigegebenes Runtime-Credential. Vor Installation ausschliesslich das
  für ClubUnio abgeleitete Page-Token verwenden, dessen eigene Identität und
  Berechtigungsgrenzen prüfen und das Bootstrap-Nutzer-Token nicht persistieren.
  Für andere Seiten wurden keine Formular- oder Lead-Daten angefordert.
- Die Formularverwaltung und Graph API bestätigen dasselbe aktive Demo-Formular
  und zwei Leads. Fragen und Originalantwortschlüssel sind mit
  `config.verified.json` abgeglichen, einschliesslich lokalisierter Kontaktfelder.
- Der erste Versuch mit drei Rechten scheiterte. Nach der konkreten Zustimmung
  des Betreibers zu `pages_manage_ads` sind Formular- und Lead-GET erfolgreich
  (HTTP 200). Es wurden weder Anzeigenattribute angefordert noch Anzeigen
  verändert. Eine Veröffentlichung der Meta-App war hierfür nicht notwendig.
- `debug_token` bestätigt Typ `PAGE`, `profile_id` genau ClubUnio und
  `expires_at=0`. Der Datenzugang läuft am **31.03.2027 um 21:32:32 UTC** ab;
  keine unbefristete Verfügbarkeit behaupten. `health.py` meldet die notwendige
  Erneuerung ab 14 Tagen vorher. Entzug kann auch früher erfolgen.
- Leads Access Manager verwendet unverändert die Standardregeln für Admins und
  verknüpfte CRMs. Der Dialog zur Personalisierung wurde abgebrochen; vorhandene
  Zugriffsregeln und fremde Assets wurden nicht verändert.

Die Browserregeln verlangen für neue Berechtigungen eine separate Bestätigung
am Aktionszeitpunkt. Der dauerhafte Lead-Zugang ist eine zusätzliche
sicherheitsrelevante Berechtigung und ebenfalls konkret vor Erteilung zu
bestätigen. Keine zusätzlichen Seiten, Vereinskonten oder fremden Apps wählen.
Metas tatsächlichen Access-Level, Lead-Zugang und etwaige Verifizierung/App
Review nach App-Erstellung prüfen. Nicht behaupten, dass die Browser-Anmeldung
oder das Anlegen der App schon `leads_retrieval` gewährt. Keine Session-/Cookie-
Extraktion und kein Umgang über private Browser-APIs.

## Prüfungen und Aktivierungsplan

Die synthetische Offline-Suite läuft ohne Meta-, ERP-, Mail- oder
Zahlungszugriff in einem temporären privaten Linux-Verzeichnis mit vorhandener
Cryptography-Bibliothek. Sie prüft Validierung, DE/EN, unveränderte Antworten,
HTML-Escaping, feste GET-Ziele, fehlende Tokens in URLs, Fehlersanitisierung,
verschlüsselte Queue, Ausfall/Wiederaufnahme, Dubletten und verlorene Quittung,
mehrdeutige Kontakte, geschützten Kontaktstatus, Paginggrenze, beschädigte
Payloads und Symlinks. ORM-Fälle verwenden einen Fake: **kein Ersatz für die
native ERP-Kopieprobe**. Aufruf im Paketverzeichnis:

Am 31.12.2026 mit dem aktuellen lokalen Entwurf ausgeführt: **13 Tests
bestanden, keine Skips, keine echten Kontakte oder Produktivtabellen verändert.**
Die temporären synthetischen Testdateien wurden beim Abschluss entfernt.

Zusätzlich ist die [native ERP-Kopieprobe](native-proof.json) mit frischem
Backup vom 31.12.2026, 22:39:47 UTC, bestanden. Sie verwendet das tatsächliche
ERP-Image, ein internes Netz und eine eigene Datenbank. Neue/mehrfach zugestellte
Anfragen, manuelle Bestandskontakte, DE/EN-Notizen und `Do Not Contact` sind
geprüft. Zur Modellierung eines historischen Dublettenfalls wird ausschliesslich
auf der isolierten Kopie kurz die native ERP-Dublettenoption gesetzt und vor
dem eigentlichen Abweisungscheck wiederhergestellt. Drei ursprüngliche Leads,
drei vorhandene CRM-Notizen und elf Geschäfts-/Mailtabellen sind unverändert.
Beide Probeläufe haben ihre Docker-Testressourcen entfernt. Die produktive
ERP-Konfiguration und die Leads wurden nicht verändert. Der anfängliche
Fixture-Aufbau wurde an die tatsächliche ERP-Dublettenvalidierung angepasst;
keine Assertion wurde abgeschwächt. Dieser Nachweis ist noch kein Live-Abruf
bei Meta; der echte Abruf und die anschliessende Aktivierung sind zusätzlich in
den oben verlinkten Installations- und Live-Belegen dokumentiert.

```sh
python3 -B -m unittest -v test_bridge test_health test_backup
```

## Auslieferung und Bestandsprüfung

Das versiegelte [PROD-Gate](../CLUBUNIO-PROD-RELEASE-GATE.md) hat `inspect`,
`check` und `apply` mit jeweils frischer ClubUnio-PROD-Kopie bestanden.
Release `0683a05b5bd542049510780da5fba06a`, keine PostgreSQL-DDL und unveränderte
geschützte App-Runtime. ERP-Einrichtung: idempotente Quelle `Meta Lead Ads`.

Der erste Live-Zyklus hat zwei Anfragen übernommen. Der zweite hat keine
weiteren Datensätze angelegt. Drei vorhandene Leads bleiben erhalten; die beiden
echten Kontakte wurden wiederverwendet, Kernfelder und Kontaktstatus unverändert.
Die zwei neuen CRM-Notizen sind über eindeutige technische Kennungen gebunden.
Elf geschützte Geschäfts-/Mailtabellen sind unverändert.

Die anfängliche vollständige Zeilenprüfung meldete eine Abweichung bei zwei
alten CRM-Notizen. Zur Klärung wurde die Sicherung vor dem Release noch einmal
isoliert wiederhergestellt; deren Notizen-Hash entspricht exakt dem separat
aufgenommenen Vorher-Hash. Der vollständige Feldvergleich zeigt ausschliesslich
ERPNext-übliche Änderungen von `modified`/`modified_by` durch das Speichern des
übergeordneten Leads. Notizinhalt, Autor-/Erfassungsangaben, Zuordnung und alle
anderen Felder sind erhalten. `verify_live.py after` behält den strikten
Zeilenvergleich; `after_native` prüft zusätzlich den wiederhergestellten
Originalbestand und erlaubt ausschliesslich diese nachgewiesenen Auditfelder
mit der erwarteten technischen Identität. Keine bestehenden Regressionstests
oder Assertions wurden entfernt.

Die Gesundheit wird nach jedem Zyklus lokal geprüft; Queue-Fehler und fällige
Erneuerung machen den Dienststatus fehlerhaft. Eine neue externe E-Mail-
Alarmierung wurde nicht eingerichtet. Siehe Betriebsanleitung zur Kontrolle.
Vor jedem Push bleibt die vollständige Offline-Suite samt Sprachprüfung des
exakten Commits verbindlich; fremde lokale Arbeiten bleiben erhalten.

## Quellen

[Meta: Retrieving Leads](https://developers.facebook.com/documentation/ads-commerce/marketing-api/guides/lead-ads/retrieving)
beschreibt Bulk Read, `leads_retrieval`, weitere Rechte für Anzeigenattribute
und die Abhängigkeit vom Leads Access Manager. Ein API-Token allein ersetzt
diese Freigaben nicht. [Meta: Webhooks for Leads](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-leadgen/)
ist eine spätere Alternative, im vorliegenden Polling-Entwurf nicht aktiviert.
