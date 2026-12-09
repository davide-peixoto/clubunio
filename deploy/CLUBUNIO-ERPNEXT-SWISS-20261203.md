# ERPNext: Schweizer Paket ohne Zahlungsautomatisierung (03.12.2026)

Auftrag: Schweizer Erweiterung nach erfolgreicher Kopieabnahme produktiv
installieren. Firmenangaben werden spaeter eingerichtet. Zahlungsautomatisierung
bleibt deaktiviert.

## Auswahl und Anpassungen

[ONFUSE Swiss Accounting Software](https://github.com/onfuseag/swiss_accounting_software),
Version 0.0.6, fest auf Commit `48b8a0864179c6a47b76390cc098633209f56a9f`.
Die [Marketplace-App](https://cloud.frappe.io/marketplace/apps/swiss_accounting_software)
weist ERPNext-v16-Unterstuetzung aus. Eigenes abgeleitetes Image auf dem bereits
eingesetzten offiziellen ERPNext16.62.0/Frappe16.62.1-Digest. Bestehende
Python-Abhaengigkeiten unveraendert; neu sind chqr1.2.5, PyPDF4 1.27.0,
segno1.6.6 und die App0.0.6. MariaDB/Redis und RunCloud werden nicht aktualisiert.

Das Paket bietet lokale Schweizer QR-Rechnungswerkzeuge, QR-Einstellungen,
Steuerziffern und manuelle CAMT-Konvertierung. Keine Firmen-/Bankangaben oder
produktiven Geschaeftsbelege wurden angelegt; damit ist die fachliche
Buchhaltungs-/Steuerkonfiguration weiterhin offen.

Alle Addon-Ereignishooks und Zeitplaene entfernt. Automatischer Bankabgleich,
automatisches Erstellen von Payment Entries und zugehoeriger interner Hilfspfad
werden bereits vor DB-Zugriff hart abgewiesen. Automatische Rechnungsanhaenge
deaktiviert; entsprechende Felder verborgen und schreibgeschuetzt. Aktivierung
erfordert einen neuen geprueften Image-Release. Kein Zahlungsanbieter, keine
automatische Fakturierung, kein Mahnwesen, keine echte Zahlung.

109 Addon-Texte in DE/EN, einschliesslich Berechtigungsfehlern, mit identischen
Schluesseln und geprueften Platzhaltern. Kein Ersetzen von IDs oder Freitexten.
Upstream-GPL-Lizenz, Source-Hashes und ClubUnio-Policy liegen unter
[swiss/](erpnext-prod/swiss/README.md).

## Isolierte Abnahme

Native verschluesselte ERP-Sicherung in eine eigene Datenbank mit ausschliesslich
darauf berechtigtem Testbenutzer restauriert. Eigenes internes Docker-Netz,
Redis und Site-Volume; keine Produktions-Site eingebunden und keine externe
Route. Kopie und Testressourcen anschliessend entfernt.

- Native Appinstallation und anschliessende Wiederholungsmigration erfolgreich,
  zuletzt auf der aktuellen Sicherung mit einer bereits vorhandenen Gesellschaft.
- Benutzer, SSO, Auth-Datensaetze und Fachdatentabellen unveraendert. Nur
  zufaellige IDs sowie Erstell-/Aenderungszeiten von `Has Role` normalisiert:
  ERPNext legt zwei native Rollenzeilen neu an. Eltern, Rollen, Reihenfolge und
  sonstige Felder bleiben exakt erhalten.
- Alle36 Upstream-Tests bestanden. Ein temporaerer Testmock erhielt die nun
  verwendete Frappe-Uebersetzungsfunktion; keine Testassertion entfernt.
- Drei Zahlungspfade werfen PermissionError vor jedem DB-Zugriff; keine
  Addon-Dokumenthooks oder Zeitplaene aktiv.
- Lokale QR-PDFs DE/EN: je eine A4-Seite, QR-/Rechnungsinhalt und Sprachtexte
  geprueft; ausschliesslich synthetische Daten im Speicher, keine gespeicherten
  Rechnungen, Banktransaktionen oder Payment Entries.
- DE/EN-Addon-Katalog109 Schluessel; ClubUnio-Pruefer3078 Schluessel erfolgreich.
- Eigene Keycloak-Identitaet, System-Manager-Rechte und Signup-Sperre erhalten;
  vorhandene Gesellschaft erhalten, Mail stumm und Scheduler pausiert.

## Produktivfreigabe, Sicherung und Rueckweg

Produktiv installiert und abschliessend geprueft. Alle sieben Appdienste verwenden
Image-ID `sha256:005eca39dadd1598ae5adbf29b182dfd39b52d415073d3da2b6339ad8f2f7b3e`.
Gate aktiviert:257 Erhaltungspruefungen, Wiederholung0Writes, unveraendertes
ClubUnio-Schema und keine Runtime-Abweichungen. HTTPS, beide Addon-JS-Assets,
QR-Einstellungsliste und SSO-Konfiguration erfolgreich geprueft. Ein leerer
Testaufruf des Bankabgleich-Endpunkts wird mit HTTP403/PermissionError und der
beabsichtigten ClubUnio-Zahlungssperre abgewiesen. Keine Geschaeftsbelege angelegt.

Nachhersicherung vollstaendig in eine isolierte Datenbank restauriert:805 Tabellen,
vorhandene Gesellschaft1, temporaere DB entfernt. Taeglicher Timer aktiv.
Zusaetzliche einmalige verschluesselte Kopie auf dem geschuetzten Arbeitsplatz:
SHA256 und AES-GCM-Authentifizierung/Entschluesselung lokal bestaetigt. Keine
Secrets oder Sicherungen im Repository.
[Sanitisierter Releasebeleg](evidence/erpnext-swiss-20261203.json).

Release-ID `8784a0c3a10047faa1f62259b32c9b87`, vorbereiteter Quellstand
`4df7a592bea37a1425ff6a5d3921deb040ddea4d`. Frische PROD-Kopie inspiziert:
184 Migrationen, erwarteter Schemahash
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`,
keine Runtime-Abweichung. Der verbindliche Importvertragswrapper versiegelt
Artefakte und startet den Installer erst nach Delta-/Wiederholungs- und
Fachdatenerhaltungspruefung. Keine neue PHPMaker-Quelle und kein Live-Deltamerge.

Erster Versuch `348e3a789dd34e2c8cd13c40624f627c`: Gatepruefungen erfolgreich,
Installer vor jeder CH-DDL an der zu engen Company0-Vorbedingung gestoppt.
Bisherige Images und ERP-Erreichbarkeit unmittelbar wiederhergestellt,
keine Appmigration und keine Firmen-/Fachdaten zurueckgesetzt. Die zuvor
genehmigte Importfreigabe erst nach exaktem Vergleich von ClubUnio-Schema,
Runtime und eingefrorenem Importer wiederhergestellt. Anschliessend aktuelle
ERP-Sicherung und alle Tests mit vorhandener Gesellschaft erneut ausgefuehrt;
neuer Plan, neue Inspektion und vollstaendiges Gate, keine Guards deaktiviert.

Dabei die Dumpauswahl in den Restore-/Kopiehelfern korrigiert: neuester
Archiv-Member nach tatsaechlicher Dateizeit, statt lexikografisch nach dem
von der Site-Zeitzone abhaengigen Dateinamen. Die Sicherung enthaelt mehrere
native Dumps; alte Namen duerfen keine aktuellere Sicherung verdraengen.
Kontenplan, Kostenstellen, Geschaeftsjahr, Adressen, Kontakte, Banken und
Buchhaltungs-/Belegzeilen sind im erweiterten Erhaltungscheck enthalten.

Der Installer erstellt Vorher-/Nachhersicherung, benutzt den Wartungsmodus und
aktualisiert alle sieben ERP-Appdienste mit exakt dem getesteten Image. Die
eigene ERP-MariaDB und Redis behalten ihre Digests. Native Sicherungen enthalten
auch neue Tabellen/Einstellungen; taeglicher Sicherungstimer bleibt bestehen.
Automatisches Offsite ist weiterhin offen. Image und private Buildquellen
aufbewahren; Reproduktions-/Rueckweg in der verlinkten Betriebsanleitung.

Keycloak bleibt technisch geprueft; die persoenliche Anmeldung im Browser muss
weiterhin vom Benutzer abgeschlossen werden. Gesellschaft, Kontenplan, MWST,
Bankkonto, SMTP und Website-CRM-Formular folgen als getrennte Einrichtung.
