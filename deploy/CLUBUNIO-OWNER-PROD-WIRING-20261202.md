# PROD: Supportwechsel und Bexio-Zugang

Am 02.12.2026 reproduziert: Plattform und Vereinsdetail funktionieren, aber
der Start des Owner-Supports fuehrt zum Vereins-OIDC-Callback und dort zu403.
Supportklassen und Oberflaeche waren bereits installiert; die Einbindung fehlte
in der nativen Web-Middleware und im Filament-Panel.

Gezielte Korrektur: OwnerSupportMiddleware vor RequireStrongWebSession und
vor der Club-Authentifizierung ausfuehren. Die vorhandene Plattformpolicy,
MFA, Widerrufspruefungen und Rollen bleiben erhalten. Keine neue feste
Vereinsmitgliedschaft, keine Erweiterung der normalen Geschaeftsstellenrolle.

Frische vollstaendige PROD-Kopie mit nativer Anwendung:3 Tests/22 Assertions,
Bexio-Seite mit Support200, beendeter Support403, normales Office-Konto403,
Reihenfolge fuer Panel und Integrationsroute geprueft, keine ausgehenden HTTP-
oder Mailanfragen. Lokale Regression:16 Tests/466 Assertions;3078 DE/EN-Schluessel.
Native Tests laufen ausschliesslich auf der Kopie und rollen Fachdaten zurueck.

Root-private Belege, Dump, Originalhashes und zwei gepruefte Zieldateien:
`/root/clubunio-releases/owner-wiring-20261202/`.
Der Owner-Adapter `apply-owner-support-wiring-prod.py` akzeptiert nur das
gebundene Release-Gate-Ticket; Originaldateien werden vor Austausch verschluesselt
gesichert und rueckgelesen. Keine DDL, kein Live-Delta und keine Provideraktivierung.

Rueckweg: exakt die beiden gesicherten Dateien wiederherstellen und FPM neu
laden, ebenfalls ueber den Release-Gate-Ablauf. Keine Datenbank restaurieren.

Abnahme nach Promotion: Plattform -> SV Sissach -> Verein als Support oeffnen
mit administrativem Vollzugriff -> `/integrations/bexio`. Die eigentliche
Bexio-OAuth-Freigabe bleibt eine eigene Benutzeraktion.

## Ausgeliefert und nativ abgenommen

Am02.12.2026 um17:08 CET ueber Release-Gate aktiviert. Beleg:
`/root/clubunio-svs-production/release-checks/9c89ca2f45124b87812f145b579a4f71/apply-9700b229334d4bf3957af8336c190df6/proof.json`.
Schema unveraendert,257 native Erhaltungspruefungen, Kopiemerge0/0,
Wiederholung0Writes und keine Runtimeabweichung. Kein Live-Delta.
Originale verschluesselt gesichert; nur zwei Middleware-Einbindungen installiert.
Eigene zusaetzliche QA-Datenbank nach Abschluss entfernt.

Echte bestehende Plattform-/Supportsitzung im Chrome-Browser: Bexio-Seite
erreichbar, Owner-Banner fuer SV Sissach sichtbar, Konfiguration vorhanden,
Verbindung noch nicht hergestellt. Keine Clubrechte oder MFA-Einstellungen
veraendert. Benutzer uebernimmt OAuth-Anmeldung; kein Historienimport ausgefuehrt.

Beim ersten OAuth-Start trat zusaetzlich500 auf: Die erste Kopiepruefung hatte
ueber absolute Pfade aus der nativen Cachekonfiguration genau fuenf Framework-
Dateien/Verzeichnisse als root angelegt. Diese exakt erfassten Laufzeitpfade
wurden auf den bestehenden Runtime-Owner clubunio-prod zurueckgestellt,
Verzeichnisse0700/Dateien0600; Inhalt unveraendert. Keine pauschale ACL-Aenderung.
Kopie anschliessend nochmals frisch erstellt, Cache/Limiter/Views/Sessions
auf private Testpfade umgestellt: erneut3 Tests/22 Assertions erfolgreich und
keine root-eigenen Dateien mehr im PROD-Frameworkverzeichnis. Zusaetzlicher
Beleg `isolated-qa-result.txt`, Originalartefakte des Releases unveraendert.
Fuer weitere native Kopietests immer auch absolute Schreibpfade im
Konfigurationscache isolieren, nicht nur DB und Standard-Cachetreiber.

Danach echter Browser-POST erfolgreich bis zur Loginseite auth.bexio.com;
keine OAuth-Freigabe und kein Providerabgleich durch den Agenten ausgefuehrt.
Die uebernommene Scopekonfiguration enthaelt auch Schreibberechtigungen.
Anmeldung und Berechtigungsfreigabe werden dem Betreiber uebergeben;
der angeforderte historische Abgleich bleibt fachlich lesend.
