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
