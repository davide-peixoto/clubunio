# App-Anmeldung Stage/PROD: Einladungsschalter und nativer Ruecksprung

## Befund

Benutzer meldete404 im iPhone-Anmeldefenster auf app.clubunio.com und danach
denselben Fehler auf Stage. Beide Instanzen reproduziert: Webstart302,
nativer Appstart404. Die Routen waren vorhanden. Native Konfiguration:
OIDC aktiviert, mobile Anmeldung aktiviert, neue Einladungen deaktiviert.
Einladungsschalter war faelschlich auch Voraussetzung fuer bestehende Logins.

Zusaetzlich besass der native Controller beider Instanzen eine aeltere
Pairing-Anbindung: API erzeugte bereits native64-Zeichen-Bestaetigungen,
Browserstart verwendete noch die achtstellige Formularvalidierung und legte
den nativen Modus nicht in der Sitzung ab. Blosses Aktivieren der Einladungen
haette deshalb den vollstaendigen Appablauf nicht repariert.

## Korrektur

- Mobile Anmeldung, Entdeckung/Assurance, bestehende Identitaetsverknuepfung
  und Einladungen sind getrennt. `mobile_enabled`/OIDC/Origin und frische
  konfigurierte Authentifizierung bleiben erforderlich. Einladungserstellung
  und Annahme bleiben durch ihren bisherigen Schalter geschuetzt.
- Bereits operatorbestaetigte Issuer-/Subject-Verknuepfungen funktionieren
  auch bei abgeschalteten Einladungen. Ebenso bleibt die vorhandene explizite
  Subject-Zuordnung gueltig; exakte Identitaet und aktueller Accountstatus
  werden geprueft. Keine Zuordnung anhand von E-Mail-Adressen beim Login.
- Native Browserstarts validieren das native Pairing und erhalten das
  `native`-Merkmal. Bestehender sicherer App-Ruecksprung mit Rueckgabesecret,
  Original-App-Proof, kurzer Gueltigkeit und einmaliger Einloesung bleibt
  erhalten. Klassisches Formularpairing bleibt separat.
- Keine neuen Konten, Rollen oder Mandantenzugaenge angelegt. Stage-Gmail
  nutzt seine bereits bestaetigte Subject-Konfiguration, PROD die bestehende
  Verknuepfung. Kein SMTP-/Einladungsversand, kein Passwort-/MFA-Fallback.

Native PROD-/Stage-Dateien enthielten weitere freigegebene Web-/Keycloak-only-
Anpassungen gegenueber dem Repository. Diese wurden vorab verglichen und
erhalten, kein pauschales Ueberschreiben. `build-mobile-login-native.py`
erzeugt den engen Patch aus den geprueften nativen Vorherbildern und protokolliert
die exakten Vorher-/Nachherhashes. Installer verweigert andere Ausgangsdateien.
Repositoryimplementierung und Regressionstests wurden gleichwertig nachgezogen.

## Pruefungen

39 gezielte Tests/224 Assertions bestanden: Codeaustausch/PKCE und signierte
Claims, native Pairings, vorhandene DB-Links, explizite Subject-Zuordnung,
deaktivierte Einladungen, unbekannte Identitaeten, gesperrte Konten,
Vereinsberechtigungen, Authentifizierungsfrische und Sicherheitsregressionen.
3078 DE/EN-Schluessel geprueft; keine neuen Oberflaechentexte.

Je eine frische Stage-/PROD-Kopie nativ getestet: Originalkonfiguration mit
ausgeschalteten Einladungen, native Challenge, Keycloak-Weiterleitung302,
Callback zur App und Einloesung einer App-Sitzung erfolgreich. Fuer diesen
Kopietest waren allein die IdP-Claims synthetisch; Codeaustausch/Kryptografie
wird separat in den Tests geprueft. Keine Provideraufrufe, alle Testschreibungen
zurueckgerollt und ausschliesslich die eigenen Kopie-DBs wieder entfernt.
Kopien verwenden den vorhandenen privaten QA-DB-Zugang statt die auf ihre
jeweilige Live-DB beschraenkten App-Rollen zu erweitern.

Stage: drei PHP-Dateien gezielt installiert, PHP-FPM schonend neu geladen.
Oeffentlicher HTTPS-Test mit echten Cookies/echter nativer Challenge:
Pairing200 und anschliessend302 zu auth.clubunio.com. Keine Secrets ausgegeben.
PROD: nach bestandenem Releasegate dieselben drei PHP-Dateien gezielt
installiert. Ebenfalls echter HTTPS-Einstieg mit Pairing200 und302 zu Keycloak;
beide finalen nativen Dateistaende gegen ihre versiegelten Hashes geprueft.
Gesundheitspruefung `/up` auf beiden Instanzen200. Die HTTPS-Pruefungen legen
nur normale kurzlebige anonyme Pairing-Challenges an, keine Benutzerkonten.

Kein neuer App-Build fuer diese Serverkorrektur erforderlich. Ein bereits
offenes404-Fenster schliessen und in der App erneut auf Anmelden tippen;
alte Pairings sind nach wenigen Minuten ungueltig. Echte Keycloak-Anmeldung
und Rueckkehr am iPhone bleiben vom Benutzer zu bestaetigen.

## Release und Rueckweg

PROD ausschliesslich ueber den verbindlichen SVS-Releasegate, Code-only ohne
DDL/DML. Frisches Backup/Restore und exakter Schemaabgleich vorab:
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`.
Der vollstaendige bereits freigegebene Import-Runtimevertrag bleibt erhalten.
Kein PHPMaker-Liveimport oder Abschalten der Delta-Guards fuer die Korrektur.

Der erste Apply-Kopietest bestand, stoppte aber vor jeder Liveaktion, weil der
Snapshot waehrend der Pruefung die verbindliche Drei-Stunden-Grenze erreichte.
Daraufhin ausschliesslich den bestehenden Read-only-Exporter ausgefuehrt:
100 Quelltabellen/56277 Zeilen im SNAPSHOT-Lesesnapshot, Quelltransaktion
zurueckgerollt, privat transportiert; keinen Importzyklus gestartet.
Erneuter Gate-Apply erfolgreich mit257 Erhaltungspruefungen. Nur auf der Kopie
4 Inserts/97 Updates aus dem frischen Quelldelta,0 Konflikte; Wiederholung
0 Writes. Diese Deltaaenderungen wurden **nicht** auf PROD ausgefuehrt.

Aktivierter Gate-Nachweis:
`/root/clubunio-svs-production/release-checks/a13020b5f4a84731ab1d952617d7d4eb/apply-25ed5d77905645bd99da429448e633c9/proof.json`.
Schema unveraendert und Importvertrag exakt nachgeprueft/gebunden. Keine DDL
oder fachliche Datenpromotion durch den Installer; Env und Caches erhalten.

Private Releaseordner: `/root/clubunio-releases/mobile-login-20261202` und
`/root/clubunio-releases/mobile-login-stage-20261202`. Enthalten gepruefte
Payloads, Baseline-Manifeste, native Kopie-/HTTP-Nachweise und gezielte
Vorherbilder unter `before-prod` bzw. `before-stage`. PROD-Artefakte nach
Versiegelung nicht fuer Stage veraendern. Ruecknahme nur nach aktuellem
Hashabgleich dieser drei Dateien; keine Env-/Cache-/Fachdatenruecksetzung.

`.env`, Konfigurationscache und Routecache unveraendert. Neue Einladungen
bleiben auf beiden Instanzen deaktiviert. DEV, Stores und Mobile-Buildnummern
werden durch diese Korrektur nicht veraendert.
