# Marketingwebseite: Entwicklungsstand 03.12.2026

DE/EN mit README, Roadmap, PI, dem Stage-/PROD-Nachzug vom 02.12. und
dem Mobile-Repository abgeglichen. Neue Funktionskarten fuer gemeinsame
Materialverwaltung, Clubhaus und Veranstaltungen. Bestehende Beschreibungen
fuer automatische Mannschaftstermine, Trainingsabsage/Platzfreigabe,
Vertretungen/Rechnungsempfaenger, Freigabekontext, bexio-Rechnungshistorie,
KI-Unterstuetzung bei Importen/Speisekarten und App-Support aktualisiert.

Neue App-Module benoetigen den passenden Build; Providerfreigaben bleiben
ausdruecklich getrennt. Keine Storeveroeffentlichung behauptet. Pakete und
Extras weiterhin auf Anfrage, Login app.clubunio.com, Hosting/Backups EU.

## Bilder und Abnahmegrenze

Bestehende unverfaelschte Demoaufnahmen vom November erhalten und deren
Stand sichtbar benannt. DEV hat beim aktuellen Browseraufruf auf Keycloak
umgeleitet; keine neue authentifizierte Demoaufnahme ohne Benutzeranmeldung.
Keine Ersatzmasken, erfundenen Screenshots oder echten Vereinsdaten publiziert.

## Pruefungen und Migrationsplan

Sprach-/Platzhalterpruefung erfolgreich; MarketingWebsiteTest 3 Tests / 43
Assertions, einschliesslich isoliertem Rendern und In-Memory-Mailtransport.
Chrome DE Desktop und EN mobil 390px, beide Sprachseiten ohne horizontalen
Ueberlauf und ohne fehlende Sprungziele/Uebersetzungsschluessel.
Kein echter Testmailversand in diesem Inhaltsupdate.

Nur drei statische Hauptseiten (Root/DE/EN) werden in der RunCloud-Webapp
unio ersetzt. Keine Datenmigration, keine Backend-/App-Runtimeaenderung.
inquiry.php, inquiry-options.php, Integrations-JavaScript und beide bestehenden
Datenschutzseiten bleiben bytegleich. Vor Auslieferung verbindliches
PROD-Releasegate mit frischer Kopie, geprueftem Schema und unveraenderter
History-Runtime; der eigene Installer benoetigt das Wrapper-Ticket.
Rueckweg: gezielte Wiederherstellung der drei gesicherten HTML-Dateien.

## Erfolgreich veroeffentlicht

Releasegate inspect/check/apply erfolgreich, exaktes bestehendes Schema und
History-Runtime bestaetigt. Je 257 Erhaltungspruefungen, konfliktfreies Delta
nur auf Kopien, Wiederholung 0 Writes. Kein Live-Fachdatenimport.
Drei HTML-Dateien am 03.12.2026 ausgetauscht und per SHA-256 verifiziert.
Sicherung: /root/clubunio-releases/website-20261203/before.

clubunio.com/ sowie /de/, /en/ und beide /privacy/-Seiten nach Auslieferung
HTTP 200, neue DE/EN-Inhalte und Login-/Formularintegration geprueft.
Live-Chrome zeigt die neuen Funktionskarten korrekt.
[Sanitisierter Releasebeleg](evidence/marketing-20261203/release.json).

## Neue Demoaufnahmen nach Betreiberanmeldung

24 neue unverfaelschte JPEGs unter public/images/marketing/2026-12-03/{de,en}:
je Dashboard, Arbeitsbereich, Mitglieder, Teamplanung, Anlagenplanung, Spesen,
Aufgaben, Social Media, Veo, Materialverwaltung, Clubhaus und oeffentliche Signage.
Alle Backendbilder stammen aus der vollstaendigen angemeldeten DEV-Anwendung
im bereits bestehenden FC-Horizon-Demoverein19490. Dashboard unterhalb der
persoenlichen Begruessung aufgenommen; Navigation und Topbar bleiben sichtbar.
Keine Bildretusche, generierten Ersatzmasken oder echten Mitgliederdaten.
Vorhandene fiktive November-Termine ueber normale Datums-/Listenfilter gewaehlt.

Nur im Demo-Mandanten drei Materialartikel mit Anfangsbestaenden24/30/40,
eigener Lagerort und DE/EN-Auswahlwerte ueber die bestehenden Fachservices
angelegt. Zwei zweisprachige Clubhaus-Menueentwuerfe und eine Oeffnungsregel
ergaenzt, keine Menues veroeffentlicht. Keine echten Nachrichten/Provideraufrufe.
Signage kurz fuer die Aufnahme oeffentlich und Demo-Wochentag passend gestellt;
beide vorherigen Werte danach wiederhergestellt. PROD-Fachdaten unveraendert.

Backend/Signage referenzieren die neue Bildserie; native Appbilder behalten
ihren ausgewiesenen Novemberstand. Material/Clubhaus jetzt direkt bebildert.
Bildverhaeltnis angepasst, Lightbox DE/Desktop und EN/390px einschliesslich
Schliessen, geladenem Original und fehlendem horizontalem Ueberlauf geprueft.
Sprachpruefung und MarketingWebsiteTest3/43 erneut erfolgreich.

Migrationsplan: statisch drei Hauptseiten, Marketing-CSS und24 versionierte
Bilddateien; kein Schema-/Backend-/App-Release. Erneutes PROD-Gate mit neuer
Kopie und versiegeltem Installer. Bestehende Dateirechte einschliesslich
benannter POSIX-ACLs erhalten; Lesbarkeit als Webapp-Benutzer pruefen.
Auslieferungsnachweis und konkreter Rueckweg folgen nach Gate/HTTPS-Abnahme.

### Native Formularpruefung und gezielte Berechtigungskorrektur

Erster Bilder-Installer hat28 Dateien hashgleich ausgeliefert und deren
bestehende ACLs erhalten. Die anschliessende native PHP-Pruefung stoppte:
Beide bereits vorhandenen, root-eigenen Formularskripte haben eine benannte
users-rc-ACL ohne Rechte. Der konfigurierte PHP-FPM-Benutzer runcloud ist davon
betroffen; root-Lint wuerde diesen Fehler nicht erkennen. Keine PHP-/SMTP-
Inhalte durch das Bilderpaket geaendert.

Das Gate hat den Releaseabschluss verweigert. Unter cycle.lock, nach erneutem
exaktem Schema-/Runtime-/Artefaktabgleich und bestandenem Kopiebeleg wurde die
unveraenderte vorherige Importfreigabe aus dem Fehlerbeleg bytegenau restauriert;
kein neuer Vertrag oder Live-Import. Separates versiegeltes Folgepaket prueft
alle28 ausgelieferten Dateien und die bisherigen Formular-Hashes/ACLs. Es
ergaenzt ausschliesslich user:runcloud:r-- fuer inquiry.php und inquiry-options.php,
erhaelt alle anderen ACL-Eintraege und prueft Lesen/PHP-Syntax als Poolbenutzer.
SMTP, Captcha-Konfiguration und Dateiinhalte bleiben unveraendert.

Der HTTPS-Abgleich hat ausserdem die24 neuen Bildpfade mit404 erkannt:
Die private umask des Gate-Prozesses hatte die drei neu angelegten Bildordner
trotz mkdir(0755) als0700 erstellt. Diese neuen, ausschliesslich oeffentliche
Demo-JPEGs enthaltenden Ordner werden im Folgepaket explizit auf0755 gesetzt.
Vorherige Modes/ACLs werden versiegelt, alle28 oeffentlichen Dateien danach
auch als tatsaechlicher Nginx-Workerbenutzer auf Lesbarkeit geprueft. Keine
privaten Upload-/Konfigurationsordner werden geaendert.


### Bilder und Berechtigungskorrektur erfolgreich abgeschlossen

Folgepaket website-screens-20261203-v2 via inspect/apply erfolgreich aktiviert;
exaktes bestehendes Schema/Runtime,257 Erhaltungspruefungen, konfliktfreies
Kopiedelta und Wiederholung0Writes. Kein Live-Fachdatenimport. Alle28 Dateien
(24JPEGs,3HTML,CSS) oeffentlich HTTP200 und SHA-256-identisch. Beide
Datenschutzseiten HTTP200; Inhalte inklusive PHP-/SMTP-/Captcha-Quellen bytegleich.
Alle oeffentlichen Dateien als Nginx-Benutzer und beide PHP-Skripte als
konfigurierter FPM-Benutzer lesbar, PHP-Syntax erfolgreich. Ungueltiger HTTPS-
Formular-POST fuehrt korrekt mit303 nach inquiry=invalid, ohne Mailversand.
Live-Chrome oeffnet die neue Materialaufnahme in der Lightbox mit geladenem
Originalbild. Temporare oeffentliche DEV-Signage wieder404.

Rueckweg: die vier vorherigen HTML-/CSS-Dateien aus
/root/clubunio-releases/website-screens-20261203/before gezielt unter Erhalt
der dortigen metadata.json-ACLs restaurieren. Versionierte Demo-JPEGs duerfen
unreferenziert bleiben. Die unabhaengige Formular-Lesereparatur beibehalten;
deren urspruengliche ACLs und Bildordnermodes sind im privaten v2-Release
versiegelt, falls ein gesondert gepruefter Rechte-Rueckweg erforderlich ist.
Keine pauschale Konfigurations-/Datenbankruecknahme.

Belege: [Gate und native Pruefung](evidence/marketing-20261203/screens-release.json),
[oeffentliche Datei-/Bildpruefung](evidence/marketing-20261203/screens-public-check.json),
[Formularvalidierung ohne Versand](evidence/marketing-20261203/screens-form-check.json).
