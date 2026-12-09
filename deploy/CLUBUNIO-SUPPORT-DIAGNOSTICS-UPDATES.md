# Mobile Supportdiagnose und Updatehinweis

30.11.2026. Backend-Ergänzungen auf DEV, Stage und PROD ausgerollt.
Keine Migration, Rechteänderung, Env-/Auth-/Routing-/Cache-Umstellung.
Je Instanz fünf Quelldateien mit nativer Schemaabbildung und erhaltenen ACLs.
Synthetisches Ticket inklusive verschlüsseltem JSON auf allen drei Instanzen geprüft
und zurückgerollt. Keine echten Supportmails, KI-Aufrufe oder Pushnachrichten.

## Ticketdiagnose

`SupportCenterController` akzeptiert `diagnostics` nur für neue, authentifizierte
Mobile-Tickets. `SupportDiagnostics` prüft ein geschlossenes strukturiertes Format
bis 512 KiB; Benutzer-/Vereinszuordnung wird serverseitig ersetzt. Ablage in der
vorhandenen `support_attachments`-Tabelle, Laravel-Verschlüsselung, Zugriff und
Download über die bestehenden Ticketgrenzen. Keine neuen Uploadformate für
gewöhnliche Anhänge. Keine automatische Weitergabe an KI oder Plattform.

App: CI-konformer Ticketkopf/Status, lokale Zeitangaben, kompakter Dialog mit
standardmässig aktivem und abwählbarem Diagnoseanhang. Vollständiger verfügbarer,
bereinigter persönlicher Diagnosepuffer (1000 API-Ereignisse, 50 Fehler mit bis zu
16 App-Quellstellen), Paket/Appversion/Build, Modell/OS, Sprache, Bildschirm,
Skalierung und Zeitzone. Puffer flüchtig und bei Kontextwechsel gelöscht.
Keine Zugangsdaten, Nachrichtentexte, Dateiinhalte, vollständigen Legacy-Logs
oder nativen Systemkonsolen. Verdrängte Einträge werden ausgewiesen.
Der GET-Vertrag meldet `diagnosticsAvailable`. Die App bietet die Option nur bei
bestätigter Backendunterstützung an, damit ältere Instanzen Anhänge nicht still
ignorieren. DEV, Stage und PROD melden die Diagnoseunterstützung.

## Veröffentlichte Versionen

`MobileReleaseCatalog` liefert `appReleases` im Bootstrap. Quelle je Umgebung:
`config/clubunio-mobile-releases.php`, `CLUBUNIO_MOBILE_RELEASES_JSON` als JSON-Liste
mit `package`, `platform` (`ios`/`android`), `version` (drei numerische Teile),
`build` (positive Zahl), `url` (zulässiger Store-/TestFlight-Link).
Beispiel mit Platzhaltern, kein produktiver Eintrag:

```json
[{"package":"com.example.club","platform":"android","version":"2.1.0","build":20,"url":"https://play.google.com/store/apps/details?id=com.example.club"}]
```

Paketkennung aus dem tatsächlich veröffentlichten Build übernehmen. Für iOS
apps.apple.com mit App-ID oder testflight.apple.com/join/… verwenden; keine
frei eingebbaren Webseiten. Core-/Vereinsbuilds je Paket/Plattform getrennt;
DEV, Stage und PROD führen getrennte Kataloge. Nur tatsächlich verfügbare Releases
pflegen und Konfigurationscache über den geprüften Deploymentweg nachziehen.
Doppelte Paket-/Plattformeinträge deaktivieren den Katalog sicherheitshalber.

Katalog bleibt leer, bis die veröffentlichten Versionen und Ziel-Links feststehen.
Die App zeigt dann oben einen schliessbaren Hinweis und öffnet den Link erst
auf Benutzeraktion. Keine laufenden Fremdabfragen und kein Zwangsupdate.
Ein neuer App-Build ist für das neue Formular und Banner erforderlich.

## Abnahme und Migration

17 Backendfälle inkl. bestehender Support-Workspaces sowie erneute 13 Fälle
nach der Capability-Ergänzung; 42 Flutter-Tests inkl. Default/Opt-out,
Datenabgrenzung, Fehler ohne Textverlust, Versionsvergleich und kleinen Displays
mit grosser Schrift. Neue Texte in fünf App-Katalogen; Backend DE/EN geprüft.
Native iPhone-/Android-Abnahme erfolgt mit dem nächsten Build.
Deploymentwerkzeuge: `deploy-support-diagnostics.py` (hashgesicherte Quellpatches,
ACL-Erhalt/Rollback), `check-support-diagnostics.php` (Transaktions-Rollbacktest).
Lokaler Plan: neuer Gerätebuild, Ticket mit/ohne Diagnose prüfen, publizierte
Versionen freigeben und erst danach Updatekatalog füllen. PROD-Rollout und native
Transaktionsprobe sind abgeschlossen; App-Geräteabnahme bleibt offen.


## Verbindliche Pflege im Buildauftrag (01.12.2026)

Der Build-/Releaseagent pflegt den Versionskatalog eigenstaendig: DEV/Stage
sobald das gepruefte Update fuer die Testkonten verfuegbar ist; PROD erst nach
bestaetigtem Livegang und Downloadverfuegbarkeit fuer die Zielgruppe. Upload,
Review oder TestFlight sind keine PROD-Freigabe. Native Kennung/Plattform sind
massgeblich, auch bei Vereinsbuilds und umschaltbaren DEV-/Stage-Testprofilen.
Unverfuegbare Kandidaten nur dokumentieren; aktive Fremdeintraege erhalten.
Keine technische Storeueberwachung installiert und keine Releaseeintraege
mit diesem Dokumentationsauftrag veraendert. Ablauf, Nachweise und verpflichtender
Agenteneinstieg im Apprepo: `AGENTS.md`, `docs/APP-VERSION-CATALOG.md`,
`branding/README.md` und `docs/APP-STORE-RELEASE.md`.
