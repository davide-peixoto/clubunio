# DEV und Stage: Vertreter-Tab und historische Anhaenge

04.12.2026: Betreiber hat den Nachzug beider bereits auf PROD geprueften
Korrekturen nach DEV und Stage beauftragt. Read-only-Quellinventur bestaetigte:
Beide Korrekturen fehlten in beiden Umgebungen.

Je drei Runtime-Dateien gezielt aus gemeinsamer Git-Basis zusammengefuehrt:
RepresentativesRelationManager, TenantDocumentStorage und AzureDocumentReader.
Native Varianten erhalten; Vorherhashes, Syntax, Appbenutzer-Lesbarkeit und
Bootstrap geprueft. POSIX-ACLs erhalten, Dateien atomar ersetzt, FPM neu geladen.
Kein PROD-Deploy, keine Migration, Daten-/Rechte-/Providerkonfigurationsaenderung.
Bestehende Uploadprofile wurden nicht aktiviert.

## Abnahme und Migrationsstand

- Lokal 78 Tests/488 Assertions erfolgreich (RepresentativesTest,
  TenantDocumentStorageTest, BexioAttachmentTest).
- 3079 DE/EN-Uebersetzungsschluessel erfolgreich geprueft.
- Je14 native READ-ONLY-Checks: echte Livewire-Renders DE/EN fuer befuellte und
  leere Vertreterdossiers, Beziehungen/Scopes und Fremdvereins-Speichersperre.
- Geschuetzte Env-/Config-/Routecache-/Composerdateien hashidentisch erhalten.
- DEV und Stage HTTPS /up200. Keine echten Provider-Schreiboperationen.
- Reale historische Anhangsbytes wurden auf DEV/Stage in dieser Abnahme nicht
  erneut abgerufen; der sichere Quell-Fallback ist separat synthetisch getestet.

Die erste DEV-Probe traf auf einen Verein ohne Vertreterdaten und rollte den
Dateitausch zurueck. Die QA waehlt jetzt explizit einen Verein mit Zuordnungen.
Die erste Stage-Probe bestand die Fachpruefung, verwendete aber eine falsche
Health-Domain und rollte zurueck. Mit stage.clubunio.com komplett wiederholt.
Beide finalen Laeufe erfolgreich, kein Datenrestore.

Private Sicherungen/Abnahme:
DEV /root/clubunio-releases/dev-stage-repairs-dev-1796343243945185224;
Stage /root/clubunio-releases/dev-stage-repairs-stage-1796343291531906047.
Rueckweg: nach aktuellem Hashabgleich ausschliesslich die drei eigenen
Vorherdateien samt Owner/ACL zuruecknehmen und passenden FPM-Pool neu laden.
Konfiguration, Daten und fremde Releases niemals pauschal zuruecksetzen.

Android28 ist separat neu gebaut und ausschliesslich intern bereitgestellt;
DEV/Stage-Updatekatalog28 per HTTPS bestaetigt, PROD-Katalog unveraendert.
[Android-Releasebeleg](CLUBUNIO-ANDROID28-INTERNAL-20261204.md).
Nach dem Commit auch vollstaendige GitHub-Offline-Regression47235236548 und
Platform owner checks47235236377 erfolgreich.
