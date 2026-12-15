# Exchange Online Versand über Microsoft Graph

Das private SMTP-Relay nimmt Nachrichten der ClubUnio-Dienste über authentifiziertes
SMTP mit TLS an. Es reicht die MIME-Nachricht an Graph `sendMail` weiter. Graph
akzeptiert die Nachricht mit HTTP 202. Das Eintreffen im Zielpostfach ist separat
zu prüfen. Der erwartete Absender ist `noreply@clubunio.com`, die Antwortadresse
ist `info@clubunio.com`.

## Exchange und privater Betrieb

In Exchange die Rolle `Application Mail.Send` per Application RBAC auf die
unveränderliche Objekt-ID des freigegebenen `noreply`-Postfachs begrenzen. Die
Berechtigung für dieses Postfach positiv und für `info` negativ prüfen. Ein
mandantenweites Graph-`Mail.Send` in Entra würde zusätzlich zu dieser Rolle
wirken und gehört deshalb nicht in diese App-Konfiguration.

Der Prozess benötigt Python 3.12 und die in `requirements.txt` gepinnten
Pakete. Die Wheels vor der Auslieferung laden und ohne Indexzugriff mit
`pip install --no-index --find-links <wheel-Verzeichnis> --require-hashes -r requirements.txt`
installieren. Eine private JSON-Datei
in `CLUBUNIO_GRAPH_RELAY_CONFIG` enthält die Felder `tenant_id`, `client_id`,
`client_secret_file`, `certificate`, `certificate_key`, `smtp_users` und
`listeners`. `smtp_users` ist ein Objekt mit separaten, zufällig erzeugten
Anmeldewerten pro Dienst. Ein Listener hat `host`, `port` und `tls` mit
`starttls` oder `implicit`. Die TLS-Clients müssen dem Listener-Zertifikat
vertrauen und den erwarteten Hostnamen prüfen.

Die Listener gehören auf Loopback bzw. die dedizierte private Container-Schnittstelle.
Die Firewall begrenzt den Zugang zusätzlich. Der Prozess läuft unter einem
eigenen Dienstkonto und liest die geschützten Zugangsdaten und TLS-Dateien.
Der mitgelieferte systemd-Dienst verwendet dynamische Unix-Zugangsdaten und
stellt dem Prozess die vier privaten Dateien über `LoadCredential` bereit.
In `config.json` dafür die Dateinamen `entra.secret`, `relay-chain.pem`
und `relay-key.pem` eintragen. Host- und Containerzugang verwenden getrennte
Verbindungen und Zugangswerte. Nach Zertifikatserneuerung den Dienst kontrolliert
neu laden, damit der Prozess neue Dateien erhält.
Die SMTP-Grössenbegrenzung beträgt 2 MiB pro MIME-Nachricht. Die tatsächlichen
Dateigrössen aus ERPNext und ClubUnio sind vor Anschluss der Versandpfade zu prüfen.

Die Website verwendet den privaten Listener mit implizitem TLS. ClubUnio
und Plattform erhalten einzelne Zugangswerte für die freigegebenen
Versandpfade. ERPNext benötigt einen ausgehenden Mailaccount und Zugriff aus
seinem eigenen Containernetz. Für Keycloak werden die SMTP-Einstellungen der
Realms `clubunio` und `master` separat hinterlegt.

Für den VPS ist der TLS-Name `smtp-relay.clubunio.com` mit einem eigenen
Zertifikat vorgesehen. Vor dem Start den Namen auf dem Host lokal nach
`127.0.0.1` und für die ERPNext-Container nach Prüfung des eigenen
Compose-Netzes auf dessen Gateway auflösen. Vorgesehene Listener sind
`127.0.0.1:2465` (implizites TLS), `127.0.0.1:2587` (STARTTLS) und
`172.18.0.1:2587` (STARTTLS für ERPNext). Die Gateway-IP vor jeder
Auslieferung gegen Docker prüfen. Das öffentliche Netzwerk erhält keinen
SMTP-Listener. Öffentliches DNS allein belegt keine interne Erreichbarkeit.

Vor der Aktivierung die geschützten Ausgangswerte sichern. Mit einem
freigegebenen Testempfänger die Zustellung samt From, Reply-To, Text und
Anhang prüfen. Danach die Systeme nacheinander umschalten und je System die
Anwendungszustellung prüfen. ClubUnio-PROD verwendet den verbindlichen
Release-Gate. Die Zugangswerte und Testnachrichten bleiben ausserhalb des
Repositorys. Bei unklarem Graph-Ergebnis gibt das Relay einen temporären
SMTP-Fehler zurück. Ein erneuter Versuch kann in diesem Fall eine bereits
akzeptierte Nachricht duplizieren.

[Exchange Application RBAC](https://learn.microsoft.com/en-us/exchange/permissions-exo/application-rbac) · [Graph sendMail](https://learn.microsoft.com/en-us/graph/api/user-sendmail?view=graph-rest-1.0)
