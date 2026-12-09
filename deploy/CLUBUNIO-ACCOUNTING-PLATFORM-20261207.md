# Zentrale Integrationsplattform: Buchhaltung und automatische Bestandsübernahme

## Freigegebener Umfang

Auftrag: Integrationsplattform mit bestehender Bexio- und ERPNext-Anbindung
ausliefern, zuerst prüfen und danach über den verbindlichen PROD-Release-Gate
promoten. Website und App-Build gehören nicht zu diesem Release. Payrexx und
aktive Paygates bleiben zurückgestellt; Simulationen dürfen auf PROD durch
die allgemeine Plattformfreigabe nicht aktiviert werden.

SV Sissach behält seinen Buchhaltungsanbieter Bexio. Seine bestehende Verbindung
wird beim Release automatisch und wiederholbar sicher übernommen. Es gibt
keine neue OAuth-Anmeldung, Tokenkopie oder zweite Synchronisationsstrecke.
Verschlüsselte `tenant_settings` bleiben die einzige Credentialquelle.
Die Plattformreferenz enthält ausschliesslich Herkunft und stabile Bindungen.

Bexio-Tokenrotation läuft weiterhin über die bestehende Tenant-Sperre. Eine
neue OAuth-Verbindung macht eine alte Frameworkreferenz ungültig; normale
Rotation erhält sie. Firmenpins, Schreibfreigaben, Journal und vorhandene
Claims bleiben unverändert. Rücknahme betrifft nur die neue Referenz; aktuelle
oder inzwischen rotierte Tokens werden niemals aus einem Vorherbild restauriert.

ERPNext für Vereine verwendet entsprechend seine vorhandene verschlüsselte
Konfiguration. ClubUnios eigene ERPNext-Verbindung für Kunden und Support ist
ein getrennter Plattformbereich. Sie wird lesend aus ihrer bestehenden privaten
Konfiguration angezeigt, niemals als Verbindung eines Vereins angelegt.

## Rollout und Prüfungen

1. Geprüfte native Quelländerungen installieren, allgemeine Plattform freigeben;
   neue Accounting-Bindungskontrolle zunächst ausgeschaltet lassen.
2. Bereits gewählte Anbieter aus kanonischen Quellen übernehmen. Das CLI
   `clubunio:accounting-integrations:adopt` verlangt Actor und Begründung;
   `--all` ist atomar, `--tenant` erlaubt einen expliziten Zielplan.
3. Erst nach erfolgreicher Übernahme die Accounting-Kontrolle aktivieren.
   Neue Rechnungsübertragungen prüfen die Bindung, bestehende historische
   Abgleiche bleiben möglich. Keine automatische Rechnungserzeugung/-übertragung.
4. Native PostgreSQL-/Rollen-/DE/EN-Prüfung mit zurückgerollten synthetischen
   Daten, Wiederholung ohne Änderungen, HTTP- und Dateirechteprüfung.
5. PROD ausschliesslich über `CLUBUNIO-PROD-RELEASE-GATE.md`: frische Kopie,
   exaktes Schema/Runtime-Pin, Delta-Wiederholung und Fachdatenerhaltung.

Live-Inventar vor Vorbereitung: Stage Bexio-Mandant1, PROD SV Sissach 12.
Beide Instanzen besitzen keine ausgewählte Vereins-ERPNext-Verbindung.
DEV hat neben Bexio4 weitere Testkonfigurationen; fehlende Quellen werden
nicht erfunden oder durch einen Providerwechsel repariert. Der DEV-Zielplan
führt deshalb jede geprüfte Übernahme und jeden ausgelassenen Eintrag auf.

Die Bedienoberfläche übernimmt nur Referenzen und zeigt lokale Gültigkeit;
sie behauptet keine Liveprüfung beim Anbieter. Vorhandene Fachmodule und
deren Freigaben werden durch die neue Rechnungsadapterfähigkeit nicht erweitert.

## Stand: ausgeliefert und abgenommen (07.12.2026)

DEV, Stage und PROD sind abgenommen. Installierter PROD-Quellstand:
`0469c7ae5fba96399ff1c00f40d9ad87e7236fad`; der Accounting-Laufzeitumfang
entspricht `518423c33f5e8b6001d393c11b4f2b34c71dc844` (91 Paketdateien).
Die vollständige isolierte Offline-Prüfung für 0469 bestand 2829 Tests mit 154705
Assertions und 1296 bestehenden nativen Opt-in-Skips in 678,83 Sekunden.
Neun Packaging-Regressionsprüfungen bestanden ebenfalls. Der nachfolgende
Superset-Stand `e4db7eecb75ed632f2bb227fd57ea85015293bfc` hat beide grünen
GitHub-Läufe: [Regression](https://github.com/davide-peixoto/clubunio/actions/runs/47915270178)
und [zweiter Workflow](https://github.com/davide-peixoto/clubunio/actions/runs/47915270213).
Diese Nachweise gelten für die genannten Quellstände; spätere Dokumentations-
oder Quelländerungen benötigen vor ihrem Push erneut die vollständige Prüfung.

| Umgebung | Native Abnahme | Verwaltungsansichten | Weitere HTTP-Prüfung |
| --- | --- | --- | --- |
| DEV |24 bestanden | DE/EN jeweils 200 | getrennte DEV-Abnahme |
| Stage |22 bestanden | DE/EN jeweils 200 |8 erwartete Antworten bestanden |
| PROD |24 bestanden | DE/EN jeweils 200 |8 erwartete Antworten bestanden |

Die HTTP-Prüfung umfasst auch die erwarteten 401/302/404-Sperrantworten;
sie bedeutet keine Freigabe öffentlicher Zahlungs- oder Verwaltungsaktionen.
Die native QA verwendet rückgerollte Prüftransaktionen; sie beweist keine
Liveprüfung der externen Anbieter. Alle hier dokumentierten Abnahmen hatten
keine echten Provideranfragen oder finanziellen Übertragungen.

PROD übernahm für SV Sissach (Mandant 12) genau eine gültige Bexio-Quellreferenz,
Revision 1, mit NULL im eigenen Credentialfeld. Alle 20 kanonischen Einstellungen
und ihre verschlüsselten Werte blieben bitidentisch. Die reale anschliessende
CLI-Wiederholung meldete changed=0 und unveränderte Tokens. ClubUnio-eigenes
ERPNext zeigt enabled/configured=true im separaten Plattformkontext; es wurde
weder einem Verein zugewiesen noch per HTTP geprüft. Der ausgewählte
Vereinsanbieter bleibt Bexio.

Allgemeines Framework und Accounting sind auf PROD eingeschaltet, Simulationen
und Zahlungs-Sandbox ausgeschaltet; alle sieben Zahlungstabellen sind leer.
Es gab keine Bankzahlung, Tokenkopie, erneute Einwilligung oder externe
Buchhaltungsübertragung. Bestehende fachliche Freigaben bleiben massgebend.

### Releasegate und Wiederanlauf

Der erfolgreiche R3-Gate bestand 281 native Erhaltungsprüfungen; die
Delta-Wiederholung schrieb nichts. Der Migrationsstand wechselte von 192 auf 198;
acht Tabellen mit 125 Spalten kamen hinzu. Alte Schemaobjekte, Trigger und
Funktionen blieben exakt erhalten. Öffentliches Schemafingerprint:
`f6981f67874197cf35940c502c5517593cc7166f9e4148c0daab9ab0e142466f`.

Der vorangegangene R2-Versuch wurde vor DDL und Quellcodekopie gestoppt:
Windows-Zeilenenden hatten die SQL-Dateibytes gegenüber dem Manifest verändert.
Die Runtime wurde erfolgreich zurückgesetzt; das alte Schema blieb bei 192.
Die identische frühere Importfreigabe wurde erst nach 273 Erhaltungsprüfungen
und einer Wiederholung ohne Schreibvorgänge wiederhergestellt. Tokens wurden
dabei nicht zurückgesetzt. Der korrigierte Paketbau schreibt Bytes unverändert,
hasht die tatsächlichen Auslieferungsbytes und prüft sie vor dem Wartungsmodus.
Erst danach wurde der vollständige R3-Gate erfolgreich angewendet und aktiviert.

Der [bereinigte JSON-Releasebeleg](evidence/accounting-platform-20261207/release.json)
enthält ausschliesslich öffentliche Quell-/Schemanachweise und Abnahmeergebnisse,
keine Zugangsdaten, daraus abgeleiteten Prüfsummen oder Checkout-URLs.
