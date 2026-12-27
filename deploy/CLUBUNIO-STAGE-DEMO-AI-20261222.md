# Stage-Demo: ausdrückliche Mitnutzung für Belegerkennung

Benutzerauftrag 22.12.2026: bestehenden Stage-OpenAI-Zugang für den synthetischen
Mandanten `fc-horizon-demo` mitnutzen und den eigenen Demobeleg echt prüfen.

Die Referenz ist standardmässig abgeschaltet (`clubunio-stage-demo-ai`). Sie
wirkt ausschliesslich bei `app.url=https://stage.clubunio.com`, für den exakten
Demo-Slug und den Credentials-Zweck `expense`. Andere Verbraucher, insbesondere
Wissensspeicher und Dateiverwaltung, erhalten damit keine Credentials. Keine
Schlüssel oder Projekte werden dupliziert; die bestehenden Unique-Constraints
und der ursprüngliche Vereinszugang bleiben unverändert.

Die Demo hat ein eigenes aktiviertes, freigegebenes Profil im Modus `clubunio`,
ohne eigenen Projektschlüssel. Kostenbuchungen gehören weiterhin zum tatsächlichen
Demo-Mandanten und dem verwendeten Anbieterprojekt. Das Monatslimit ist auf das
Minimum aus Demo-Profil, Quellprofil und 5 USD begrenzt. Die zusätzlichen Demo-
Kosten belasten das bestehende Anbieterprojekt; das Demo-Limit ersetzt kein
anbieterweites Projektlimit. Eine Sperre oder Änderung der Quellverbindung wirkt
bei jeder erneuten Prüfung, auch während eines laufenden Auftrags. Die Referenz
erweitert keine fachlichen Spesen- oder Mitgliederrechte.

Stage-Einrichtung: Quelle `sv-sissach` (ID 1), Ziel ID 257. Nur `expense_ocr`
für Admin/Trainer freigegeben. Quelle, andere Mandanten und PROD unverändert.
Private Stage-Konfiguration: `CLUBUNIO_STAGE_DEMO_AI_ENABLED=true` und
`CLUBUNIO_STAGE_DEMO_AI_SOURCE_SLUG=sv-sissach`. Andere Umgebungen erhalten diese
Werte nicht; zusätzlich bleibt die feste Stage-Origin-Prüfung wirksam.
Operatorbelege und Sicherung der geänderten Stage-Dateien liegen privat unter
`/root/clubunio-stage-fixes/marketing-demo-20261222/`.

Testvertrag: vorhandenes PNG `Schiedsrichter-FC-Horizon-99019491.png`, erwarteter
Betrag CHF 50, Datum 20.12.2026, Match 99019491; dazu Dresswaschen CHF 30 aus
der U17-Teamvorgabe. Der Operator-Test verwendet den echten Provider/Gateway mit
Gmail-Fachrechten, Scanner und Budgetjournal, aber übernimmt keine persönliche
App-Sitzung. Er erzeugt keine Spesen und belegt keine Aufnahme des App-Dialogs
auf dem Endgerät. Keine automatische Wiederholung eines ungewissen Aufrufs.

Ergebnis: Original-PNG erkannte CHF 50 und Datum, jedoch keine Match-ID. Die
zusätzliche PDF-Version druckt dieselbe Quittung mit Matchnummer zusätzlich am
Ende der Spielzeile, entsprechend dem bestehenden SFV-Vertrag. Echter Test mit
dieser PDF erfolgreich: CHF 50, 2026-12-20, Match 99019491, Schiedsrichterkategorie,
Hinweis auf FC Sonnenau U17/Cup und CHF 30 Dresswaschen aus Teamvorgabe. Pro
Beleg genau ein Responses-Aufruf; beide temporären Anbieterdateien gelöscht.
Anbieterkosten laut Gateway insgesamt 584 Mikro-USD (491 PNG, 93 PDF). Keine
Spesen angelegt oder eingereicht, Matchansprüche bleiben für die Aufnahme frei.
Mobile-Auswahl und Einwilligung auf dem Endgerät wurden dabei nicht automatisiert.

Offline-Gesamtlauf: 3047 bestanden, 1297 vorgesehene native Opt-in-Skips,
160658 Assertions. DE/EN: 3093 Schlüssel geprüft. Native Stage-Vorprüfung mit
Rollback: Upload, KI und Anlage verfügbar; andere KI-Zwecke geschlossen.

Abschalten: Referenzkonfiguration deaktivieren oder Demo-Profil sperren. Eine
Quellsperre schaltet ebenfalls die Mitnutzung ab. Keine Änderung an PROD.
