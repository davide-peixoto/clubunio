# Plattform: Domain-Einrichtung und Provider-Abnahme

Stand: 01.12.2026. Gilt für ClubUnio DEV, Stage und PROD. Migration:
`database/clubunio/2026_12_01_040020_platform_provisioning.php`.
Keine Rechnungsstellung, Zahlungsabwicklung oder DNS-Provider-Migration.

## Bedienung und Nachweise

Das Vereinscockpit verlinkt die geführte Einrichtung unter
`/platform/tenants/{id}/provisioning`. Alle Änderungen benötigen einen aktuell
berechtigten Plattformadministrator, CSRF, Bestätigung, einen Grund und die
aktuelle Planrevision. GET führt keine externen Tests aus. DE/EN-Kataloge liegen
in `lang/{de,en}/platform_provisioning.php`.

1. Host ohne Protokoll, Pfad, Port oder Wildcard erfassen. Zentrale Hosts,
   IP-Adressen und interne Namen werden abgewiesen. Ein Host kann nur einem
   Verein gehören.
2. Angezeigten TXT-Eigentumsnachweis und CNAME-Ziel beim tatsächlichen
   autoritativen DNS-Anbieter hinterlegen. Der zufällige TXT-Wert ist an Verein,
   Plan und Host gebunden, gilt sieben Tage und kann erneuert werden.
3. Eigentum und DNS prüfen. Automatisches CNAME-Anlegen ist nur für explizit
   konfigurierte Cloudflare-Zonen dieses Vereins und tatsächliche
   Cloudflare-Nameserver möglich. Bestehende abweichende Records werden niemals
   überschrieben.
4. Host am vorhandenen Frontdoor/Webapp binden und gegebenenfalls Zertifikat
   anfordern. Eine erfolgreiche API-Antwort bedeutet nur angenommen: TLS und
   tatsächliches Routing müssen separat geprüft werden.
5. Erst vier aktuelle Nachweise (Eigentum, DNS, öffentlich gültiges TLS und
   ClubUnio-Binding) erlauben die lokale Aktivierung. Die Aktivierung prüft
   erneut und schreibt über den bestehenden Domain-Verwaltungsdienst atomar
   samt Audit. Eine globale Operationsfreigabe ersetzt diese Nachweise nicht.

Nachweise gelten 15 Minuten und nur für die aktuelle Konfiguration. Abgelaufene
Nachweise erscheinen ausstehend, alte Provider-Evidenz wird nicht als aktuell
angezeigt. Eine bereits aktivierte Domain wird durch Ablauf der Abnahme nicht
automatisch abgeschaltet; ihre aktive Konfiguration und frische Abnahme sind
getrennte Zustände.

## Provider und Konfiguration

Alle Parameter werden ausschließlich durch den Betreiber gesetzt, keine
Credentials im Browser, Repository oder Chat. Defaults erlauben weder Probes
noch Mutationen. `CLUBUNIO_PROVISIONING_INSTANCE` explizit auf `dev`, `stage`
oder `prod` setzen; `CLUBUNIO_PROVISIONING_PROBES` erlaubt externe Abnahmetests,
`CLUBUNIO_PROVISIONING_MUTATIONS` zusätzlich DNS/Hosting-Änderungen und lokale
Aktivierung. `CLUBUNIO_PROVISIONING_CNAME_TARGET` enthält den vorgesehenen
öffentlichen Host, keine URL.

| Adapter | Geschützte Betreiberparameter | Grenze |
| --- | --- | --- |
| Cloudflare DNS | `CLUBUNIO_CLOUDFLARE_TOKEN`, `CLUBUNIO_CLOUDFLARE_ZONES` als JSON mit `suffix`, `zone_id` (32 Hex), `tenant_ids` (Integerliste) | Nur explizit erlaubte Zone/Vereine; CNAME ohne Proxy; kein Überschreiben |
| RunCloud | `CLUBUNIO_DOMAIN_HOSTING=runcloud`, `CLUBUNIO_RUNCLOUD_KEY`, `_SECRET`, `_SERVER_ID`, `_WEBAPP_ID` | Bestehende Webapp, nur Alias, keine neue App oder Primärdomain |
| RunCloud SSL | zusätzlich `CLUBUNIO_RUNCLOUD_ADVANCED_SSL=true`, `CLUBUNIO_DOMAIN_CERTIFICATE_ENVIRONMENT=staging` oder `live` | Nur eigenes Alias und per-domain Advanced SSL; Staging-Zertifikate erfüllen öffentliche TLS-Abnahme nicht |
| NPM DEV | `CLUBUNIO_DOMAIN_HOSTING=npm`, `CLUBUNIO_NPM_ENDPOINT`, `_TOKEN`, `_ALLOWED_ENDPOINTS` (JSON), `_UPSTREAM_HOST=192.168.3.157`, `_UPSTREAM_PORT=8092` oder `8093` | DEV ausschließlich, fester allowgelisteter Endpoint, keine benutzergesteuerten Proxyziele |
| NPM private API | `CLUBUNIO_NPM_PRIVATE_HTTP=true` | Ausschließlich `http://192.168.2.105:81/api`; HTTPS ansonsten erforderlich |
| NPM Zertifikat | `CLUBUNIO_NPM_CERTIFICATES=true` | Standard aus; tatsächliche installierte API-Version zuerst prüfen |
| Companion | `CLUBUNIO_DOMAIN_HOSTING=companion`, `CLUBUNIO_DOMAIN_RECEIPT_DIR`, `_RECEIPT_PUBLIC_KEY`, `CLUBUNIO_DOMAIN_BINDING_TARGET` | Nur signierte, maximal 15 Minuten alte Ed25519-Receipts aus Betreiberverzeichnis; kein Shellaufruf oder eingebauter privilegierter Executor |

Der vorhandene DEV-Pi stellt HTTP auf 8092/8093 bereit. Öffentliches TLS liegt
am vorgeschalteten Reverse Proxy, daher erzeugt ein Pi-Nginx-Alias allein keine
vollständige Abnahme. Kein paralleler Certbot, keine Betriebsumstellung.

SV Sissach: `dev-clubunio.svsissach.ch` zeigt auf `peixoto.cloud`;
`svsissach.ch` verwendet Microsoft-365-Nameserver. Das Cockpit erkennt den
Anbieter und zeigt `manual_guided`. Microsoft Graph dokumentiert Dienst- und
Verifikationsrecords, keine allgemeine DNS-Zonen-CRUD-Schnittstelle für diese
Automatisierung. Es wird weder Cloudflare-Kompatibilität angenommen noch eine
Delegation/Provider-Migration ausgeführt.

## Abnahmetests

SMTP verwendet ausschließlich die verschlüsselte vereinseigene SMTP-Konfiguration.
Port 465/587, öffentliches gepinntes Ziel, gültiges TLS mit ursprünglichem SNI
und erfolgreiche AUTH-Aushandlung sind Pflicht. Es werden kein MAIL FROM,
RCPT TO oder DATA gesendet. Ein Log-Mailer oder Standard-Absender ersetzt keine
Konfiguration. Fehlende Credentials bleiben `unconfigured`; CTA führt zum
geschützten SMTP-Cockpit.

OpenAI braucht aktivierte, datenschutzgeprüfte und verifizierte Vereinsverbindung
und ausdrückliches Kosten-Opt-in. Der bestehende TenantAiGateway prüft Budget,
Verbindungsrevision und Modellrichtlinie und protokolliert Nutzung. Die Probe
sendet nur die synthetischen Header `first_name`, `last_name`, `store=false`
und maximal 64 Ausgabetokens. Keine Mitgliederdaten. Kosten entstehen nur bei
explizit ausgelöster und zugelassener Probe. Fehlende Verbindung bleibt offen.

Bestehende Domains können lesend auf DNS und öffentliches TLS geprüft werden
(maximal fünf pro Test). Dies bleibt `pending/binding_check_required`, solange
kein aktueller vollständiger Plan mit Binding-Nachweis vorliegt. Historische
Verifikationsflags werden nicht als neue Messung ausgegeben.

TLS-Verbindungen pinnen eine öffentlich auflösbare IP, prüfen CA/Host/SNI und
folgen keinen Redirects. Binding verwendet eine frische Nonce und den leeren
204-Endpoint `/.well-known/clubunio-binding/{plan}?nonce={32hex}`. Er antwortet
nur über HTTPS auf exakt den geplanten Host mit einem HMAC-Header; kein Login,
keine PII und kein generischer HTTP-Proxy. Der HMAC bindet Instanz, Host, Plan,
Challenge und Nonce. Eine Provider-Aliasregistrierung allein wird nie grün.

## Jobs, Retry und Rollback

Jeder Schritt besitzt einen UUID-Idempotenzschlüssel und einen persistenten
Jobstatus. Gleicher Schlüssel/gleiche Aktion liefert denselben Job, ohne die
Mutation zu wiederholen; Wiederverwendung für andere Aktionen wird abgewiesen.
Pro Plan ist nur ein laufender Job erlaubt. Nach fünf Minuten ohne Ergebnis
wird ein laufender Job als unklar markiert. Ein Timeout nach Mutation benötigt
Reconciliation statt eines automatischen zweiten POST. Reconciliation liest
Providerzustand, stellt keine unbewiesene Zustellung oder Zertifikatausstellung
als Erfolg dar und kann Betreiberprüfung verlangen.

Rollback entfernt nur nachweislich selbst angelegte, unverändert zugeordnete
Cloudflare-Records/NPM-Aliase. Vorbestehende Ressourcen bleiben bestehen;
RunCloud-Alias-Löschung benötigt Betreiberprüfung. Zertifikate werden nicht
automatisch gelöscht. Vorherige lokale Domainflags werden nur wiederhergestellt,
wenn seit Aktivierung keine andere Vereinskonfigurationsrevision geschrieben
wurde. Externe Teilfehler bleiben `attention`; keinen blinden Retry ausführen.
Bei Credential-/Konfigurationswechsel mit bereits registrierten Ressourcen ist
bewusst Betreiberabgleich nötig. Bei einer NPM-Zertifikatserstellung mit
anschließend fehlgeschlagener Hostzuordnung kann ein ungebundenes Zertifikat
existieren: vor erneutem Auftrag im Provider prüfen.

## HTTP-Vertrag und Betrieb

GET `/platform/tenants/{id}/provisioning` liefert HTML oder bei JSON-Accept
`{tenant_id,domains,actions,capabilities,providers}`. Pläne enthalten Revision,
Challenge, exakte Records, Nachweise, Ressourcen und letzte Jobs. POST-Endpunkte:

- `/domain-plans`: `host`, `reason`.
- `/domain-plans/{plan}/steps`: `action`, `revision`, `idempotency_key`,
  `confirmed`, `reason`.
- `/provider-checks`: `kind` (`smtp|openai|domain`),
  `configuration_revision`, `confirmed`, zusätzlich `allow_cost` für OpenAI.

Alle Pfade außer dem öffentlichen Nonce-Proof liegen unter der Vereins-ID und
der Plattformauthentisierung. Revision-/Konfliktfehler liefern 409, ungültige
Eingaben 422. Native Formulare bleiben ohne JavaScript bedienbar; die zentrale
React-Schicht konsumiert denselben serverseitigen Seitenvertrag.

Migration erstellt drei Tabellen mit zusammengesetzten Vereins-FKs,
Job-Idempotenzindex und einem eindeutigen laufenden Job pro Plan. PUBLIC hat
keine Rechte; Runtime-Grants erfolgen im bestehenden Deploymentverfahren.
Native Schemaanpassung und PostgreSQL-DDL-Abnahme gehören zum Releasepaket.
Keine Laufzeitdateien, Receipts, Tokens oder Konfigurationssecrets committen.

Lokale Verifikation: `php vendor/phpunit/phpunit/phpunit
tests/Feature/PlatformProvisioningTest.php tests/Unit/PlatformSmtpProbeTransportTest.php`
und `php tools/check-translations.php`. HTTP/DNS/TLS/SMTP sind in Tests
synthetisch; daraus folgt keine reale Providerabnahme. Live-DNS/TLS für die
freigegebene bestehende SVS-Domain wird separat im DEV-Abnahmeprotokoll geführt.

## Offizielle Adapterreferenzen

- [Cloudflare DNS create](https://developers.cloudflare.com/api/resources/dns/subresources/records/methods/create/)
- [RunCloud API](https://runcloud.io/docs/api), [Web Application](https://runcloud.io/docs/api/web-application), [v2 API](https://runcloud.io/docs/api/v2/api-9849814)
- [NPM Proxyhost-Schema](https://github.com/NginxProxyManager/nginx-proxy-manager/blob/develop/backend/schema/components/proxy-host-object.json), [Certificate-Schema](https://github.com/NginxProxyManager/nginx-proxy-manager/blob/develop/backend/schema/components/certificate-object.json)
- [Microsoft Graph domainDnsRecord](https://learn.microsoft.com/en-us/graph/api/resources/domaindnsrecord), [serviceConfigurationRecords](https://learn.microsoft.com/en-us/graph/api/domain-list-serviceconfigurationrecords)
