# Vertreter-Tab im PROD-Mitgliederdossier

Betreiber meldet04.12.2026 wiederholten Fehler beim Oeffnen von Vertreter.
PROD-Log bestaetigt `Call to a member function where() on null` in
`RepresentativesRelationManager.php:46`, zuletzt auch beim betroffenen
Vereinsadministrator. Keine fehlende Datenmigration als Ursache festgestellt.

## Ursache und Korrektur

Filament injiziert die Tabellenabfrage in `modifyQueryUsing` unter dem Namen
`query`. Der untypisierte Callbackparameter `$q` wurde nicht aufgeloest und
erhielt null. Eine Umbenennung auf `$query` behebt den Renderfehler. Die
bestehende Mitgliederbeziehung, Mandantenbedingung und Eager Loads fuer Kontakt
und Beziehungstyp bleiben erhalten. Kein neuer Builder ausserhalb der
Beziehung, kein Null-Fallback und keine Lockerung von Zugriffspruefungen.

Native Datei wird aus dem exakten Vorherbild nur um diese eine Callbackzeile
geaendert. Kein DDL/DML, keine Kontakt-/Vertreter-/Einwilligungs-/Rechteaenderung,
keine API-/Provideraktion, Einladung oder Nachricht. Keine neuen UI-Texte.
DEV/Stage werden durch diesen PROD-Fix nicht ausgeliefert.

## Tests und native Kopie

Neuer Regressionstest reproduziert vor der Korrektur genau den PROD-Fehler.
Nach der Korrektur: echter Filament-Querycallback, vollstaendiges Livewire-
Rendern auf Deutsch/Englisch, eager geladene Kontakte/Beziehungstypen,
Ausschluss fremder Mitglieder und fremder Mandanten sowie verweigerter
Vertreterzugriff fuer ein gewoehnliches Mitglied erfolgreich geprueft.

64 gezielte Tests/408 Assertions erfolgreich; sechs bestehende native Opt-in-
Tests ohne Freigabeflag uebersprungen.3079 DE/EN-JSON-Schluessel und PHP-Gruppen
geprueft. Kein neuer Sprachkatalog erforderlich.

Frische PROD-Sicherung vollstaendig auf eigene temporaere Datenbank restauriert.
13 native Checks mit echtem betroffenen Administratorkonto und vorhandenen
Dossiers mit/ohne Vertreter; echte Livewire-Komponente in DE/EN vollstaendig
gerendert. Transaktion explizit READ ONLY, anschliessend Rollback. Mitglieder,
Vertreter, Kontakte, Beziehungstypen, Kontoverknuepfungen und Audit hashidentisch.
Fremdmandanten-Dossier weiterhin gesperrt; keine Provideranfrage/Queue/Zustellung.

Native QA hatte zunaechst eine nicht vorhandene Compiler-Hilfsmethode verwendet.
Vor Deployment korrigiert: bereits registrierte Blade-Direktiven erhalten und
nur der Compilerpfad dieses CLI-Prozesses auf ein root-privates QA-Verzeichnis
gesetzt. Keine root-eigenen Views im produktiven Frameworkverzeichnis erzeugt.
Erst danach die komplette frische Kopieprobe erfolgreich wiederholt. Eigene
Kopie-Datenbanken jeweils entfernt, Sicherungen/Nachweise behalten.

## Release und Rueckweg

Quellcommit `3025c852dc2be43aeb5e74b1f28324c0fbf19cc8`.
Private Akte `/root/clubunio-releases/representative-tab-20261204` mit
Vorherbild, exaktem Payload, Hashmanifest, Kopie-/Live-QA und Backups.
Verbindlicher PROD-Gate inspect/apply mit frischer Kopie, Delta/Wiederholung,
Datenerhaltungspruefungen und unveraendertem Schema:
`cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc`.
Release04.12.2026 um00:39:20 Uhr Europe/Zurich erfolgreich.268 native
Erhaltungspruefungen, Kopiedelta3 Inserts/98 Updates/0 Konflikte, Wiederholung
0Writes. Kein Delta-Livemerge und keine Fachdatenmigration durch den Fix.
Releasebeleg:
`/root/clubunio-svs-production/release-checks/7621613e3fdc4ab98a0927aa1278bc3a/apply-7e417f59c2e042ce9f0caa0fbd997b01/proof.json`.
Vorab-Sicherungs-SHA256:
`135edffd747e939bb4821ef978bbd87b7ff5fb4337d0f629769ce0e9ef735698`.
Live erneut13 READ-ONLY-Checks mit befuelltem und leerem Dossier, echten
DE/EN-Livewire-Renders und Fremdmandanten-Abweisung erfolgreich. Original-ACLs,
Bootstrap als App-Benutzer und HTTPS200 bestaetigt. Mitglieder-/Vertreterdaten,
Berechtigungen, Env und Caches unveraendert; native QA-Views ausschliesslich
im privaten Pruefverzeichnis. Keine persoenliche Browser-/MFA-Sitzung nachgebaut.

Installer erhaelt POSIX-ACLs per `copy2` und explizitem ACL-Vergleich. Vor
Abschluss Lesbarkeit und Bootstrap als `clubunio-prod`, erneute native
READ-ONLY-Fachpruefung, unveraenderte Env-/Config-/Routecachehashes, schonender
FPM-Reload und HTTPS-Health200 erforderlich. Bei Fehler gezielte Ruecknahme
derselben Datei einschliesslich Original-ACLs.

Rueckweg nur nach aktuellem Zielhashabgleich mit dem versiegelten Payload:
`installed-before.php` gezielt in die betroffene native Datei zuruecknehmen,
Owner/Gruppe/ACL erhalten und FPM neu laden. Kein Daten-/Config-/Routecache-
Restore und kein Ruecksetzen von Vertretungszuordnungen oder Importbaselines.
