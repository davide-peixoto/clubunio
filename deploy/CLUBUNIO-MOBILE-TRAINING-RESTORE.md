# App: Trainingswiederherstellung und Pushwarnung

DEV-Paket 02.12.2026. Stage und PROD bleiben unveraendert.

Explizites POST planning/events/{event}/restore mit Revision und scope=single.
Nur ABGESAGT wird AKTIV; weitere uebermittelte Terminfelder werden ignoriert.
Frische Sitzung, Mandant, Restore- und Update-Rechte sowie gemeinsamer saveEvent-
Vertrag pruefen Revision, Herkunft und Platzkonflikte atomar. Keine Serien-
Wiederherstellung und keine Aenderung des Wochenplans. CanRestore ist ein
Darstellungshinweis, keine Schreibberechtigung.

App zeigt Wiederherstellen nur bei expliziter Capability und abgesagtem Termin;
Bestaetigung fuer den Einzeltermin, kein automatischer Schreibretry. DE/EN und
alle fuenf lokalen App-Kataloge gepflegt. Alte Backends ohne Capability bleiben
geschlossen. Pushwarnung nutzt MobilePushReady statt des alten Pushflags;
fehlende Warnung bedeutet verfuegbare Anbindung, keine garantierte Zustellung.

Keine DDL, keine Rechte-/Konfigurationsmigration, keine echten Nachrichten.
## Auslieferung und Pruefung

Vier Dateien auf DEV installiert: Controller, Capabilities, mobile Routen und
CLI-Pruefwerkzeug. Quell-/Konfigurationspins vor/nachher geprueft; .env,
Configcache und Composer-Lock unveraendert. Native QA war gegenueber dem
Repository aelter: fehlende Controllerfaelle, temporaeres Sitzungsfixture und
Modusauswahl explizit uebernommen; keine Laufzeit-Anmeldesitzung rekonstruiert.
Zwei erste QA-Versuche scheiterten an dieser Werkzeugdifferenz bzw. erwarteten
Fehlerfeldern; alle Fixtures jeweils zurueckgerollt, vor dem Runtime-Rollout
korrigiert. Danach 41 Controllerchecks vor und nach Installation erfolgreich,
jeweils vollstaendiger Rollback, keine HTTP-/Mail-/Provideraufrufe.
24 weitere native Regressionchecks waehrend Installation gruen.

Laravel-Routencache war noch alt: separat gesichert und neu kompiliert.
POST-Restore mit regulaerer MobileMiddleware/MobilePlanningReady vorhanden;
anonym HTTP401. Beide DEV-Healthchecks HTTP200, FPM aktiv.

Lokal 77 PHP-Tests/757 Assertions (68 Trainings-, acht Pushkonfigurations- und
ein Capabilitytest), 41 Fluttertests, statische Analyse ohne Befund,
3076 Backend-DE/EN-Schluessel und fuenf App-Kataloge/Literalpruefung erfolgreich.
Die bestehenden Readinesschecks decken verfuegbar/nicht verfuegbar sowie
Origin-/Featurebindung ab; keine behauptete physische Pushzustellung.

Android My SV Sissach Test 2.0.0+3 mit Firebase gebaut, Kennung
com.my.sportvereinsissach.test und Version im APK geprueft. Nur lokaler
Kandidat; kein erreichbarer Update-Link, kein Katalog-/Storeeintrag. Core/iOS
nicht neu gebaut. Physische App- und Browserabnahme bleiben pendent.

## Sicherung, Migration und Rueckweg

Sicherung und Installationsreceipt:
`/root/mobile-training-restore-dev-20261201-1796166285178513442`.
Keine DDL, kein Backfill und keine Fachdaten-/Rechtekorrektur erforderlich.
Bei Ruecknahme zuerst parallele Quellen/Hashes pruefen, nur die vier eigenen
Dateien aus before/ mit Metadaten wiederherstellen; den aktuellen Routencache
neu aus den dann aktuellen Quellen kompilieren und FPM laden. Gesicherter
routes-v7.before.php nur nach vollstaendigem Quellenabgleich verwenden, nicht
ueber spaetere fremde Routen legen. Config-/DB-Restore ist nicht erforderlich.
Alte Appversionen ignorieren die neue Capability; neue Apps bleiben bei alten
Backends ohne CanRestore geschlossen. App-Ruecknahme ueber vorherigen
Buildkandidaten, verteilte Buildnummern nicht wiederverwenden.

Belege: [Controller](evidence/mobile-training-restore-dev-20261202/controllers.json),
[Installation](evidence/mobile-training-restore-dev-20261202/installed.json),
[Route](evidence/mobile-training-restore-dev-20261202/route.json).


## Nachzug02.12.2026

Stage/PROD im freigegebenen Nachzug installiert. Trainings-Restore je42 native
Controller- und25 Regressionchecks mit Rollback; synthetische Providerfixture,
keine persoenliche MFA-/Geraeteabnahme. Core-Android0.1.0+22 jetzt ebenfalls
lokal gebaut: com.my.clubunio.core, SHA256
0eb694e4ca721eaa47ce36c505e875b533ad9db46f24b46087dc03c9b563f77d.
SVS-Test2.0.0+3 weiterhin vorhanden. Keine Verteilung, Storeaktion oder
Updatekatalogaenderung ohne erreichbaren Test-/Livelink. iOS auf Mac offen.
[Promotionsnachweis](CLUBUNIO-PENDING-PROMOTION-20261202.md).
