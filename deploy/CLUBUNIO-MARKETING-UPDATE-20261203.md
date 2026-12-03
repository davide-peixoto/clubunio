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
