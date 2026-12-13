# ERPNext-Vereinsplattform: Prüfung und Umsetzungsplan

Stand: 13.12.2026. Status: geprüfter Quell-/Dokumentationsbestand und konkreter
Entwicklungsplan, keine Betriebs- oder Migrationsfreigabe. Auftrag: eigene Site
pro aktivierendem Verein, gutes Einrichtungstemplate, Bexio-Datenübernahme,
Funktionsparität, vereinfachte ClubUnio-Oberfläche und Finanz-KPIs.

## 1. Ergebnis und Nachweisgrenzen

Empfohlen: ClubUnio bleibt Vereinsoberfläche und fachlicher Einstieg. ERPNext
führt das Hauptbuch. Jeder Verein, der die integrierte Buchhaltung auswählt,
erhält eine eigene Frappe-Site mit eigener Datenbank und einer Gesellschaft.
Bestehende Bexio-Vereine werden nicht automatisch umgestellt. Betreiber-ERP,
CRM, Support und Vereinsbuchhaltung bleiben getrennte Systeme und Identitäten.

Die Prüfung umfasst lokalen Connectorcode, UI, Dashboardabfragen, Tests,
Infrastrukturvorlagen, vorhandene Releasebelege und öffentliche Upstreamquellen.
Die erste Prüfung stützte sich auf Quellcode und Releasebelege. Für den Nachtrag
wurde der Pi zusätzlich per SSH lesend inventarisiert. Der VPS-Stand bleibt ein
historischer Releasebeleg. Die native Abnahme des Pi-Zielstands erfolgt in P0.

### Tatsächlicher Bestand

| Bereich | Belegter Stand | Konsequenz |
| --- | --- | --- |
| Vereinsconnector | `ErpNextConfiguration`, `ErpNextClient`: ein globaler HTTPS-Origin; verschlüsselte Einstellungen pro Verein | Eigene Site pro Verein erfordert neuen, kontrollierten Zielresolver; bloss URLs im Formular ergänzen reicht nicht |
| Ausgangsrechnungen | `ErpNextInvoiceTransferService`: freigegebene aktive native Rechnungen, CHF, steuerbefreit, positive Summe, Schweizer Adresse; Sales-Invoice-Entwurf und Statuslesen | Steuerpflichtige, historische oder bereits Bexio-verknüpfte Rechnungen werden absichtlich abgewiesen |
| Positionen | Ein konfigurierter Artikel/ein Erlöskonto, `qty=1`, Betrag je Zeile; Rundungsrest verändert bisher eine Positionsrate | Mengen, Rabatt, Steuer, verschiedene Konten und transparente Rundungsposition brauchen einen neuen Vertrag |
| Empfänger | Rechnungsexport verwendet `invoice->member`; Bexio besitzt gesonderte Empfänger-/Vertreterdienste | Familien-/Vertreter-/Firmenrechnungsempfänger ausdrücklich providerneutral vereinheitlichen |
| Spesen | `ErpNextExpenseTransferService`: freigegebene Mitgliederspesen als steuerfreier Purchase-Invoice-Entwurf; Status manuell | Keine allgemeine Lieferantenbuchhaltung, kein Beleganhangtransfer, kein automatischer Spesenstatusabgleich |
| Kontakte | `ErpNextMemberSyncService`: Customer, Supplier, Address, Contact mit stabilen Referenzen und begrenzten Updates | Gute Basis; Migrationskontakte ohne Mitglied sowie Empfängerkonstellationen fehlen |
| Wiederholung | `custom_clubunio_reference`, Transferzeilen, Lookup nach verlorenem Ergebnis, Firmen-/Summenprüfung | Erhalten und um Site-ID, Operation-ID, Payloadhash und Verbindungsrevision erweitern |
| Statusjob | `ErpNextStatusReconciliation`: nur Ausgangsrechnungen, begrenzte Batches, bezahlte täglich | Fairness je Site, Spesen, neue Belegarten und vollständige Betragsprojektion ergänzen |
| Adapter | `AccountingAdapter` und ERP-/Bexio-Brücken: derzeit im Wesentlichen `transferDraft` | Kein vollständiger gemeinsamer Buchhaltungsvertrag vorhanden |
| Verbindung | `AccountingConnections`: kanonische Credentialquelle bleibt `tenant_settings`; Plattformreferenz prüft lokale Bindung | Keine zweite Secretkopie; Siteidentität in Bindung aufnehmen, echte Verbindung separat prüfen |
| Anbieterwechsel | `AccountingProvider::choose`: exklusiver Anbieter und Sperre offener Operationen | Noch kein fachlicher Migrations-/Stichtagsprozess; Auswahl darf keine Migration ersetzen |
| UI | `ErpNextConnection` verlangt technische Schlüssel und Zuordnungsnamen; `ErpNextDocumentActions` exportiert/liest/verlinkt | Durch geführte Einrichtung und gemeinsame Finanzaktionen ersetzen; Expertenzugang optional |
| Finanzanzeigen | `FinanceResource` und `DashboardService` verwenden `bexioBalance`, `bexio_balances`, Bexio-Statusnummern; `InvoiceDetailTotals` liefert ergänzende lokale Gutschrift-/Erstattungsreservierungen | ERP-Status allein aktualisiert diese Salden nicht; Parität schliesst alle Leser dieser Projektionen ein |
| Spezialabläufe | Bexio-spezifische API-Aktionen, Beitragskorrekturen, Sponsorenlaufclient, Assistentenwerkzeuge | Eigene Paritätsarbeit für API, Web, App und KI; nicht nur Exportbutton |
| Infrastruktur | `production.yaml`: fester `FRAPPE_SITE_NAME_HEADER`; `backup.py`: eine feste Betreiber-Site | Noch keine Multi-Site-Vereinsplattform, kein generischer Site-Backupkatalog |

### Zwei unterschiedliche Schweizer Erweiterungen

1. **Pi/Vereins-Sandbox:** `CLUBUNIO-ERPNEXT.md` dokumentiert `erpnextswiss`,
   QR-Referenzfelder und synthetische CAMT.053-Vorschau. Der Owner-Pi-Release vom
   04.12. bestätigt den dort vorhandenen Modulnamen. Lesende Pi-Abfrage am
   13.12.2026 bestätigt ERPNext 16.55.0, Frappe 16.56.0 und ERPNextSwiss 1.34.1
   auf der aktiven Site. Bench meldet die Apps als `UNVERSIONED`. Das laufende
   Custom-Image und sein ERPNextSwiss-Quellstand müssen für den Build gepinnt
   werden. Dieser Bestand belegt eine laufende Kombination auf v16, aber keine
   Upstream-Freigabe und keine Abnahme des neuen Zielstands.
2. **Separates Betreiber-ERP am VPS:** dokumentiert sind ERPNext 16.62.0,
   Frappe 16.62.1 und ONFUSE `swiss_accounting_software` 0.0.6, Commit
   `48b8a0864179c6a47b76390cc098633209f56a9f`. Der Releasebeleg vom 03.12.
   enthält native Installation/Repeat, 36 Upstreamtests, lokale DE/EN-QR-PDFs
   und Restoreprobe. Das beweist keine vollständige Vereinsbuchhaltung.
3. **Wesentliche Policy:** `deploy/erpnext-prod/swiss/patch.py` entfernt
   Addon-Dokumenthooks und Zeitpläne und sperrt drei automatische
   Bank-/Payment-Entry-Pfade. Ein aktivierendes Vereinsformular darf diese
   Schutzregeln nicht umgehen. Buchhalterische Zahlungserfassung und tatsächliche
   Bankausführung werden als getrennte Fähigkeiten modelliert.

## 2. Kompatibilitätsentscheidung

| Kandidat | Prüfung | Entscheidung |
| --- | --- | --- |
| libracore `erpnextswiss` | Upstream-README nennt Zweige v11/v13/v14/v15. Auf dem Pi läuft 1.34.1 mit ERPNext 16.55.0 | Bestehende Quelle der Pi-Migration. Altes Image und vollständiges Site-Backup bilden den Rückweg |
| ONFUSE `swiss_accounting_software` | Gepinntes `pyproject.toml` nennt Frappe/ERPNext `>=15,<18`. Auf dem Betreiber-ERP bereits im geprüften Funktionsumfang installiert | Gemeinsamer Zielstandard für Pi, Betreiber-ERP und neue Vereinssites. Add-on, Versionsbasis und ClubUnio-Policy angleichen, Site- und Rollenbindungen je Umgebung beibehalten |
| Beide Addons gemeinsam | Keine gemeinsame Abnahme; potenziell konkurrierende QR-, Steuer-, Bank- und Dokumenthooks | Kein gemeinsames Standardimage; allenfalls isoliertes Experiment mit klarer Feld-/Hookhoheit |
| Aktueller Laravelconnector gegen ONFUSE | Schreibt `esr_reference` und `custom_clubunio_qrr`; gepinnter ONFUSE-QR-Renderer und CAMT-Matcher lesen dagegen `esr_reference_code` | Konkreter Feldvertragsunterschied: ohne Mapping keine Referenzparität. Swiss-Fähigkeitsadapter mit Metadatenprüfung und Roundtriptests vor Provisionierung |

Quellen, gelesen am 13.12.2026:

- [ERPNextSwiss: Kompatibilität, Funktionen und AGPL](https://github.com/libracore/erpnextswiss).
- [ONFUSE: gepinnte Versionsanforderungen](https://github.com/onfuseag/swiss_accounting_software/blob/48b8a0864179c6a47b76390cc098633209f56a9f/pyproject.toml).
- [ONFUSE: gepinnter QR-Renderer](https://github.com/onfuseag/swiss_accounting_software/blob/48b8a0864179c6a47b76390cc098633209f56a9f/swiss_accounting_software/qr_bill.py).
- [ONFUSE: gepinnter CAMT-Matcher](https://github.com/onfuseag/swiss_accounting_software/blob/48b8a0864179c6a47b76390cc098633209f56a9f/swiss_accounting_software/camt_erpnext/bank_transaction_auto_match.py).
- [Frappe: Sites und eigene Datenbanken](https://docs.frappe.io/framework/user/en/basics/sites).
- [Frappe: Site-Erstellung](https://docs.frappe.io/framework/user/en/bench/reference/new-site).
- [Bexio-API: Journal, Pagination, Rate Limits und Funktionsgrenzen](https://docs.bexio.com/).

Lizenzprüfung am exakten Quellstand festhalten: Beim ONFUSE-Paket stimmen die
GPL-Lizenzdatei und die MIT-Metadaten in `hooks.py` nicht überein. Metadaten
allein sind keine Freigabe zum Übernehmen von Code. Version, Lizenzdatei,
Abhängigkeiten, Änderungen und erforderliche Quellbereitstellung dokumentieren.

Weiterer konkreter Feldunterschied: Der aktuelle Connector fügt Strasse und
Hausnummer in `address_line1` zusammen; ONFUSE verwendet `address_line1` als
Strasse und `address_line2` als Hausnummer. Neue strukturierte Adresspayloads
brauchen daher ein eigenes Mapping und Tests; bestehende Adressdaten nicht
pauschal anhand von Freitext zerlegen. ONFUSE erzeugt ohne passende gespeicherte
Referenz eine aus der ERP-Belegnummer abgeleitete Referenz. Diesen Fallback für
bereits referenzierte ClubUnio-/Bexio-Belege ausdrücklich verhindern.

### P0: reproduzierbare Kompatibilitätsprobe

**Pi-Update als eigenes erstes Betriebspaket.** Der Pi läuft auf ARM64 mit
einem gemeinsamen Custom-Image für Backend, Frontend, Websocket, Worker und
Scheduler. ClubUnio DEV und Stage verwenden dieselbe ERP-Site für Owner-Kunden
und Support. DEV nutzt sie zusätzlich für Vereinsbuchhaltung. Als ersten
Zielkandidaten ERPNext 16.62.0/Frappe 16.62.1 prüfen, weil diese Kombination
bereits auf dem separaten Betreiber-Stack dokumentiert ist. Vor dem Build neue
Patchstände und Release Notes abgleichen und den ausgewählten ARM64-Digest
festhalten. Die Pi-Erweiterung und lokalen Anpassungen gehören zur Probe.

1. Compose-Konfiguration, Image-ID und installierte App-Quellen erfassen.
   Das bisherige Image sichern. Das ARM64-Zielimage mit derselben geprüften
   ONFUSE-Quelle und ClubUnio-Policy wie das Betreiber-ERP bauen und pinnen.
2. Site-Datenbank, öffentliche und private Dateien, Site-Konfiguration und
   bisheriges Image sichern. Auf isolierter Kopie restaurieren. Die bisherigen
   Pi-Helfer für Owner-Support sicherten für ihren Zweck Datenbank und
   Site-Konfiguration und decken den vollständigen Upgrade-Rückweg allein
   nicht ab.
3. Auf der Kopie die vom bisherigen Add-on verwalteten Felder, Tabellen,
   Einstellungen, Druckvorlagen und referenzierten Dateien inventarisieren.
   Übernahmemapping für Bank-/QR-Einstellungen, strukturierte Adressen und
   historische Zahlungsreferenzen prüfen. Vor der Ablösung von ERPNextSwiss
   alle abhängigen Daten und Vorlagen sichern. Die Ablösereihenfolge auf der
   Kopie testen. `esr_reference` und `custom_clubunio_qrr` auf Konsistenz
   prüfen und belegte Referenzen verlustfrei nach `esr_reference_code`
   überführen. Widersprüche blockieren die Migration. Der Connector muss
   das Zielfeld schreiben und bestätigen, bevor neue Entwürfe aktiv sind.
   Original-PDFs und veröffentlichte Referenzen erhalten.
4. App-Schema, Beleg-/Dateierhaltung, neue QR-PDFs und CAMT-Vorschau,
   DEV-Entwürfe und Status, DEV-/Stage-Owner-Support inklusive Berechtigungen
   sowie Anmeldungen prüfen. Alte QR-Referenzen im CAMT-Test verwenden.
   ONFUSE mit den bestehenden Zahlungssperren abnehmen. Erneute Migration
   und Restore mit dem vorherigen Image testen.
5. Im freigegebenen Wartungsfenster ERP-Schreibjobs pausieren, frische Sicherung
   erstellen und alle sieben Appdienste gemeinsam auf den geprüften Stand
   aktualisieren. Versionen, HTTPS, Integrationslesezugriffe und Worker nachprüfen.
   Bei einem Fehler nach Schemaänderung altes Image und zusammengehörige
   Site-Sicherung im Schreibstopp wiederherstellen. Befunde und Versionen in
   `deploy/PI.md` nachführen.

[Frappe-Empfehlungen zur ERPNext-Aktualisierung](https://docs.frappe.io/cloud/keep-your-erpnext-site-up-to-date),
[ERPNext 16.62.0](https://github.com/frappe/erpnext/releases/tag/v16.62.0),
[Frappe 16.62.1](https://github.com/frappe/frappe/releases/tag/v16.62.1).

- Nur lesendes Runtimeinventar: Site-/Appversionen, Commits, Image-Digests,
  installierte Felder/Unique-Constraints, Policies, aktive Hooks, Scheduler,
  geroutete Hosts. Keine Credentials oder personenbezogenen Inhalte ausgeben.
- Eigenes gepinntes Vereinsimage; vorhandenes Betreiberimage nicht umwidmen.
  Eigene synthetische Sites A/B und isolierte ERP-Kopie für Altconnectorverhalten.
- Swiss-Adaptermatrix: QRR/SCOR/NON, strukturierte Adressen, CHF-Rundung,
  gespeicherte Referenz/PDF-Inhalt/Scan/CAMT-Zuordnung, lokale Erzeugung DE/EN.
  Bestehende gedruckte Referenzen unverändert erhalten.
- Standard-ERP-Prüfung: Customer/Supplier/Contact, Sales/Purchase Invoice,
  Submit/Cancel/Return, Steuer- und Rabattfälle, Payment Entry/Allokation als
  Testbuchung, Journal, Budget, Kostenstelle, Bilanz und Erfolgsrechnung.
- Negative Tests: Site A darf keine Daten/Dateien/Reports aus B erhalten;
  falsche Site/Company/Referenz/Revision/Beträge sperren; Timeout nach Commit
  findet dasselbe Objekt. Mail, Provider und Bankausführung bleiben gesperrt.
- Bestehende Swiss-Policies sowie Owner-CRM/Support und deren Scheduler erhalten.
- Ergebnis: maschinenlesbare Matrix je Fähigkeit mit Version/Artefakthash,
  bestanden/fehlgeschlagen/offen. Erst danach das Zieltemplate freigeben.

## 3. Zielarchitektur und Site-Lebenszyklus

Vereins-Sites erhalten einen eigenen Stack/Bench-Pool neben dem Betreiber-ERP.
Mehrere Vereins-Sites können einen geprüften Pool teilen. Das trennt Datenbanken,
aber nicht Kernel, Worker, Redis oder Ressourcen vollständig; Quoten und
Kapazitätsprüfung bleiben nötig. Neue Pools erlauben spätere Lastverteilung und
getrennte Upgradegruppen. Kein Root-/Docker-Zugriff aus dem Laravel-Webprozess.

### Neue Bausteine und Persistenz (vorgeschlagene Namen)

| Baustein | Aufgabe |
| --- | --- |
| `ErpSiteRegistry` / `erpnext_sites` | Vereins-/Umgebungs-ID, unveränderliche Site-UUID, generierter Host, Pool, Company, Status, Template-/Imageversion; Unique je Verein/Umgebung und Host |
| `ErpNextDestinationResolver` | Bindung aus Registry und kanonischer verschlüsselter Konfiguration auflösen; keine frei eingegebenen Zielhosts |
| `ErpProvisioningService` / `erpnext_provisioning_runs` | Zustand, Idempotenzschlüssel, Schritte, Lease/Fencing, Versuche, geprüfter Ergebnisbeleg und Fehlertyp |
| Abgegrenzter Provisionierungsworker | Authentifizierten Auftrag prüfen; Site/DB anlegen, Template anwenden, prüfen; keine Shellstrings aus Benutzereingaben |
| Frappe-App `clubunio_accounting` | Versionierte Einrichtung, verbindliche Referenzen, fachliche Methoden, eingeschränkte Reports und Upgradepatches |
| `AccountingDocumentLinks` | Unveränderliche Bindung lokaler Beleg ↔ Anbieter/Site/Company/Remote-ID mit Quellenrolle und Migrationslauf |
| `AccountingBalanceProjection` | Anbieterneutrale bestätigte Beträge und Zustände; historische Herkunft und Beobachtungszeit erhalten |
| `AccountingMigrationService` | Snapshot, Mapping, Probe, Abgleich und kontrollierter Wechsel; kein generischer Exportknopf |

`tenant_settings` bleibt kanonische Connector-Credentialquelle; Registry und
Integrationsreferenz halten keine zweite Secretkopie. Ein historischer Link bindet
seine Verbindungsrevision dauerhaft. Vorhandene globale-Origin-Verbindungen werden
explizit als Legacy registriert und unverändert weiterbedient. Keine automatische
Neuzuordnung bestehender ERP-Belege zu einer neuen Site oder neuem Namespace.

### Aktivierungsablauf

1. Berechtigter Vereinsadmin wählt «ClubUnio-Buchhaltung aktivieren». System
   prüft Modulfreigabe, frische Rolle/MFA, vorhandene Verbindung und Migrationserfordernis.
   Bei Bexio öffnet sich stattdessen der Wechselassistent.
2. Wizard sammelt Pflichtdaten aus Abschnitt 4; Vorschau zeigt Kontenplan,
   Kostenstellen, Steuerprofil, Geschäftsjahr, Bank-/QR-Einstellungen und Datenquelle.
3. Nach Bestätigung legt eine lokale Transaktion Site-Reservierung und Outboxauftrag
   an. Aktiver Buchhaltungsanbieter bleibt bis zur Endabnahme unverändert.
4. Worker prüft Manifest, Kapazität und Umgebung; erzeugt Site-/DB-Identität,
   eigene Zugangsdaten und einen zufälligen Adminzugang. Kein Adminsecret in
   Prozessargumenten, Jobpayloads, Logs oder UI. Hostnamen bestehen aus geprüften
   technischen IDs und einem fest verwalteten Suffix, nicht aus Vereinsfreitext.
5. Site nativ erzeugen; nur freigegebene Apps aus gepinntem Image installieren.
   Mail, Bankausführung und nicht freigegebene Hooks bleiben aus.
6. Versioniertes Template anwenden; Referenzconstraints und Rollen installieren;
   eigenen technischen Benutzer ohne System-Manager-/Provisionierungsrechte erstellen.
7. TLS-/Proxyroute ausschließlich aus Registry freigeben. Festen Siteheader aus dem
   Ein-Site-Stack nicht übernehmen; Proxy setzt geprüfte Sitezuordnung und verwirft
   frei mitgelieferte Siteheader. Default-/Unbekannter-Host-Zugriff gesperrt.
8. Firmen-/Feld-/Rechte-/QR-/Reportcheck, Site-A/B-Isolation und erste verschlüsselte
   Sicherung samt Restoreprobe. Keine Testbuchungen in der später aktiven Site belassen.
9. Connectorsecret atomar speichern, Integrationsreferenz prüfen und erst bei
   fachlich bestätigter Einrichtung Anbieter aktivieren. Bei Migration gilt Abschnitt 6.
10. Status im Wizard anzeigen. Wiederholte Klicks und Worker-Neustarts führen
    denselben Lauf fort; kein zweiter Mandant, keine stille Neuanlage nach Timeout.

Zustände: `requested → validating → provisioning → configuring → verifying →
awaiting_finance_review → ready → active`; zusätzlich `failed`, `suspended`,
`decommission_review`. Noch keine Infrastruktur/Quoten freigegeben: `blocked`.
Extern erstellte Ressourcen werden vor Fortsetzung mit Run-ID und Siteidentität
abgeglichen. Keine verteilte SQL-Transaktion vortäuschen. Fehlschläge isolieren
die Site, bewahren Belege und erlauben einen kontrollierten Wiederanlauf.

Deaktivierung stoppt neue Schreibaufträge, erhält Lesezugriff/Exporte und Historie.
Keine automatische Löschung der Datenbank. Endgültige Stilllegung, Aufbewahrung
und Löschung brauchen einen eigenen überprüfbaren Ablauf.

### Verbindlicher Keycloak-Zugang zum ERPNext-Backend

Die erste Freigabe gilt für aktive Vereinsadmins und aktive Benutzer der
Geschäftsstelle (`admin`, `office`) des ausgewählten Vereins. Die Rechte werden
serverseitig anhand der aktuellen Mitgliedschaft und der gebundenen Vereins-Site
geprüft. ERPNext verwendet persönliche Benutzer und fachlich begrenzte Rollen.
Ein ClubUnio-Vereinsadmin erhält daraus keine Frappe-System-Manager-Rolle.

1. In ClubUnio unter Finanzen «ERPNext öffnen» anbieten. Derselbe Einstieg
   ersetzt die direkten ERPNext-Links bei verknüpften Belegen. Der Link öffnet
   einen neuen Tab mit `noopener`. ClubUnio prüft die Rechte erneut beim Aufruf
   und löst die aktive Site sowie das Belegziel aus den gespeicherten Bindungen
   auf. Der Browser bekommt nur ein internes Ziel der gebundenen Site.
2. Die ERP-Site startet den Keycloak-OIDC-Flow direkt, inklusive `state` und
   Prüfung der einmaligen Antwort. Pro Site einen vertraulichen Client mit
   exakter HTTPS-Callback-URI und PKCE S256 verwenden. Das Ziel ist derselbe
   Keycloak-Realm über denselben Login-Host wie bei ClubUnio. Die Browser-
   Navigation zu Keycloak läuft im neuen Tab auf oberster Ebene. So kann
   Keycloak sein eigenes SSO-Cookie lesen. ERPNext setzt nach erfolgreicher
   Rückkehr sein separates Site-Cookie. Bei abgelaufener Keycloak-Sitzung oder
   erforderlicher MFA zeigt Keycloak den entsprechenden Anmeldeschritt an.
3. Beim ersten Absprung über ClubUnio legt ERPNext nach erfolgreicher
   Keycloak-Anmeldung das persönliche Konto automatisch auf der gebundenen
   Vereins-Site an. Vor der Anlage beim Rückruf die aktuelle ClubUnio-Rolle
   erneut prüfen. Die eindeutige Bindung aus Site, vertrauenswürdigem Issuer
   und `sub` führt auch bei Doppelklicks und späteren Anmeldungen zum selben
   Konto. Eine E-Mail-Änderung ändert diese Bindung nicht. Die automatische
   Anlage gilt ausschliesslich für Vereinsadmins und Geschäftsstelle und
   vergibt nur die für die jeweilige Rolle vorgesehenen ERP-Rechte.
4. Sobald eine Person keine der beiden berechtigten Rollen mehr hat oder ihr
   ClubUnio-Konto deaktiviert wird, automatisch den Zugang zur betroffenen
   ERP-Site sperren und deren aktive ERP-Sitzungen beenden. Konto und bisherige
   Belegzuordnung bleiben erhalten. Callback, direkter ERP-Aufruf und bestehende
   ERP-Sitzungen müssen die Site-Berechtigung durchsetzen. Keycloak-Logout und
   ERP-Sessionende auf der Zielversion separat nachweisen.
5. Als Aktivierungsvoraussetzung die Browserabnahme mit separaten Vereins-Sites
   in DEV durchführen und danach auf Stage wiederholen. Prüffälle sind Admin
   und Geschäftsstelle mit aktiver Keycloak-Sitzung und frischem ERP-Cookie,
   Erstanlage und wiederholte Anmeldung mit demselben Konto, abgelaufene
   Sitzung mit MFA, Belegziel nach Login, Rollenentzug bei offenem Tab,
   direkter ERP-Link ohne Rolle und Zugriff auf einen fremden Verein.
   Firefox/Chromium und Safari mit blockierten Drittanbieter-Cookies abdecken.

Für Figma den Einstieg «ERPNext öffnen» und die Zustände Anmeldung erforderlich,
Zugriff verweigert und Site wird eingerichtet aufnehmen. Alle sichtbaren Texte
und Barrierefreiheitslabels in DE/EN pflegen. Die bestehende persönliche
Keycloak-Anbindung des Betreiber-ERP dient als technische Referenz.
[Betreiber-SSO](CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md),
[Keycloak OIDC](https://www.keycloak.org/securing-apps/oidc-layers),
[Frappe Social Login](https://docs.frappe.io/framework/user/en/guides/integration/social_login_key).

## 4. Das Vereins-Template `ch-club-v1`

Template bedeutet deklarative, versionierte Konfiguration plus migrationsfähige
Frappe-App. Kein Klonen einer benutzten Datenbank, keine Übernahme von SSO-IDs,
Schlüsseln, Mitgliedern oder Bankkonten aus einem Musterverein.

### Pflichtangaben und fachliche Profile

- Rechtlicher Vereinsname, strukturierte Adresse/Land, Vereinssprache DE/EN,
  Kontaktperson; CHF und Europe/Zurich als expliziter Startstandard.
- Geschäftsjahr mit tatsächlichem Beginn/Ende; Sportsaison ist eine getrennte
  Dimension. Buchungsstart, Eröffnungssaldi und gegebenenfalls Migrationsstichtag.
- Explizite Wahl «nicht MWST-pflichtig» oder geprüfter MWST-Prozess mit gültigen
  Angaben. Steuerbefreiung nicht aus der Rechtsform ableiten. Steuerkennzeichen,
  Gültigkeitszeiträume und historische Sätze als versionierte Daten pflegen.
- IBAN und optional QR-IBAN, Begünstigter, QRR/SCOR/NON passend zur Kontenart;
  bei fehlenden Daten Einrichtung als unvollständig markieren, keine Beispielbank.
- Verantwortliche für Rechnungserstellung, Freigabe, Buchung, Abschluss und Revision.

### Inhalt des Basistemplates

| Paket | Konkreter Inhalt |
| --- | --- |
| Kontenplan | Schweizer Vereinsvorlage mit Bank/Kasse, Debitoren/Kreditoren, Vereinsvermögen, Beiträgen, Sponsoring/Spenden, Veranstaltungen, Trainings-/Spielbetrieb, Material, Infrastruktur und Verwaltung; klare Clearing-, Rundungs- und Abgrenzungskonten |
| Fachmapping | Stabile Codes für Beitrag, Eintritt, Sponsoring, Spende, Anlass, Vermietung und Spesenarten; Zuordnung zu Artikel/Konto/Steuerprofil statt einem einzigen Sammelartikel |
| Dimensionen | Kostenstelle Team/Abteilung; Projekte/Anlässe und Sportsaison separat. Historische Teamzuordnung bleibt bei Saisonwechsel erhalten |
| Stammdaten | Kunden-/Lieferantengruppen und Einheiten; keine automatischen neuen Mitgliedschaften aus Finanzkontakten |
| Dokumente | Rechnungsnummernkreise ab Aktivierung, Zahlungsziele, DE/EN-Rechnung/QR, Gutschrift, Mahnung und Revisionsausgabe; Originalnummern importierter Belege als eigene Referenz |
| Felder | Eindeutige ClubUnio-Referenz, Site-/Tenantidentität, Quellprovider/-objekt/-firma, Migrationslauf und Quellenhash; Name/Index je ERP-DocType in P0 validieren |
| Rollen | Kassier, Finanzfreigabe, Rechnungserstellung, Team-Budgetleser, Revisor lesend; technische Integration separat. Bestehende ClubUnio-Rollen und Modulrechte bewusst abbilden |
| Sicherung | Sitebezogene verschlüsselte DB-/Datei-/Konfigurationssicherung, separater Recovery-Key, Offsiteziel und getesteter Einzel-Site-Restore |
| Betrieb | Quoten, begrenzte Workerjobs, Fehlerübersicht, Sicherungsalter, zertifizierte Template-/App-/Imageversion und Scheduler-Allowlist |

Kontennummern und fachliche MWST-Zuordnungen vor `v1` durch Kassier/Revisor
abnehmen. Template-Updates sind additive Patches mit Vorprüfung und Diff.
Vereinsindividuelle Konten, Bezeichnungen und manuelle Zuordnungen niemals
überschreiben. Neue Pflichtwerte führen zu einer Prüfaufgabe statt zu erfundenen
Werten. Sprachunabhängige Codes von DE/EN-Bezeichnungen trennen; freie Texte
nicht übersetzen oder ersetzen. Dokumentensprache je Empfänger, dokumentierter
Fallback auf Vereinssprache; fehlender Katalog ist ein Releasefehler.

## 5. Bexio-Parität und ERPNext-Erweiterungen

«Alle Funktionen» wird als vollständiges, testbares Verzeichnis geführt:
(A) sämtliche heute in ClubUnio vorhandenen Bexio-Fachaktionen einschließlich
API/App/KI und Sandboxschutz; (B) zusätzliche im konkreten Bexio-Vereinskonto
genutzte Funktionen; (C) ERPNext-Erweiterungen. Für B erfolgt in P0 ein lesendes
Inventar plus Nutzungsabnahme. Ein nicht integriertes Bexio-Produktmodul darf
nicht stillschweigend als migriert gelten. Jede Zeile erhält Quelle, Rechte,
Status-/Betragsvertrag, Testfälle und Umgebungsfreigabe.

| Fachbereich | ERP-Stand heute | Verbindliche Arbeit / Abnahme |
| --- | --- | --- |
| Kontakte, Familien, gesetzliche Vertreter, Rechnungsempfänger | Gezielte Member-Synchronisation als Customer/Supplier; Export nimmt Mitglied | Alle aktiven Mitglieder automatisch als Kunden abgleichen. Gemeinsame Empfängerauflösung, unabhängige Kontakte sowie bestehende Bindungen und Adressen erhalten. Kind und Zahler als getrennte Personen testen. |
| Beiträge, Eintritt, Rabatte, Raten, Sammelläufe | Einfacher Entwurf | Gleiche lokale Berechnung, Positionsstruktur, Mengen, Nachlässe und Termine; Centvergleich je Position/Steuer/Gesamtbetrag |
| Allgemeine Rechnungen, Artikel, Konten, MWST | Ein Artikel/Konto, steuerfrei | Mehrere Artikel/Konten, gemischte Steuern, inklusive/exklusive Preise soweit fachlich freigegeben, historische Steuersätze |
| Freigeben, Versand, PDF, QR, Mahnung | Entwurf/Status/ERP-Link | Providerneutrale Vorschau/Freigabe/Submit/Versand/Mahnaktion mit eigenem Journal und Dublettenschutz; Versand nur ein führender Kanal |
| Storno, Gutschrift, Beitragskorrektur | ERP-Cancelstatus lesen | Native Cancel/Return-/Korrekturregeln, bezahlte Belege nicht blind stornieren; Periodensperre und Zahlungsallokation beachten |
| Teilzahlung, Überzahlung, Guthaben, Rückerstattung | Grober Dokumentstatus | Betragssicht für Soll, zugeordnete Eingänge, Gutschriften, offenen Rest, unzugeordnetes Guthaben und Erstattungsreservierung; Erstattungsvorschlag ≠ Bankzahlung |
| Spesen, Lieferantenrechnungen, Anhänge | Steuerfreier Mitgliederspesenentwurf ohne Anhang | Lieferanten unabhängig von Mitgliedern, Steuern, private Dateianhänge, Freigaben und wiederkehrende Statusprojektion |
| Rechnungsimport und Originalarchiv | Bexio-Import vorhanden | Providerneutrale Originalansicht und Links, Herkunftsschutzhinweise, kein zweiter normaler Export alter Rechnungen |
| Sponsorenlauf | Bexio-eigener Client | Kontakt/Rechnung/Freigabe/PDF/Versand/Status über gemeinsame Fachaktionen; Kampagnen-/Zweckbindung erhalten |
| API, mobile Rechnungssicht und KI | Bexio-spezifische Aktionen/Tools vorhanden | Providerneutrale Fähigkeitsauflösung; bestehende API kompatibel halten und Bexio-only-Aktionen auf ERP nicht fehlleiten |
| Zahlungsanbieter | Separates Zahlungsframework | Bestehendes Routing je Zweck erhalten, Ereignisse genau einmal zuordnen; PSP-Erfolg nicht mit gebuchtem Bankeingang gleichsetzen |
| Test-/Sandboxaktionen | Bexio-Finanzfixtures mit eigenen Schranken | ERP-Gegenstücke nur in isolierter Sandbox; keine automatische Produktionsfreigabe aus Parität ableiten |
| Hauptbuch, Bilanz, Erfolgsrechnung | Nicht in ClubUnio | ERP-Reports mit Kontenblatt/Beleg-Drilldown und Revisionsrechten |
| Budget, Team-/Anlassrechnung | Teilweise lokale Saisonansichten | ERP-Budget/Kostenstellen/Projekte verknüpfen, Ist/Budget/Forecast unterscheiden |
| Abschluss, Abgrenzung, Anlagen | Nicht integriert | Nach Parität: geführter Abschluss, Sperrperioden und Abschreibungen; fachliche Abnahme je Fähigkeit |
| Angebote, Aufträge, weitere ERP-Module | Kein Paritätsnachweis | In Bexio-Nutzungsinventar aufnehmen; benötigte Abläufe als eigener Ausbau, keine Pauschalzusage zu Lager/Lohn/Steuerübermittlung |

Providerneutrale Fähigkeiten umfassen z. B. `invoice.create_draft`, `invoice.submit`,
`invoice.cancel`, `invoice.pdf`, `invoice.send`, `invoice.read_balance`,
`credit_note.create`, `purchase_invoice.create_draft`, `attachment.upload`,
`bank_statement.preview`, `bank_statement.reconcile`, `report.read`.
Die Namen sind ein Vorschlag; der verbindliche Vertrag entsteht in P1.
Jede Fähigkeit hat getrennte Konfigurations-, Rollen- und Umgebungsfreigaben.

HTTP-Schreibaktionen aus langen SQL-Sperrtransaktionen schrittweise in dauerhafte
Aufträge/Outbox mit Lease und Reconciliation verschieben. Die bestehenden
Referenz-/Schreibschutzregeln bleiben bis zur getesteten Ablösung erhalten.

### Automatischer Mitgliederabgleich und ERPNext-Nummer im Dossier

Für Vereine mit aktivierter ERPNext-Buchhaltung erhält jedes aktive Mitglied
einen Kundenstammsatz auf seiner Vereins-Site. Bei der Aktivierung werden alle
aktiven Mitglieder batchweise übernommen. Neuaufnahmen, Mutationen und
Wiederaufnahmen lösen den Abgleich automatisch aus. Ein regelmässiger
Kontrolllauf holt ausgefallene Aufträge nach. Die bestehende
`ErpNextMemberSyncService` ist die technische Grundlage.

ClubUnio führt die Mitgliedsstammdaten. Der Abgleich überträgt die benötigten
Stammdaten wie Name, Rechnungsadresse und Geschäftskontakt. ERPNext führt
Buchungen und ERP-Kontierung. Ein Mitglied kann einen eigenen Kundenstammsatz
haben und trotzdem einem Elternteil oder einer Firma als Rechnungsempfänger
zugeordnet sein. Lieferantenzuordnungen entstehen bei Bedarf aus einem
Spesen- oder Lieferantenvorgang. Eine Kunden- oder Lieferantenzuordnung erteilt
keinen Login-Zugang.

Im Mitgliederdossier sehen berechtigte Personen die bestätigte
**ERPNext-Kundennummer**, bei vorhandener Zuordnung auch die
**ERPNext-Lieferantennummer**, den letzten erfolgreichen Abgleich und offene
Fehler. Die Nummern werden aus ERPNext übernommen und sind im Dossier lesend.
Die technische Verknüpfung enthält je ERP-Site und Datensatztyp die stabile
ClubUnio-Referenz, die ERPNext-Dokument-ID und die angezeigte Nummer. Die
Nummer eines abweichenden Rechnungsempfängers wird separat angezeigt.

Ein erneuter oder paralleler Abgleich muss denselben ERPNext-Stammsatz
wiederfinden. Geprüfte Bexio-Migrationszuordnungen werden vor dem ersten
Vollabgleich berücksichtigt. Mehrdeutige Zuordnungen gehen in eine Prüfliste.
Bei Austritt enden die laufenden Mutationen am ERP-Stamm. Nummern und
Belegbezüge bleiben im Dossier erhalten und werden bei einer Wiederaufnahme
wiederverwendet. Abnahmefälle umfassen den vollständigen Erstabgleich,
Neuaufnahme, Adressänderung, getrennten Rechnungsempfänger, Konflikt,
Wiederholung und Austritt mit offenen Posten.

## 6. Bexio → ERPNext: Migrationswerkzeug und Wechselvertrag

Ein Anbieterwechsel ist ein eigener geführter Prozess. Reguläre ERP-Exportdienste
weisen heute Bexio-verknüpfte/alte Belege bewusst ab; diese Guards bleiben aktiv.
Die Migration erhält einen separaten, streng gebundenen Importpfad mit
Quellmanifest, Stichtag und Übergangslinks.

### Zwei explizite Verfahren

**Standard: Stichtagswechsel**, möglichst am Geschäftsjahresbeginn. Übernahme
von Konten/Stammdaten, abgestimmten Eröffnungssaldi, offenen Debitoren/Kreditoren,
Guthaben und zugehörigen Originalbelegen. Abgeschlossene Bexio-Jahre bleiben
vollständig recherchierbar im Quellenarchiv. Für jede Detail-OP wird das passende
Debitoren-/Kreditoren-Sammelkonto aus dem pauschalen Eröffnungsimport ausgespart
oder exakt über ein kontrolliertes Migration-Clearing ausgeglichen. Keine erneute
Umsatz-/MWST-Buchung bereits enthaltener historischer Leistungen.

**Erweitert: vollständige Historienmigration.** Erst nach Datenverfügbarkeit und
fachlicher Probe freigeben. Für jeden Geschäftsvorfall wird eine Buchungsquelle
festgelegt: native rekonstruierte Belegbuchung ODER importiertes Journal.
Dasselbe Ereignis nicht zusätzlich als Rechnung, Zahlung und Journal buchen.
Nicht rekonstruierbare Historie bleibt mit Original im Archiv; ohne ausdrücklich
akzeptierte Abdeckung keine Aussage «vollständig übernommen».

### Vorgesehene Bedienung des Werkzeugs

Neue CLI-Familie `clubunio:accounting-migrate` (noch nicht implementiert):

| Schritt | Geplanter Befehl | Ergebnis |
| --- | --- | --- |
| Inventar | `inspect --tenant=<id> --source=bexio` | Lesender Abdeckungsbericht: Objekte, Datenzugang, Firmenbindung, Zeiträume, offene Fälle |
| Snapshot | `snapshot --run=<uuid>` | Verschlüsselter kanonischer Export, Originaldateien, Quellenhashes, Pagination-/Vollständigkeitsbeleg |
| Mapping | `map --run=<uuid>` | Konten/Steuern/Artikel/Kontakte/Banken/Dimensionen zuordnen; Unklarheiten als Prüfaufgaben |
| Probe | `rehearse --run=<uuid> --target=<isolated-site-id>` | Import ausschließlich in eigene Testsite; Wiederholung und Abgleich |
| Abgleich | `reconcile --run=<uuid>` | Zahlenbericht und Blocker; keine implizite Freigabe |
| Plan | `plan-cutover --run=<uuid>` | Exakter Stichtag, Ziel-Site, geprüfte Artefakte, Deltafenster, Restaufgaben und Rückweg |
| Wechsel | `cutover --run=<uuid> --approved-plan=<id>` | Erst nach freigegebener Betriebsumstellung und Releasegate; exakter finaler Abgleich, atomare lokale Aktivierung |

Keine Befehle aus dieser Tabelle sind bereits verfügbar oder jetzt auszuführen.
Die Standardausführung bleibt Dry-Run/Probe; ein Schreibziel wird serverseitig
aus dem Lauf ermittelt, keine beliebige URL als Ziel akzeptieren.

### Datenumfang und Konflikte

- Firmenidentität und berechtigte API-Scopes zuerst prüfen. Bexio bleibt lesende
  Quelle; keine automatische Kündigung, kein Storno/Versand in Bexio.
- Kontenplan, Steuerkatalog inklusive historischer Gültigkeit, Artikel/Einheiten,
  Kunden/Lieferanten/weitere Kontakte, Bankkonten und Zahlungsbedingungen.
- Ausgangs-/Eingangsbelege, Status, Positionen, Zahlungsallokationen, Gutschriften,
  Überzahlungen, offene Posten, Anhänge und Original-PDFs; lokale ClubUnio-
  Korrekturen separat erfassen und gegen Quellwerte abgleichen.
- Journal, Summen-/Saldennachweise und gegebenenfalls Bilanz/Erfolgsrechnung aus
  verfügbaren API-/Exportwegen; weitere im Verein genutzte Bexio-Module inventarisieren.
- Bexio dokumentiert nicht alle Funktionen über die API; insbesondere nennt die
  API-FAQ Gutschriften als nicht verfügbar. Deshalb Originalexport-/Archivweg
  und manuelle Abnahme für nicht vollständig zugängliche Objekte vorsehen.
  Berechtigungen und reale Exportierbarkeit je Verein prüfen, keine Vollständigkeit erfinden.
- Kein Kontaktmerge nur aufgrund von Namen/E-Mail. Vorhandene Bexio-/ClubUnio-IDs,
  Vertreter und Rechnungsempfänger erhalten; gelöschte Kontakte über belegte
  Originalempfänger rekonstruieren oder als Prüfaufgabe führen.
- Unveränderte gedruckte QR-Referenzen, IBAN, Originalnummer, Belegdatum,
  Fälligkeit, Währung und Steuerbasis erhalten. Bankeingänge nach Stichtag können
  alte Referenzen betreffen; Aliasregister löst diese auf genau einen offenen Posten.
- Stornierte Belege nicht neu fällig machen. Teilzahlungen, nicht zugeordnete
  Vorschüsse und Gutschriften als eigene Beträge/Allokationen abbilden.
- Noch laufende PSP-Checkouts, verspätete Webhooks, Rücklastschriften und mögliche
  Bexio-Zahlungseingänge in den Cutoververtrag aufnehmen; keine doppelte Zahlungserfassung.

### Konsistenz, Sicherheit und Umschaltung

Snapshot ist kein atomarer API-Datenbankdump: Seitenzählung/IDs und Hashes prüfen,
RateLimit-Header/429 beachten und während eines vereinbarten Schreibstopps einen
abschliessenden Delta-/Löschabgleich durchführen. Geänderte/fehlende Quellobjekte
blockieren den Plan bis zur Klärung. Rohdaten, Dateien und Personenmapping bleiben
verschlüsselt ausserhalb des Repositorys; Logs enthalten nur technische IDs/Zahlen.

Unique-Mapping je `(source_company, source_type, source_id, target_site)` und
versionsgebundener Payloadhash. Gleicher Lauf: wiederanlaufbar. Neues Quellbild
nach bestätigtem Import: Konflikt statt stiller Überschreibung. Bestätigte native
Finanzbelege werden über Gegenbuchung/Korrektur behandelt, nicht per SQL umgeschrieben.

Freigabekriterien je Stichtag und Währung:

- Anzahl/Abdeckung jedes Objekttyps, Originaldateihashes und Quellen-/Ziellinks.
- Soll = Haben; Summen je Konto; Debitoren/Kreditoren nach Partner und Fälligkeit;
  Bank/Kasse, Gutschriften, Vorauszahlungen, offener Rest und Steuerwerte.
- Abgleich mit bestehenden lokalen ClubUnio-Korrekturen; keine pauschale
  Übernahme älterer Providerbeträge über bestätigte lokale Berichtigungen.
- Keine ungeklärten Finanzdifferenzen. Zulässige technische Rundung nur als
  ausdrücklich zugeordnete und bestätigte Buchung, keine verdeckte Toleranz.
- Wiederholung erstellt keine weiteren Finanzbelege. Unterbrechung/Timeout
  nach Remotecommit wird ohne Doppelbuchung wiederaufgenommen.
- Vorher-/Nachhersicherung und isolierter Einzel-Site-Restore bestanden.
- Finale Freigabe durch zuständigen Kassier; Vier-Augen-Freigabe für historische
  Buchungen, Saldenübernahme und Cutover im Produkt vorsehen.

Beim Wechsel bleiben Bexio-ID und Herkunft dauerhaft erhalten. Ein neuer
ERP-Link wird ergänzend angelegt; Originalimport wird nicht zum normalen
bearbeitbaren ClubUnio-Entwurf umetikettiert. Für migrierte offene Posten führt
danach ERPNext die Salden; historische Bexio-Daten sind Archivquelle. Das Modell
unterscheidet Archivlink und aktive Buchungsquelle, damit Dashboards nicht doppelt zählen.

Vor erster echter Zielbuchung ist der Rückweg ein Abbruch des vorbereiteten
Wechsels. Nach Aktivierung und neuen Buchungen: Schreibstopp, Ereignisabgleich
und kontrollierte Rückmigration/Forward-Fix; kein einfaches Zurückschalten des
Dropdowns und kein pauschaler Datenbankrestore.

## 7. Vereinfachte ClubUnio-Oberfläche

Vor der Umsetzung entstehen die Desktop- und Mobilansichten als bearbeitbare
Figma-Layouts im bestehenden Corporate Design. Grundlage sind die
[ClubUnio-Designbibliothek](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto)
und ihre Komponenten, Farbvariablen und Typografie. Für die Abnahme gehören
DE/EN, Rollenansichten sowie leere, fehlerhafte und veraltete Datenstände dazu.
Die Entwürfe werden erst nach einem separaten Startsignal erstellt.

Die vorhandene Filament-Oberfläche weiterverwenden. Einstieg «Finanzen» mit
Übersicht, Einnahmen/Rechnungen, Ausgaben/Spesen, Bankabgleich, Budget und
Berichte/Abschluss. Technische ERP-Feldnamen, API-Schlüssel und Konten-IDs
gehören in die Plattformverwaltung, nicht in den normalen Vereinswizard.

| Nutzer | Standardansicht und Aktionen |
| --- | --- |
| Kassier | Pendenzen, Kontostand, offene Posten; Rechnung, Belegprüfung, Bankimportvorschau, Zuordnung und Berichte |
| Vorstand | Aggregierte KPIs, Budget und Entwicklung; personenbezogene Details nur mit zusätzlichem Recht |
| Teamverantwortliche | Ausschließlich freigegebene eigene Teamkosten/Budgets und eigene Spesen |
| Revisor | Lesender Abschluss-/Beleg-/Journalzugriff und Export, keine Buchungs-/Versandaktion |
| Mitglied/Vertretung | Nur eigene berechtigte Rechnungen/Belege und bestehende Zahlungswege |
| Plattformbetrieb | Technische Einrichtung/Health; fachliche Einsicht nur über bestehenden auditierten Supportzugriff |

Jede Aktion erklärt den fachlichen Effekt: Entwurf, freigeben/buchen, versenden
und Bankzahlung bleiben getrennt. Fehler führen zur prüfbaren Pendenz mit
Wiederanlauf; kein unbestätigter Erfolg nach Timeout. ERP-Expertenzugang nur als
Zusatz für berechtigte Personen, mit persönlicher Identität statt Servicekonto.
UI, API, Exporte, Validierung und Barrierefreiheitslabels DE/EN über Kataloge.

Vor Entwicklung: fünf klickbare Abläufe anhand realistischer synthetischer
Vereinsfälle abnehmen: Neueinrichtung, Beitrag an Elternteil, Lieferantenbeleg,
Teilzahlung/CAMT-Zuordnung und Bexio-Wechsel. Danach Desktop/Mobile sowie
Tastatur-/Screenreader-Prüfung; bestehende App-/Vertreterrechte gezielt erhalten.

## 8. Finanz-Dashboards: Kennzahlenvertrag

ERP ist Quelle bestätigter Buchhaltungswerte, ClubUnio Quelle von Mitgliedschaft,
Beitragsanspruch, Saison/Team und lokalen Freigabeaufgaben. Neue anbieterneutrale
Projektionen werden parallel aufgebaut und gegen die alten Bexio-Anzeigen
verglichen, bevor Leser umgestellt werden. Fehlende ERP-Werte sind «nicht
verfügbar», niemals CHF 0. Entwürfe separat von gebuchten Werten anzeigen.

| KPI | Verbindliche Berechnung / Quelle |
| --- | --- |
| Liquidität | Summe gebuchter Bank-/Kassenkontosalden zum Stichtag; Buchsaldo getrennt von letztem Bankauszugstand und dessen Datum |
| Offene Forderungen | Positive bestätigte Restbeträge gebuchter Ausgangsrechnungen nach Zahlungs-/Gutschriftallokation; Kundenguthaben separat |
| Überfällige Forderungen | Teilmenge offener Forderungen mit Fälligkeit vor lokalem Stichtag; Alter 1–30/31–60/61–90/>90 Tage und offene Anzahl |
| Offene Verpflichtungen | Restbeträge gebuchter Eingangsrechnungen; freigegebene noch ungebuchte Spesen separat als erwarteter Abfluss |
| Jahresergebnis | Gebuchter Nettoertrag minus gebuchter Nettoaufwand im gewählten Geschäftsjahr; keine Zahlungseingangssumme als Umsatz verwenden |
| Budgetabweichung | Ist minus Budget je Konto/Kostenstelle im gleichen Zeitraum; Aufwand-/Ertragsvorzeichen und fehlende Budgets deutlich ausweisen |
| Beitragsquote | Bestätigt auf Beitragsforderungen zugeordnete Zahlungen / gültige fällige Beitragsforderungen nach Gutschriften; Überzahlungen nicht auf mehr als 100 % addieren; Nenner 0 = nicht verfügbar |
| Team-/Anlassergebnis | Gebuchte zugeordnete Erträge minus Aufwände je Dimension; nicht zugeordnete Beträge sichtbar; Saison und Geschäftsjahr getrennt |
| Liquiditätsvorschau | Startliquidität + erwartete Einzahlungen − erwartete Auszahlungen über 30/60/90 Tage; Annahmen/offene Posten/Termine sichtbar, ausdrücklich Prognose |
| Finanzpendenzen | Ungeprüfte Belege, nicht zugeordnete Bankzeilen, fehlende Kontierung, unbestätigte Operationen und veralteter Abgleich |

Jede Karte trägt Zeitraum/Stichtag, CHF, Datenstand, Quelle und Drilldown zur
genau passenden Beleg-/Buchungsliste. Keine Vermischung mehrerer Währungen ohne
belegte Umrechnung. Änderungen/Rücknahmen/Stornos invalidieren die Projektion;
bezahlte und historische Belege werden weiter kontrolliert.

Snapshots werden begrenzt pro Site/Zeitraum berechnet, nicht per Live-ERP-Aufruf
für jede Karte. Cache nach Tenant/Site/Periode/Berechtigungsumfang trennen;
Rechte vor jedem Drilldown/Export frisch prüfen. Erste Zielwerte: relevante
Statusdaten im Normalbetrieb innerhalb von fünf Minuten, sichtbare Warnung nach
15 Minuten ohne erfolgreichen Abgleich; Dashboard-p95 unter zwei Sekunden bei
100k Buchungszeilen je Testsite. Diese Werte sind Abnahmeziele, noch keine Messwerte.

## 9. Arbeitspakete, Abhängigkeiten und Done-Kriterien

| Paket | Umsetzung | Abschlussnachweis |
| --- | --- | --- |
| P0 Bestand und Upgradeprobe | Lesendes Runtimeinventar, Pi-Upgrade und ONFUSE-Ablöseprobe, Bexio-Nutzungs-/API-Abdeckung, Rollen-/Kontenplanworkshop, Kapazitätsmessung | Native ONFUSE-Kompatibilitätsmatrix, verlustfreie Pi-Migrationsprobe und Rücksicherung, schriftlicher Template-/Funktionsumfang |
| P1 Finanzverträge | Gemeinsamer Empfänger, Dokumentlinks, Betrags-/Statusprojektion, Fähigkeiten, Rechte, Verbindungsversionen und Legacyresolver | Bexio-Referenzfälle ergeben gleiche Werte; Bexio-/ERP-Grenzen erhalten; alte APIs kompatibel |
| P2 Template | Frappe-App, deklaratives CH-Template, Rollen/Referenzen/Reports, DE/EN, versionierte Patches | Zwei frische Sites identisch eingerichtet ohne Secrets/Datenkopie; Repeat ohne zusätzliche Fachobjekte; Anpassungen bleiben bei Upgrade |
| P3 Provisionierung | Registry, Worker, Outbox, Routing/TLS, Secrets, Zustände, Sicherung/Offsite/Restore, Wizard | Doppelklick, Crash je Schritt, Kapazitätsmangel, Hostmissbrauch und A/B-Isolation bestanden; keine Anbieterumschaltung vor `ready` |
| P4 Parität | Rechnungen/Steuern/Artikel, Spesen/Lieferanten/Dateien, Submit/Cancel/Gutschrift, Bankstatus, Beiträge, Sponsorenlauf, API/App/KI | Jede heutige ClubUnio-Bexio-Aktion besitzt freigegebene ERP-Entsprechung oder nachvollziehbaren Blocker; keine offene Pflichtzeile vor Wechsel |
| P5 Migration | CLI-Familie/Wizard, Snapshot, Mapping, Eröffnungs-/OP-Import, Archiv, Delta/Cutover, später Historienmodus | Probe mit gelöschten Kontakten, Teil-/Überzahlung, Gutschrift, Storno, verspätetem Zahlungseingang; null ungeklärte Finanzdifferenzen; Wiederholung/Restore bestanden |
| P6 UX/KPIs | Gemeinsame Finanznavigation, Projektionen, Karten/Charts/Drilldowns, Revisionsansicht | Fachliche Beispielrechnung je KPI, Rollen-/DE/EN-/Mobileabnahme, Datenalter und Performanceziele erfüllt |
| P7 Pilot/Release | Zuerst synthetisch DEV, dann Stage; separat genehmigter Pilotverein und geprüfter PROD-Release | Vollständige Suites, native PostgreSQL-/ERP-Abnahme, Releasegate, Sicherung/Restore, Kassierabnahme und dokumentierter Rückweg |
| P8 Erweiterungen | Anlagen, Abgrenzungen, erweiterter Abschluss, Angebote/Aufträge nach Nutzungsinventar | Eigene Fähigkeiten/Fachtests; keine automatische Aktivierung weiterer ERP-Module |

Abhängigkeiten: P0 → P1/P2 → P3; P4 baut auf P1/P2 auf. P5-Entwurf nach P0,
Cutover erst nach P3/P4 und abgenommenen P6-Betragssichten. P6 kann nach P1
mit synthetischen Projektionen beginnen. P7 erst nach allen Pflichtabnahmen.
Kein Terminversprechen vor dem P0-Spike; Migrationstiefe und tatsächlich genutzte
Bexio-Module bestimmen den grössten noch offenen Aufwand.

### Verbindliche Prüfungen und Releasegrenzen

- Neue Tests prüfen Finanzinvarianten, Isolation, Wiederanlauf, Rollen,
  Quellenbindung und realen ERP-Vertrag; keine blossen Implementierungsspiegel.
- Vor jedem Push `python tools/pre-push-checks.py` vollständig für den exakten
  Commit; Hook `.githooks` aktivieren und anschliessend GitHub-Status dieses
  Commits prüfen. Gezielte Prüfungen sind kein Ersatz.
- Native ERP-/PostgreSQL-Tests auf isolierten Datenbanken mit synthetischen
  Fachfällen; keine echten Bankzahlungen oder ungewollte Nachrichten.
- PROD und Betriebsumstellungen nur nach gesonderter Freigabe und über
  `CLUBUNIO-PROD-RELEASE-GATE.md` / `tools/prod-release-svs-gate.py`.
  Reines Site-Provisionieren, Daten-/Konfigurationspromotion und Imagewechsel
  brauchen einen ausdrücklich passenden Betriebs-/Releasevertrag.
- Automatische Aktivierung eines Vereins aktiviert keine globale SaaS-Plattform,
  SMTP, PSD-/EBICS-Anbindung, Storefreigabe oder Bankausführung.
- Nach Releases Dokumentation/Migrationsplan und Belege nachführen, gezielt
  nachprüfen, eigene Änderungen committen/synchronisieren; fremde Änderungen erhalten.

## 10. Website-Add-ons für bestehende Vereinswebsites

Auch die CMS-Einrichtung, deren Vorschau und die öffentlichen Einbettungen
werden vor der technischen Umsetzung als bearbeitbare Figma-Layouts gestaltet.
Die ClubUnio-Oberfläche folgt dem Corporate Design. Auf der Vereinswebsite
lassen sich die im Entwurf definierten Vereinsfarben und Darstellungsvarianten
anwenden. Die Layoutprüfung umfasst schmale und breite Einbettungen sowie die
Vorschau im Editor.

Eigener Produktstrang parallel zur Buchhaltung. Ein gemeinsamer ClubUnio-Vertrag
liefert die öffentlichen Inhalte. Die CMS-Erweiterungen übernehmen Einrichtung,
Vorschau und Darstellung im jeweiligen Editor. Ein universeller Einbettungscode
deckt auch andere Websites ab.

| Paket | Inhalt und Abnahme |
| --- | --- |
| W1 Gemeinsame Einbettung | Spielplan, Trainingszeiten, Teamübersicht und Platzstatus. Auf den dokumentierten Website-Lesefunktionen aufbauen. ClubUnio verwaltet Veröffentlichung, Verein, Teamfilter und DE/EN. |
| W2 Erste CMS-Erweiterung | Das CMS des ersten Pilotvereins zuerst. Installierbares Paket, Vorschau, Sprache, Teamfilter und Farben. Ein Webmaster kann ein Element einrichten und eine Änderung aus ClubUnio auf der bestehenden Website sehen. |
| W3 Weitere CMS und Formulare | WordPress-Plugin mit Blöcken und Shortcodes, Joomla-Module mit eigener Komponente bei Bedarf für eigenständige Seiten, TYPO3-Extension mit Inhaltselementen. «Mitglied werden» und «Probetraining» nutzen den bestehenden ClubUnio-Anmeldeablauf mit direktem Link als Rückfall. |
| W4 Ausbau | Sponsoren und öffentliche Vereinsagenda ergänzen, sobald Freigaben und Datenverträge definiert sind. Für suchrelevante Inhalte serverseitig gerendertes HTML prüfen. |

CMS-Connectoren verwenden die Website-API serverseitig mit begrenztem Token.
Browser-Widgets bekommen einen eigenen öffentlichen, widerrufbaren
Einbettungsvertrag für freigegebene Inhalte. Persönliche Belege laufen über
den Portal-Link. Vor dem Pilot pro CMS unterstützte Versionen festlegen und
Installation, Update, mobile Darstellung, DE/EN, Barrierefreiheit,
Mandantentrennung, Cache-Verhalten bei Widerruf und Ausfallanzeige prüfen.
Pro CMS eine Beispielseite und eine kurze Installationsanleitung bereitstellen.

[ClubUnio-API](CLUBUNIO-API.md#first-client-website-read-only),
[WordPress](https://developer.wordpress.org/block-editor/),
[Joomla](https://extensions.joomla.org/support/knowledgebase/for-jed-users/extension-types/),
[TYPO3](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/ApiOverview/ContentElements/Index.html).

## 11. Lokale Referenzen

- [Bestehende Vereinsanbindung](CLUBUNIO-ERPNEXT.md).
- [Betreiber-ERP und Versionen](CLUBUNIO-ERPNEXT-PRODUCTION-20261203.md).
- [Schweizer Betreiberpaket und native Abnahme](CLUBUNIO-ERPNEXT-SWISS-20261203.md).
- [Swiss-Policy und Reproduktionsweg](erpnext-prod/swiss/README.md).
- [Owner-Pi-Trennung und vorhandenes erpnextswiss](CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md).
- [Accounting-Plattform und kanonische Referenzen](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md).
- [Integrations-/Zahlungsarchitektur](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md).
- [Verbindliches PROD-Gate](CLUBUNIO-PROD-RELEASE-GATE.md).

## 12. Aktuelle lokale Prüfung

Am 13.12.2026 bestehende Offlineprüfungen mit Filter
`ErpNext|AccountingProviderTest|IntegrationAccountingAdapterTest|AccountingFrameworkTransferEntryTest|AccountingAdapterUiDelegationTest`:
**33 Tests, 378 Assertions erfolgreich**, Dauer 67,78 Sekunden. Explizit
SQLite-In-Memory, native Opt-ins aus, Cache/Session/Queue/Mail auf Testtreiber,
eigener zufälliger Appschlüssel und nicht vorhandener Konfigurationscachepfad.
Die relevanten ERP-Tests verwenden HTTP-Fakes und verhindern fremde Requests.
Dies prüft den aktuellen Connectorbestand, nicht die geplanten neuen Funktionen
oder die native ONFUSE-/ERPNextSwiss-Kompatibilität.

`php tools/check-translations.php`: **3093 Schlüssel in DE/EN geprüft**, keine
verbleibenden UI-Literale im dokumentierten Übersetzungsrückstand. In dieser
Planung wurden keine Laufzeittexte oder Übersetzungskataloge verändert.

Diese Planung installiert keine Site, implementiert noch keinen Migrator und
verändert keine Anbieterwahl. Oberfläche wurde anhand der Implementierung
geprüft; keine neue angemeldete Browser-/Geräteabnahme. Kein Release und kein
Push im Rahmen dieser Planung; eine vollständige Pushfreigabe wird damit nicht
behauptet. Ältere Releasezahlen bleiben historische Belege.
