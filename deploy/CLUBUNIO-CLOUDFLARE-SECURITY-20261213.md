# Cloudflare-Schutz: Releasevertrag und Abnahme vom 13.12.2026

## Freigabe und Umfang

Der Betreiber hat zuerst DEV/Stage und anschliessend Cloudflare Pro fuer
`clubunio.com` sowie den PROD-Schutz freigegeben. Pro wurde vom Betreiber im
Cloudflare-Checkout aktiviert und anschliessend in Dashboard/API bestaetigt.
`clubunio.ch` bleibt Free. Es wurden keine weiteren kostenpflichtigen Produkte,
Cloudflare-Access-Pflichten oder Bot-Challenges fuer die native App aktiviert.

Proxy-Hosts: `dev.clubunio.ch`, `dev.clubunio.com`, `stage.clubunio.com`,
`app.clubunio.com`, `auth.clubunio.com`, `erp.clubunio.com` sowie die beiden
Domainwurzeln und ihre `www`-Hosts. DEV-ERP, Mail und der SSH-Hostname `vps`
behalten ihren bisherigen DNS-only-Zugang. Kein Wechsel der Mailanbieter,
kein Registrartransfer und keine Aenderung der Keycloak-Clientbindungen.

## Konfiguration

- Full (strict) fuer die benannten App-/Webhosts; vorhandene Origin-Zertifikate
  bleiben erhalten und werden validiert. Kein Flexible-TLS und kein Abschalten
  von Zertifikatspruefungen.
- Cloudflare Managed Ruleset auf der Pro-Zone; Free Managed Ruleset auf `.ch`.
  Die zusaetzliche OWASP-Regelsammlung und Super Bot Fight Mode werden nicht
  ungeprueft eingeschaltet. Die aktiven Pro-Regeln verwenden Block/Log.
- Cache-Bypass fuer die proxied Anwendungen einschliesslich privater Antworten.
  Keine Cache-Everything-Regel; keine neue HTML-/JavaScript-Umschreibung.
- Gezielte Blockregeln gegen `.env`-/Repository-Dateiabfragen.
- Native Login-Initiierung auf DEV/Stage: 30 Anfragen je IP/10 Sekunden.
  PROD: 60 je IP/10 Sekunden; Keycloak-Loginaktionen 30 je IP/10 Sekunden.
  Aktion Block fuer 10 Sekunden, keine Browser-Challenge. Normale API-Zugriffe,
  Token-Refresh und Provider-Webhooks fallen nicht unter diese Login-Regeln.
- Nginx vertraut Besucher-IP-Headern nur von den geprueften Cloudflare-Netzen;
  DEV erhaelt weiterhin ausschliesslich den bestehenden lokalen NPM-Proxy als
  Backend-Peer. Dessen angehaengte Peer-Kette wurde mit echten und gefaelschten
  X-Forwarded-For-Headern nachgeprueft. Die native App braucht keinen Geheimwert.
- Cloudflare ueberschreibt einen eigenen Origin-Pruefheader mit getrennten
  zufaelligen 256-Bit-Werten fuer DEV, Stage und PROD. Nginx prueft Peer und
  Kennung gemeinsam. Andere Cloudflare-Konten sollen die Origin-Sperre nicht
  allein durch eine Cloudflare-Quelladresse umgehen koennen.
- Loopback und der vorhandene VPS-Monitoringzugang sind explizite interne
  Ausnahmen. Der bestehende Kundendomain-Tunnel bleibt erhalten. Seine lokale
  Weiterleitung wird fuer die Besucher-IP gesondert beruecksichtigt.
- Keine pauschale Sperre der gemeinsamen VPS-Ports. Insbesondere SSH, ACME,
  RunCloud, PostgreSQL und nicht betroffene Dienste werden nicht ausgesperrt.

Die geheimen Origin-Werte liegen ausschliesslich root-privat auf dem VPS und
in der bestehenden privaten Operatorablage. Die Nginx-Dateien mit diesen
Werten haben Mode0600. Werte nie in Git, Tickets, Screenshots oder Logs ablegen.

## Gepruefter Login-Fix

Der echte DEV-Store-Test fand einen bestehenden PostgreSQL-42501-Fehler:
`AutomaticClubIdentity` sperrte eine Identitaetszuordnung mit FOR UPDATE,
obwohl die DEV-Rolle diese Zuordnungen absichtlich nur lesen/anfuegen darf.
Der unnoetige Mapping-Zeilenlock entfiel; Konto und Verein bleiben innerhalb
derselben Transaktion gesperrt. Keine neuen UPDATE-/DELETE-Rechte erteilt.

Die Korrektur wurde als enger Einzelaustausch in die unterschiedlichen nativen
Dateistaende integriert; keine pauschale Promotion weiterer lokaler Funktionen.
16 Fachtests/74 Assertions bestanden. Beide synthetischen DEV-Store-Admins
bestanden den echten HTTPS-/Keycloak-/Pairing-/Tokenablauf, Vereinszugriffe und
Fremdvereinsabwehr; Testsitzungen danach widerrufen. Dies ist keine bestaetigte
Abnahme durch Apple/Google und ersetzt keine physische Geraetepruefung.

Auf einer frisch restaurierten PROD-Kopie wurde zusaetzlich das strengere
Append-only-Rechtemodell von DEV simuliert. Der urspruengliche Fehler wurde
reproduziert, die Kandidatenfunktion bestand mit der echten Runtime-DB-Rolle;
alle Probeaenderungen wurden zurueckgerollt. Live-PROD-Rechte blieben erhalten.
Reproduzierbarer CLI-Probequelltext: `tools/cloudflare-native-login-qa.php`;
Ausfuehrung nur mit dem privaten Kandidatenpaket und einer isolierten QA-DB.

## Zweiphasiger PROD-Release und DNS-Grace

Phase1 prueft und installiert Besucher-IP-Konfiguration und Login-Korrektur
ueber den verbindlichen PROD-Wrapper. Die erste Abnahme bestand am 13.12.2026
um12:28 UTC:293 Erhaltungspruefungen, identisches Schema, Delta0 Inserts/
0 Updates/0 Konflikte, Wiederholung0 Writes. Quellcommit `85bd2121`.

DNS wurde um12:30:18 UTC auf den Proxy umgestellt. App, ERP und ein `www`-Host
hatten vorher TTL1800. Phase2 darf die direkte Origin-Verbindung deshalb erst
nach Ablauf von1800 Sekunden plus60 Sekunden Reserve schliessen: fruehestens
13:01:18 UTC beziehungsweise14:01:18 Europe/Zurich am13.12.2026.

Phase2 hat einen eigenen versiegelten Plan, frische Schema-/Delta-/Erhaltungs-
pruefung und einen im geprueften Ownerkommando erzwungenen Ablauf der DNS-Grace.
Vorherbilder und Zielhashes werden vor dem Austausch nochmals verglichen.
Die gemeinsame Firewall wird dabei nicht geaendert. Das Importgate bleibt
verbindlich; der beendete normale Legacy-Import wird nicht wieder gestartet.

## Nachweise und Rueckweg

Technische, datenfreie Zwischenbelege liegen unter
`deploy/evidence/cloudflare-security-20261213`. Vollstaendige Operatorbelege,
Vorherbilder, geheime Konfiguration und das abschliessende Live-Pruefprotokoll:
`C:\SVS-Private\clubunio-cloudflare-pilot-20261213`.

Versiegelte VPS-Pakete:
`/root/clubunio-releases/cloudflare-security-20261213` und
`/root/clubunio-releases/cloudflare-origin-20261213`.
DEV-Vorherbild:
`/etc/nginx/sites-available/svs-laravel.before-cloudflare-20261213`.

Abnahme: proxied HTTPS200 mit CF-Ray, ungecachete Antworten, korrekte
Login-Weiterleitung, API200/unauthentifiziert401, App-Link-Dateien200,
gefaelschte Header ohne Umgehung und direkter Origin403 nach DNS-Grace.
Kein Lasttest, echter Versand oder Zahlungstest gehoert zu dieser Abnahme.

Bei Ruecknahme zuerst die passenden Origin-Guards kontrolliert zuruecknehmen
und Nginx pruefen/reloaden, dann die gespeicherten DNS-only-Werte herstellen.
Andernfalls wuerden DNS-Caches auf einen absichtlich gesperrten Origin zeigen.
Geheime Headerregeln erst entfernen, wenn die zugehoerigen Guards deaktiviert
sind. App-Code ausschliesslich ueber den weiterhin verbindlichen Releasepfad
zuruecknehmen; keine PROD-Datenbank restaurieren oder Importguards abschalten.

Commit/Sync unterliegt auch fuer diese Betriebsdokumentation der vollstaendigen
isolierten Offline-Regression; zusaetzlich den neuen GitHub-Lauf kontrollieren.
