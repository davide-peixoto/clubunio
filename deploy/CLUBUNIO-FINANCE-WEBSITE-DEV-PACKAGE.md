# ClubUnio Finanz- und Website-Paket für DEV

Arbeitsbranch: `codex/clubunio-finance-web-dev`. Der separate Git-Arbeitsbaum
enthält Anwendungscode, additive Migrationen, Frappe-Paket, CMS-Pakete,
Übersetzungen und reproduzierbare Prüfungen. Der bestehende Hauptarbeitsbaum
bleibt für Live-Bugfixes verfügbar.

## Paketinhalt

| Funktion | Einstieg |
| --- | --- |
| Isolierter ARM64-ERP-Pool, ONFUSE, CH-Vereinsvorlage, Connector-Konten und SSO | [ERP-Paket](erpnext-club-finance-dev/) |
| ERP-Site-Registrierung und geprüfte Aktivierung für einen neuen DEV-Verein | `clubunio:erpnext-register-dev-site`, `clubunio:erpnext-activate-dev-site` |
| Automatischer Mitgliederabgleich und ERP-Nummern im Dossier | `clubunio:erpnext-sync-members` alle fünf Minuten nach Aktivierung einer verwalteten DEV-Site. Optional mit Vereins-ID für einen gezielten Lauf. |
| Finanzübersicht mit bestätigten Forderungen und ERPNext-Absprung | Navigation **Finanzübersicht** auf DEV, nach Aktivierung beider Finanzschalter |
| Bexio-Stichtagsprobe, Eröffnungsplan und Importer | [Finanzprobe](CLUBUNIO-FINANCE-DEV-REHEARSAL.md) |
| Buchen und Stornieren von ClubUnio-Rechnungen | Rechnungsansicht auf verwalteten DEV-Sites, für freigegebene CHF-Belege ohne Steuer und ohne Zahlungszuordnung |
| WordPress, Joomla, TYPO3 und universelle Einbettungen | [CMS-Pakete](../integrations/website-embeds/README.md) |

Bearbeitbare Figma-Entwürfe im ClubUnio Corporate Design:
[Finanzübersicht, Einrichtung, Bexio-Wechsel und Bankabgleich](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=88-2540),
[Website-Layouts und Editorvorschauen](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=88-2632),
[Mannschaft, Vorstand, Funktionen und Matchcenter](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=99-2542).

## Reihenfolge für die DEV-Abnahme

1. Isolierten ERP-Pool bereitstellen und die zwei synthetischen Vereinssites
   prüfen. Der auf dem Pi gemeinsam von DEV und Stage genutzte ERP-Betrieb
   bleibt vorerst auf seinem bestehenden Stack. Eine direkte Umstellung dieses
   gemeinsamen Stacks würde auch die Stage-Anbindung betreffen.
2. Vor Anwendung der ClubUnio-Migrationen auf DEV auf einer getrennten
   PostgreSQL-Kopie die Tabellen, Rechte und Bestandsdaten prüfen. Migrationen
   unter `database/clubunio`: bestätigte Saldenfelder auf bestehenden
   Transferlisten, Site-Registry, mandantengebundene Mitgliedsverknüpfungen.
   Die neuen Funktionsschalter bleiben standardmässig aus.
3. Für einen synthetischen Verein einen geprüften DEV-Host bereitstellen.
   Provisionierungsmanifest lokal registrieren. Pro Site einen separaten
   Prüf-Schlüssel mit 32 Zufallsbytes als 64 Hexzeichen setzen. Der
   registrierende Prozess liest `CLUBUNIO_ERP_SITE_AUTHORIZATION_SECRET`;
   ClubUnio speichert dessen Hash. Frappe erhält denselben Schlüssel aus
   privater Site-Konfiguration. Der Pfad zum Keycloak-Callback ist sitegebunden.
4. Nach überprüftem DNS/TLS und einsatzbereitem SSO die Aktivierung auf den
   ausgewählten DEV-Verein begrenzen. Der Aktivierungsbefehl verwendet
   `CLUBUNIO_ERP_SITE_API_KEY` und `CLUBUNIO_ERP_SITE_API_SECRET` aus der
   Prozessumgebung: Er verifiziert Site, Firma, Referenzfeld und SSO über das
   authentifizierte Gesundheitsziel und verweigert einen bestehenden Anbieter
   bzw. frühere ERP-Übertragungen. Zugangsdaten werden in der kanonischen
   verschlüsselten ClubUnio-Konfiguration gespeichert.
5. In DEV den Mitgliedsabgleich zunächst für genau diesen Verein mehrfach
   starten. Mitgliederstatus, eindeutige Nummern, Mandantentrennung und
   Erhaltung der Belegreferenzen prüfen. Der bestehende Laravel-Scheduler
   startet den Auftrag bei aktivierten ERPNext- und Site-Schaltern alle fünf
   Minuten. Der Befehl bearbeitet begrenzte Batches pro Verein und prüft
   fehlgeschlagene Abgleiche früh erneut.
6. Testen, dass Admin und Geschäftsstelle mit bestehendem Keycloak-Cookie
   in einem neuen Tab direkt in ERPNext landen, ausgeschlossene Rollen
   abgewiesen werden und der Rollenentzug die aktive ERP-Session beendet.
   Das gleiche für Beleg-Deep-Links und eine zweite Vereinssite wiederholen.
7. Website-Add-ons zunächst auf einer synthetischen Pilotwebsite testen.
   Freischaltung und ausgewählte Veröffentlichungen erfolgen per DEV-Umgebung.
   Installationspakete mit dem dokumentierten ZIP-Builder erzeugen.

## Dienstidentitäten und Secrets

Die isolierte Keycloak-Probe auf dem Pi nutzt einen eigenen Realm und einen
Loopback-Port. `erpnext-club-finance-dev/keycloak-fixture.py` erzeugt einen
vertraulichen Dienstclient sowie einen synthetischen Browser-Testbenutzer.
Sie speichert Clientsecret und Testpasswort als Umgebungsvariablen in der
privaten Datei `~/.clubunio-finance-dev/identity.env` mit Mode 0600. Im
isolierten Realm sind die Rechte für Benutzer und Clients begrenzt. Der
Browser-Testbenutzer erhält keine Realm-Verwaltung. Für ERPNext erzeugt
der Site-Worker einen Connector mit Fachrollen pro Site. Browserzugang und
Dienstzugang werden getrennt verwaltet.

Die lokale Testidentität ist kein Zugang zum geteilten ClubUnio-Realm. Für
das integrierte Browser-SSO auf `dev.clubunio.ch` sind ein eigener DEV-Client
im tatsächlichen Login-Realm sowie die sichere Bindung an die DEV-Site nötig.
CMS-Herausgeberkonten sind für das Installieren der ZIP-Pakete durch die
Vereinswebmaster nicht Teil des Add-on-Vertrags.

Der Dienstclient wurde auf dem isolierten Pi-Realm verifiziert. Zwei eigene
OIDC-Clients im Testrealm haben mit einem Login denselben Subject-Wert erhalten.
Chromium hat die zweite Autorisierung mit der vorhandenen Keycloak-Sitzung
und `prompt=none` ausgeführt. Der Dienstclient wurde im Master-Realm
abgewiesen. Reproduzierbar mit `keycloak-browser-probe.mjs` und
`keycloak-cookie-probe.py`.

`native_keycloak_probe.py` hat auf dem Pi den echten Keycloak-Code mit PKCE,
Signatur, Nonce und anschliessender nativer Frappe-Anmeldung geprüft. Mit
demselben Cookie wurde dasselbe ERPNext-Benutzerkonto verwendet. Die
Wiederverwendung des Callback-State und Aufrufe nach Rollenentzug wurden
abgewiesen. Für die Cookie-Probe verwendet der isolierte Realm ACR `0`
und eine synthetische Antwort des ClubUnio-Rollendienstes. Der reguläre
ERPNext-Pfad verlangt den signierten MFA-ACR `clubunio-mobile-mfa`.

Die SQL-Prüfung `php tools/erpnext-dev-schema-smoke.php` erzeugt eine
Rollback-Probe für eine leere PostgreSQL-Datenbank. Auf einem isolierten
PostgreSQL-16-Container auf dem Pi wurden die drei Migrationen angewandt.
Ein Mitgliederlink zur falschen Site und ein Saldo über dem Rechnungsbetrag
wurden abgelehnt. Ein zulässiger Saldo blieb bis zum Rollback erhalten.

## Freigaben und Rückweg

Bei einem DEV-Rückweg neue Schalter und dedizierte Jobs deaktivieren, Site-Zugang
sperren, vorherigen Runtime-Stand wiederherstellen und neue Datentabellen samt
Belegverknüpfungen für die Aufarbeitung erhalten. Getrennte Sicherungen des
ERP-Pools vor Site-Änderungen führen. Kein Rollout oder Anbieterwechsel auf
Stage oder PROD ohne die Freigabe des Benutzers und das passende Releaseverfahren.

Die Proben liefen auf isolierten Pi-Sites und mit einer zurückgerollten
Website-Vorschau im DEV-PostgreSQL. Für den öffentlichen Pilot fehlen die
verwalteten Site-Adressen mit TLS, die DEV-Clients im Login-Realm und die
separat freigegebene Einbettungsroute mit passender Frame-Policy. Die
Vereinsanlage in ClubUnio startet die ERPNext-Bereitstellung derzeit noch
nicht selbst. Die Operatorbefehle bereiten die Site vor und aktivieren sie
nach erfolgreicher Prüfung.

`native_invoice_action_probe.py` hat auf der synthetischen Site eine
CHF-Mitgliedsrechnung gebucht, die Hauptbuchzeilen geprüft und den Beleg
storniert. Wiederholungen hinterliessen keine zusätzlichen Buchungen.
Die Probe hat alle ihre Datenbankänderungen zurückgesetzt.

Die Stichtagsprobe prüft Salden und offene CHF-Posten. Der native Import
setzt bereits zugeordnete Debitoren und Kreditoren sowie geprüfte Quellauszüge
voraus. Automatischer Bexio-Quellauszug, vollständige Historie samt Originalen
und Anbieterumschaltung benötigen eine separate Abnahme. Die Finanzübersicht
zeigt bestätigte offene und überfällige Forderungen. Hauptbuchbasierte KPIs,
Rechnungsversand und Mahnwesen, Steuer- und Gutschriftenabläufe,
Vertreterabrechnung und vollständige Spesen- und Sponsoringabläufe bleiben
offen. Die vollständige Bexio-Funktionsparität ist damit noch ausstehend.
