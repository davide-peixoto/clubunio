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

Live-Inventar vor Vorbereitung: Stage Bexio-Mandant1, PROD SV Sissach12.
Beide Instanzen besitzen keine ausgewählte Vereins-ERPNext-Verbindung.
DEV hat neben Bexio4 weitere Testkonfigurationen; fehlende Quellen werden
nicht erfunden oder durch einen Providerwechsel repariert. Der DEV-Zielplan
führt deshalb jede geprüfte Übernahme und jeden ausgelassenen Eintrag auf.

Die Bedienoberfläche übernimmt nur Referenzen und zeigt lokale Gültigkeit;
sie behauptet keine Liveprüfung beim Anbieter. Vorhandene Fachmodule und
deren Freigaben werden durch die neue Rechnungsadapterfähigkeit nicht erweitert.

## Stand

Lokale Umsetzung und Releasevorbereitung laufen. Bisherige fokussierte Gates- und
Transferprüfung:128 Tests/1757 Assertions; Übernahme/Rotation:12 Tests/84 Assertions;
acht Offline-Releaseprüfungen grün. Vollständige isolierte Prüfung, native
Auslieferung und PROD-Abnahme werden erst nach tatsächlichem Erfolg ergänzt.
