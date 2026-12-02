# Umgebungswechsel im App-Profil

Stand 02.12.2026. Benutzerfreigabe: zunaechst Admin und Geschaeftsstelle;
keine weiteren Testkonten oder Modul-Pilotgruppen automatisch berechtigt.
Backend auf DEV, Stage und PROD installiert und jeweils rein lesend geprueft.
Keine Migration und keine Aenderung an Authentifizierung, Cookies, Env oder
Konfigurationscache. Zwei Quelldateien je Instanz, bestehende native Varianten
(ProfilePhoto, Pushregistrierung, Konto-URL) erhalten.

## Vertrag

Die persoenliche Profilantwort enthaelt `environment_switch_tenants`: nur IDs
mit echter `admin`-/`office`-Zuordnung des aktiven, nicht-API-Kontos. Auf einer
Vereinsdomain wird die Liste auf diesen Verein beschraenkt. Die App zeigt die
Kachel nur, wenn der aktive Verein in dieser Liste liegt UND der Markenbuild
ueber einen vorhandenen Umgebungswaehler verfuegt. Alte Backends ohne das Feld
zeigen keinen Einstieg. Vor Oeffnen wird das Profil frisch gelesen, Konto-/
Vereins-/Sitzungswechsel verwerfen verspätete Antworten. Die Capability ist
nur eine UI-Freigabe und kein Loginrecht in einer anderen Umgebung.

Core verwendet die bestehenden Ziele DEV/Stage/PROD. My SV Sissach Test bleibt
auf die beiden verifizierten Vereinsdomains DEV/Stage beschraenkt. Produktive
feste Vereinsbuilds erhalten keinen Umgebungswaehler und keinen Mandantenwechsel.
Keine freie URL-Eingabe, keine Ableitung aus Modul-Pilotrollen oder Vereinslogo.

## Sitzungen

Auswahl ohne vorherige Abmeldung: bisheriger Server-/Secure-Storage-Login wird
nicht geloescht oder widerrufen. API-/Navigatorinstanz und fluechtige Daten werden
gewechselt, die alte API lokal invalidiert. Zielumgebung liest ausschliesslich
ihren eigenen gespeicherten Token und ihre eigene Vereinsauswahl. Keine Token-,
Passwort- oder ID-Uebernahme von DEV nach Stage/PROD. Frisches Bootstrap und
persoenlicher Context bleiben verbindlich; aktivierte Biometrie wird respektiert.
Fehlt die Zielsitzung oder ist sie abgelaufen, ist dort eine Anmeldung erforderlich.
Ein Konto ohne Admin-/Office-Rolle im Ziel erhaelt dort keinen Profil-Einstieg.

## Abnahme und Migration

Fuenf Backendfaelle: Rollen, Domainbindung, deaktivierte/API-Konten, Entzug und
persoenlicher Profilvertrag. 19 Flutterfaelle inklusive Sichtbarkeit, frischer
Pruefung, getrennter Token-/Vereinsablage, fester Vereinsbuilds sowie bestehender
Kontowechsel-/Profil-/Umgebungsanzeige. Neue Hinweistexte in fuenf App-Sprachen;
Backend DE/EN- und App-Literal-/Katalogpruefung bestanden.
Native Read-only-Probe pro Instanz bestaetigt Profilfeld, Rollenabgrenzung und
Ablehnung deaktivierter Konten; Healthcheck PROD 200. Keine echten
Umgebungslogins, Pushnachrichten, Mail- oder Provideraufrufe ausgefuehrt.
Ein neuer App-Build und die Geraeteabnahme mit je eigener Zielsitzung bleiben
notwendig. Kein Build, Storeupload oder Updatekatalogeintrag in diesem Auftrag.
Rueckweg: die zwei Quelldateien aus dem instanzgebundenen Sicherungsverzeichnis
`/root/clubunio-releases/profile-environment-switch-20261202/<env>/before`
wiederherstellen, neu hinzugefuegte Policydatei entfernen und FPM neu laden.
Eine App ohne Capability blendet den Profil-Einstieg weiterhin aus.

Deployment und Beleg: `deploy-profile-environment-switch.py`,
`check-profile-environment-switch.php`; hashgesicherte, native Patches ohne
Ueberschreiben anderer Controller-/Authvarianten. Keine Runtime-/Secretdateien in Git.
