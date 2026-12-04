# Offline-CI: Vereinsmodell im oeffentlichen Anmeldeformular

GitHub-Lauf47302622247 zum Commitf4584181: ein Fehler in
PublicRegistrationCopyTest,2443 Tests bestanden,1296 explizite Opt-in-Skips.
Der neue Eingangshinweis fragt RegistrationApplicantService::enabled(?Tenant)
ab. Die alte View-Testfixture lieferte stdClass statt des im realen Controller
typisierten Tenant-Modells. Lokal mit expliziter SQLite-In-Memory-Konfiguration
identisch reproduziert. Kein Stage-/PROD-Job und kein Livezugriff durch die CI.

Nur die synthetische Testfixture korrigiert: ungespeichertes Tenant-Modell
mit expliziter ID. Keine Lockerung des Produktivtyps oder der Vereinspruefung.
DE/EN-Formular und Eingangsseite werden fuer deaktiviertes Onboarding, Freigabe
des eigenen Vereins und Freigabe nur eines fremden Vereins gerendert. Der neue
Hinweis erscheint ausschliesslich nach Eingang im freigegebenen eigenen Verein.

Gezielte lokale Abnahme:88 Tests/411 Assertions erfolgreich, einschliesslich
Antragstellerdienst, OIDC/Kopplung, Keycloak-Gateway und Mailaktionsvertrag.
3079 DE/EN-Katalogschluessel erfolgreich geprueft. Keine echten Provideraufrufe.
Keine Migration/Runtime-/Konfigurationsaenderung, kein Instanzdeploy notwendig.
Migrations-/Livefreigabestand des Onboardingpakets bleibt unveraendert.

Vollstaendiger GitHub-Lauf47327826925 fuer Korrekturcommitc14bc143 erfolgreich:
2446 Tests bestanden,149236 Assertions,1296 explizite Opt-in-Skips,0 Fehler,
220,02 Sekunden. Platform owner checks47327826983 ebenfalls erfolgreich.
[Gruener Gesamtlauf](https://github.com/davide-peixoto/clubunio/actions/runs/47327826925).
Die alte Fehlermail zu f4584181 bleibt historisch; der neue Lauf prueft die
tatsaechliche Korrektur und die zusaetzlichen DE/EN-/Vereinsgrenzen.
