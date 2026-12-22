# ClubUnio-Wiki für App und Webverwaltung

## Inhaltspflege 22.12.2026 – Stage und PROD ausgeliefert

46 App- und 82 Web-Anleitungen je DE/EN (128 Themen, 256 Sprachfassungen).
Neue Anleitungen erklären aktuelle SFV-Belegprüfung/Dressreinigung,
Spesenfreigabe und Buchhaltungsübergabe, Team-Push und Einladungen,
Web-Social-Anmeldung, Kontaktabgleich sowie den Hilfezugang am Seitenrand
und die Verschiebevorschau im Kalender. Sie unterscheiden Providerauftrag
und Geräteanzeige, Freigabe und Bankzahlung sowie Web- und App-Anmeldung.

256 Schrittübersichten mit dem bestehenden Generator reproduziert;
14 neue PNGs im Ergänzungsinventar CLUBUNIO-WIKI-EXTENSION-20261222-MANIFEST.json.
Videos bleiben pausiert. Stage und PROD sind aktualisiert: je 1’038 native und 269 HTTPS-Prüfungen
erfolgreich. DEV war kein Ziel dieses Releases.
[Releasebeleg und Rückweg](CLUBUNIO-HELP-RELEASE-20261222.md).
[Quellen, Prüfung und Auslieferungsplan](CLUBUNIO-HELP-UPDATE-20261222.md).


## Inhaltspflege vom 11.12.2026 – noch nicht ausgeliefert

Die aktuellen Repository-Kataloge umfassen **44 App- und 77 Web-Anleitungen je
DE/EN** (121 Themen, 242 Sprachfassungen). Seit 03.12. wurden 10 App- und 17
Web-Themen ergänzt. Bestehende Themen-IDs bleiben erhalten; Elternzugriff,
Rechnungsempfang, Familienzuordnung und Anmeldungsabläufe wurden nachgeführt.
Auch die ältere FAQ liefert jetzt die kanonische Vertreter-/U18-Regel.

Neue Themen: Registrierung/App-Rückweg, wirksame Vertretungsrechte,
Kontolöschantrag, Chatfreigabe unter 13, spielbezogene Spesen-Dublettenprüfung,
Rechnungshistorie und allgemeine KI-Nutzung; App zusätzlich Teilen-Assistent,
Zahlungstests und SFV-Status. Web zusätzlich geführte Aufnahme, Eintrittsbeiträge,
kompakte Anmeldungsaktionen, KI-Rechte/Projekte/Speicher und Istkosten,
Buchhaltungsreferenzen, Rechnungsassistent, Sandbox-Routing, Menübilder und
Clubhaus-Bildschirm. Funktions-, Rollen-, Provider- und Buildgrenzen bleiben in
den Anleitungen ausdrücklich beschrieben.

242 bebilderte Übersichten lokal reproduziert; das Ergänzungsinventar
`CLUBUNIO-WIKI-EXTENSION-20261211-MANIFEST.json` enthält 68 neue/geänderte Bilder
mit Inhalts- und Quellenhash. Bestehende Screenshots bleiben erhalten. Videos
werden weiterhin nicht publiziert. Generierte Medien bleiben ausserhalb von Git.

Diese Inhaltspflege ist noch kein DEV-/Stage-/PROD-Release. Der folgende
03.12.-Abschnitt dokumentiert die damalige Auslieferung; der spätere
main-Nachzug vom 09.12. ergänzt die Hilfe-Bilder auf DEV, siehe
CLUBUNIO-MAIN-PROMOTION-20261209.md. Aktueller Prüf-/Auslieferungsplan und
fachliche Quellen: [Hilfe-Update 11.12.](CLUBUNIO-HELP-UPDATE-20261211.md).

## Inhaltserweiterung vom 03.12.2026 – Stage/PROD ausgeliefert

Auf Benutzerauftrag nach Stage-Abnahme auch PROD über das verbindliche
Release-Gate aktualisiert. Je 62 Dateien installiert, 766 native und 69 HTTPS-
Prüfungen je Instanz erfolgreich. DEV bleibt beim bisherigen Stand.
[Releasebeleg, Gate und Rückweg](CLUBUNIO-HELP-LIBRARY-RELEASE-20261203.md).

Die versionierten Kataloge enthalten jetzt **34 App- und 60 Web-Anleitungen je
Deutsch und Englisch** (94 Themen, 188 Sprachfassungen). Gegenüber dem letzten
Rollout sind 9 App- und 16 Web-Anleitungen hinzugekommen. Bestehende Themen-IDs
bleiben stabil; Chat-Einstieg und Materialrückgabe wurden an die neuen Abläufe
angepasst. Die bestehende Suche erfasst auch die neuen Schritte und Hinweise.

Neue gemeinsame Themen: Materialausgabe und Empfangsbestätigung, Clubhaus mit
Anfragen/Reservationen, Trainingsabsage und Wiederherstellung, gesetzliche
Vertretung/Rechnungsempfang, Event-Check-in, Modulverfügbarkeit und Anmeldung/
Sitzungsende. App zusätzlich: Sportanlage mit getrennten Bereichen sowie
Supportdiagnose und Updatehinweis. Web zusätzlich: App-Modulfreigaben, Inventur/
Saisonabschluss, Speisekartenimport, Beitragsentscheidungen, Migrationsprüffälle,
Freigabekontext, Mannschaftsautomatik, Integrationseinstellungen und Plattform/
Supportmodus.

Fachquellen sind insbesondere CLUBUNIO-APP-MODULE-RELEASES.md,
CLUBUNIO-SPORT-SECTIONS.md, CLUBUNIO-MATERIAL-INVENTORY.md,
CLUBUNIO-CLUBHOUSE-EXTENSIONS.md, CLUBUNIO-CONTRIBUTION-DECISIONS.md,
CLUBUNIO-REPRESENTATIVE-BILLING.md, CLUBUNIO-MOBILE-TRAINING-RESTORE.md,
CLUBUNIO-EVENT-CHECKIN-RELEASE.md, CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md,
CLUBUNIO-MIGRATION-REVIEW-LIST-20261202.md, CLUBUNIO-APPROVAL-CONTEXT-20261202.md,
CLUBUNIO-OWNER-COCKPIT.md und der aktuelle Stand in README/Roadmap/PI.
Die Hilfe erklärt Verfügbarkeitsgrenzen statt offene App-Builds, Providerabnahmen
oder einzelne DEV-Funktionen als überall ausgeliefert darzustellen.

Schrittübersichten lokal mit dem bestehenden Bildgenerator reproduziert;
Videos bleiben pausiert. Das neue Ergänzungsinventar
`CLUBUNIO-WIKI-EXTENSION-20261203-MANIFEST.json` enthält nur neue beziehungsweise
inhaltlich geänderte Themenbilder. Der separate Releasebeleg dokumentiert die
tatsächliche Auslieferung. Generierte PNG-Dateien bleiben ausserhalb von Git;
für weitere Releases anhand des Inventars übertragen oder mit
`tools/build-support-media.py` reproduzieren.

Prüfung: DE/EN-Katalogprüfung mit `php tools/check-translations.php` und bestehende
`SupportKnowledgeTest`/`SupportHelpCatalogTest` für Vollständigkeit, Sprachparität,
Schrittsuche, sichere Darstellung und unveränderte Zugriffsgrenzen. Bildgenerator
erstellt 188 Übersichten ohne Überlauf; neue DE/EN-Bilder visuell stichprobengeprüft.

Migration: keine DDL, kein Datenimport und keine neue Funktionsfreigabe. Für die
Auslieferung vier Extra-Kataloge plus zwei App-Grundkataloge und Medien gemeinsam
übernehmen; alte Bilder der geänderten Themen ersetzen, bestehende Screenshots
erhalten. Anschliessend Übersetzungs-/Viewcache gemäss Zielbetrieb erneuern und
Suche, App-API und Webanzeige je Sprache prüfen. Die App nutzt denselben
Serverkatalog; für diese Inhaltserweiterung ist keine native Codeänderung nötig.
Ein bereits kompatibler App-Build für strukturierte Hilfe bleibt Voraussetzung.

Stage/PROD wurden mit diesem Katalog-/Mediendelta über den geprüften Ablauf
aktualisiert; DEV unverändert. Das verbindliche Release-Gate aus
CLUBUNIO-PROD-RELEASE-GATE.md wurde erfolgreich durchlaufen. Rückweg: genau diese
Kataloge und ersetzten Bilder aus der Releasesicherung wiederherstellen; neue
Medien nur anhand Ergänzungsinventar entfernen, keine historischen Nachweise.

## Historischer Freigabestand einschließlich PROD – 24.11.2026

Nach ausdrücklichem Benutzerauftrag wurde der Bild-only-Stand jetzt auch auf
PROD übernommen. Alle drei Umgebungen liefern25 App-/44 Web-Anleitungen je DE/EN
mit Schritten, Bildern und Screenshots. Videos bleiben auf allen drei Umgebungen
pausiert. Auf PROD423 verbliebene Medien-/Playerdateien privat archiviert, die
146 PNG-Dateien bleiben erreichbar.91 PROD-Wiki-Prüfungen erfolgreich; alte Video-
und Playerlinks liefern404. Sicherung und Laufnachweis:
[App-Korrekturen und Winterbetrieb](CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).
Der nachfolgende auf DEV/Stage begrenzte Stand vom23.11.2026 ist historische Doku.


## Aktueller Freigabestand: Videos pausiert, 23.11.2026

Benutzerentscheid nach dem Erstrollout: Videos vorerst weglassen; neue Releases
nur auf DEV und Stage. PROD ausdrücklich unverändert lassen. Der nachfolgend
dokumentierte Erstrollout auf alle drei Umgebungen bleibt ein historischer Stand.

DEV/Stage behalten 25 App- und 44 Web-Anleitungen je DE/EN, strukturierte Schritte,
Suche, 138 Schrittbilder und acht echte Android-Screenshots. Video-/Player-/
Untertitel-/Aufnahmelinks werden nicht mehr vom SupportKnowledge ausgeliefert;
die strukturierte Web-Anzeige rendert keine Videos. Die native App verwendet
diese Serverdaten; dafür ist keine weitere native Änderung nötig.

Je Umgebung wurden 423 Video-/Player-/Untertitel-/Manifestdateien anhand von
SHA256 geprüft und außerhalb des Webroots privat archiviert. Die 146 PNG-Dateien
bleiben erreichbar. Kein Löschen der redaktionellen Texte oder historischer
Quellen; keine DB-, Konto-, Rechte-, SMTP-, Push- oder Provideränderungen.
Backups: /var/backups/clubunio-wiki-images-dev-20261123T200816Z und
/var/backups/clubunio-wiki-images-stage-20261123T200817Z auf dem jeweiligen Host.
Drei gezielte Quelldateien gesichert und aktualisiert, Blade-Cache erneuert.
Kein PROD-Zugriff oder -Release bei dieser Anpassung; dort bleibt auch das
vorherige Videopaket bestehen. Die gemeinsame WebVTT-MIME-Zuordnung unverändert.

Die Medienerzeugung erstellt jetzt standardmäßig nur Bilder. --with-video ist
ein ausdrücklicher Offline-Opt-in für eine spätere Wiederaufnahme, keine Freigabe
zur Veröffentlichung. Beim Deployment ausschließlich die PNG-Dateien aus
CLUBUNIO-WIKI-IMAGES-MANIFEST.json verwenden. Das ältere Video-Inventar beschreibt
den Erstrollout, nicht die aktuelle DEV-/Stage-Freigabe.

Prüfung: 10 Backendtests mit 3604 Assertions, Übersetzungsprüfung DE/EN erfolgreich;
91 PostgreSQL-Rollbackprüfungen je DEV/Stage. Hilfe und Bilder jeweils HTTP200;
Video, stumme Aufnahmen, Player und Untertitel jeweils HTTP404. Beide Hilfeseiten
enthalten keine Videotags/-links. Unveränderte App-Tests aus dem Erstrollout bleiben
als damaliger Nachweis bestehen, es gab hier keine native Codeänderung.



Stand: 23.11.2026. Auf DEV, Stage und PROD ausgerollt.

## Inhalt und Bedienung

Die Wissensbasis unterscheidet App und Webverwaltung. Mobile startet mit App,
die Weboberfläche mit Webverwaltung; die Auswahl ist bewusst umschaltbar.
25 App-Anleitungen und 44 Web-Anleitungen sind jeweils in DE und EN verfügbar:
69 Themen, 138 Sprachfassungen und 277 Handlungsschritte je Sprache.
Suche berücksichtigt Titel, Einleitung, Schritte und Hinweise.

Die bisherigen 18 Themen bleiben erhalten. App-Ergänzungen: Training planen,
Anlagenstatus, Challenge, Sponsorenlauf, Anmeldungen prüfen, Freigaben und Erste
Schritte. Web-Ergänzungen: Berechtigungen, Saisonplanung, Training, Beiträge,
Rechnungen, Ankündigungen, Dokumentenserien, Social Media, Kampagnen,
Integrationen, Anlagen, Materialrückgabe, Sponsorenlauf, Veo, Challenge-Abgrenzung,
Staff/Funktionen, Website/API, Berichte, Familien, SFV, Signage, Sponsoren,
Synchronisation, Arbeitsvorrat, Stammdaten und Nachrichtenvorlagen.

Alle Texte beschreiben tatsächliche Modulpfade und erläutern Rollen-/Statusgrenzen.
Öffentliche Anleitung ist keine Modulfreigabe. Private redaktionelle Artikel,
Tickets und Daten bleiben durch bestehende Tenant-/Audience-Prüfungen geschützt.
Die Support-KI und ihre Kosten wurden durch diesen Ausbau nicht aktiviert/erhöht.

## Bilder und Videos

138 bebilderte Schrittübersichten, 138 vertonte Folienvideos (überwiegend40–60s),
138 WebVTT-Untertitel und 138 HTML-Player mit lesbarer Textalternative erstellt.
Die Videos sind erklärende Schrittfolgen, keine vollständigen Bildschirmaufnahmen.
Audio wird einmalig lokal mit Windows-Sprachsynthese DE/EN erzeugt; kein KI-Aufruf
beim Anschauen und keine automatische Übersetzungs-API für die Oberfläche.

Zusätzlich8 echte Android-Screenshots und8 kurze stumme Bedienbeispiele:
Spesen, Chat, Teamplanung und Profil, jeweils DE/EN. Der explizite Offline-
Debug-Einstieg verwendet echte Produktionswidgets mit synthetischen Daten,
sichtbarem DEMO-Banner und ohne Backend-/Providerzugriff. Keine echten Mitglied-
oder Kontodaten, PINs oder Schlüssel im Medienpaket. Diese vier Beispiele sind
keine vollständigen End-to-End-/Hardwaretests. Weitere tatsächliche Bildschirm-
aufnahmen für andere Module sind noch nicht erstellt; deren Schrittmedien sind
vollständig vorhanden. EN-Testnachrichten dürfen deutsch bleiben, da Benutzer-
freitexte nicht automatisch ersetzt werden.

Medien liegen unter public/support-media/{de|en}/{app|web}/. Webvideo lädt erst
auf Anforderung (preload=none); Player öffnet bewusst, ohne Autoplay. Native App
zeigt Schritte, Hinweise und Bilder und öffnet Videos mit Untertiteln im externen
Player. Screenshots lassen sich für die größere Ansicht öffnen. Keine Medien als
Base64 im API-Payload. Video-Range-Requests HTTP206 geprüft.

## Quellen und Pflege

Versionierte redaktionelle Quellen:
- lang/{de,en}/support-app-guides.php und support-app-extra.php
- lang/{de,en}/support-web-guides.php und support-web-extra.php
- lang/{de,en}/support-wiki.php für Bedienelemente/Bildbeschriftungen
- SupportKnowledge liefert passende Oberfläche und vorhandene Medien.

Die vorhandene Datenbankredaktion für zusätzliche Artikel bleibt nutzbar. Die
neuen strukturierten Anleitungen werden derzeit im Repository gepflegt, nicht
mit einem neuen visuellen Wiki-Editor. Inhalt und Rollenpfad bei Moduländerungen
nachführen, DE/EN gemeinsam prüfen und Medien neu erzeugen. Neue Sprache erst
nach zentraler Freigabe und Abnahme. Andere App-Kataloge bieten keine automatische
Freigabe zusätzlicher Hilfesprachen.

Reproduktion auf Windows mit PHP, Python/Pillow, imageio-ffmpeg und installierten
Sprachstimmen Microsoft Hedda Desktop/Microsoft Zira Desktop:

    python tools/build-support-media.py --output public/support-media --workers 3

Export liest ausschließlich öffentliche Kataloge, keine Umgebung/DB. Bereits
unveränderte Videos werden anhand des Quellenhashs wiederverwendet. Android-
Aufnahmeanleitung im App-Repository docs/WIKI-CAPTURE.md. Generierte Bilder,
Videos und Audio-Zwischendateien werden nicht in Git committed. Reproduzierbare
Quellen und SHA256-Inventar: CLUBUNIO-WIKI-MEDIA-MANIFEST.json. Sichere öffentliche
Medien separat mit dem Release übertragen; keine Upload-/Laufzeitdaten beimischen.

## Rollout, Prüfung und Rückweg

Gezieltes Delta:16 Backend-/View-/Katalogdateien plus569 öffentliche Medien-/
Player-/Manifestdateien, insgesamt585 Dateien je Umgebung. Live-Dateihashes vor
Installation geprüft, fremde Live-Deltas erhalten; keine DB-Migration, kein
Datenimport, keine neuen Versand-/KI-Freigaben. Blade-Cache erneuert.
Backups: /var/backups/clubunio-wiki-{dev|stage|prod}-20261123T1935*Z auf jeweiligem
Host; enthalten gezielte Quellen und Inventar. Rückweg: nur gesicherte Änderungen
zurückspielen; neue eigene Dateien anhand Inventar entfernen, keine fremden
Dateien oder Triage-Historie löschen. Blade-Cache danach erneuern.

Für Untertitel fehlte Nginx text/vtt. Auf Pi und VPS MIME-Zuordnung text/vtt vtt
ergänzt, nginx -t erfolgreich und Dienst sanft neu geladen. Sicherungen:
/var/backups/clubunio-wiki-mime-20261123T19364*Z. Zuordnung nach Nginx-/RunCloud-
Updates prüfen; Musterdatei deploy/nginx/support-webvtt.types. Kein neuer Dienst.

Prüfung:9 Backendtests/3323 Assertions, DE/EN3075 zentrale Schlüssel sowie neue
Guide-Parität geprüft;87 PostgreSQL-Rollbackprüfungen je Umgebung;18 Fluttertests;
gezielte Analyse sauber;2176 Apptexte in fünf Katalogen. Alle138 vertonten Videos
vollständig mit ffmpeg decodiert, alle8 Android-Beispiele geprüft. HTTP200 für
Hilfe/Player/Bilder, korrektes text/vtt, HTTP206 für Video-Segmente. Bestehender
Gmail-Zugang auf Stage/PROD erhält25 App-Guides. Browseransicht und Player auf
Stage per isoliertem Headless-Chrome geprüft; Desktop-Browsersteuerung war in
dieser Sitzung nicht verfügbar. Neues Android-Debug-Demo-APK erstellt/getestet.

Backend-/Webinhalte sind sofort verfügbar. Für neue Auswahl, strukturierte
Schritte und Medienanzeige in der nativen App ist ein aktualisierter App-Build
nötig. Kein Store-Release oder signierter Produktivbuild durchgeführt.
