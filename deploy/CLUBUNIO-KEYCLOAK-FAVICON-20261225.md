# ClubUnio-Favicon fuer Keycloak (25.12.2026)

Das vorhandene ClubUnio-Signet aus public/favicon.ico wird unveraendert als
clubunio/login/resources/img/favicon.ico ausgeliefert. Das gemeinsame Login-
Theme vererbt die Ressource an ClubUnio Glass DEV/Stable und die SV-Sissach-
Themes. Die Keycloak-26.8.2-Standardvorlage referenziert img/favicon.ico.
Admin- und Account-Theme besitzen bereits das ClubUnio-SVG-Favicon und werden
hier nicht veraendert. Keine Anmeldung, MFA, Provider-, Realm- oder
Vereinsdesign-Konfiguration wird geaendert. Keine neuen sichtbaren Texte.

## Auslieferung und Migrationsplan

Nur eine vorhandene Bildressource wird ergaenzt, keine DDL oder Datenmigration.
Das Stable-Manifest enthaelt die geerbte Parent-Ressource fuer spaetere Releases.
Release-ID f3da7ae3264442d690e8b1b6004703fe, privater Plan:
/root/clubunio-releases/keycloak-favicon-20261225/plan.json.
Frische ClubUnio-PROD-Kopie, Schema-/Datenerhaltungspruefung und versiegeltes
Owner-Kommando ueber den vorgeschriebenen Release-Gate. Kein Altbestandsexport.
Der Helfer prueft Ticket, Vorherhash und Bildhash, schreibt atomar und erhaelt
UID/GID/Mode entsprechend der vorhandenen Theme-Ressource. Kein Neustart.
Abnahme und Ressourcenbelege liegen unter evidence/keycloak-favicon-20261225/.

## Pruefung und Rueckweg

Original-ICO visuell geprueft: blaues ClubUnio-Signet,32x32. Keine neue Grafik.
Nach Auslieferung sechs oeffentliche Login-Favicon-URLs aller benannten Parent-/
Vereinsthemes geprueft: HTTP200 und exakter SHA256 erfolgreich. HTTP400 am absichtlich
ungueltigen OIDC-Redirect dient nur zum Lesen der anonymen Login-Vorlage.
Browser koennen Favicons laenger zwischenspeichern; gegebenenfalls neu laden.
Vollstaendige Offline-Suite und DE/EN-Katalogpruefung vor Push ueber den Hook;
anschliessend GitHub-Pruefungen des tatsaechlich synchronisierten Commits.

Root-private Sicherung und Vorherzustand stehen in installed.json. Rueckweg:
gegen den ausgelieferten SHA256 pruefen, das gesicherte Favicon wiederherstellen
oder die nur durch diesen Release ergaenzte Datei entfernen. Auch eine PROD-
Ruecknahme durch einen neuen versiegelten Gate-Plan fuehren. Kein DB-Restore.

Betriebsnacharbeit: Keycloak lieferte bei gzip noch das alte komprimierte
Favicon. Ausschliesslich die sechs abgeleiteten Login-Favicon-Gzipcachedateien
wurden nach Pruefung der neuen Originaldatei root-privat gesichert und neu
generiert; kein Dienstneustart, keine Template-/Session-Caches geaendert.
Backup unter gzip-before und Beleg gzip-refresh.json im privaten Releaseordner.
PROD-Gate370 Datenerhaltungschecks bestanden; Schema und Runtime unveraendert.
