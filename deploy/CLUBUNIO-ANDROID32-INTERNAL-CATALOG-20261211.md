# Android32: DEV-/Stage-Updatekatalog nachgezogen

11.12.2026: Nach bestaetigter Bereitstellung fuer interne Google-Play-Tester wurde
der Core-Android-Eintrag auf DEV und Stage von `0.1.0(29)` auf `0.1.0(32)`
angehoben. PROD bleibt unveraendert mit leerem Katalog. Kein oeffentlicher
Store-Rollout, kein anderer App-/Plattformeintrag und kein iOS-Release.

Der Mobile-Releaseauftrag bestaetigt das unveraenderte signierte Bundle:

- Paket `com.my.clubunio.core`, Android `0.1.0(32)`.
- AAB SHA256 `9757d079ea1c4b0fb670b08a31e8c3baa3672cefc1c95544b2a37176b67070b6`.
- Gepruefter Nachweiscommit `9141066f3845a5f452af92afa3f31d11ec5e058b`;
  App-Quellen bytegleich mit dem gebauten Merge `dd5f3f6`.
- Interner Track `4701496297557430217`, Release7, Available to internal testers.
- Inhalt: KI-Rollenrechte, erneute Freigabe-/Capabilitypruefung und App-Sperrkorrektur.
  Spaetere unabhaengige Eltern-UI-Aenderungen sind in diesem Bundle nicht enthalten.

[Interner Testzugang](https://play.google.com/apps/internaltest/4701496297557430217).
Der paketgebundene Update-Link im Katalog bleibt
[`play.google.com/store/apps/details?id=com.my.clubunio.core`](https://play.google.com/store/apps/details?id=com.my.clubunio.core).
Keine neue Testperson eingeladen, keine physische Installation behauptet.

## Begrenzte Konfigurationsaenderung

Der [deterministische Helper](update-android32-test-catalog.py) erlaubt nur DEV
und Stage, verlangt exakt einen vorhandenen Core-Android-Eintrag mit Build29
und prueft ENV-Katalog und vorhandenen nativen Configcache auf Uebereinstimmung.
Vorher wurden private Plaene mit Datei-/Metadatenhashes zur Pruefung erstellt.
Erst nach Review wurden beide Instanzen nacheinander angewandt.

Nur `CLUBUNIO_MOBILE_RELEASES_JSON` und der zugehoerige Cachewert wurden ersetzt.
Alle anderen ENV-Bytes und alle anderen PHP-Konfigurationswerte sind erhalten;
UID, GID, Mode und ACL-xattr wurden verglichen. Private Vorherbilder und
Metadaten liegen unter `/root/clubunio-releases/android32-catalog-dev-20261211`
bzw. `android32-catalog-stage-20261211`. Vor dem atomaren Ersatz schuetzen
exakte Vorherhashes gegen parallele Aenderungen. Kein breites `config:cache`,
kein Datenbankzugriff zur Aenderung, keine Migration und keine Provideraktion.

Als reale App-Benutzer `www-data` und `clubunio-stage` wurden die Katalogwerte
nachgelesen. Nach kontrolliertem FPM-Reload bestaetigten reale HTTPS-Bootstraps
je200 mit genau Build32; alle anderen Eintraege bleiben erhalten. PROD wurde
nur lesend kontrolliert: Katalog weiterhin `[]`, geschuetzte ENV-/Cachehashes
und alle62 KI-Laufzeitdateien weiterhin identisch zum vorigen Release.

Die [KI-Releasebelege](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md) prueften zuerst
unveraenderte geschuetzte Konfiguration am KI-Releasezeitpunkt. Diese spaetere,
gesondert autorisierte DEV-/Stage-Katalogaenderung ersetzt diesen Nachweis nicht.
Die alten Vorherhash-Guards werden nicht erweitert oder nachtraeglich angepasst.
Ein erneuter Aufruf des alten exakten KI-Verifiers wuerde diese inzwischen
absichtlich geaenderten DEV-/Stage-Cachehashes deshalb verweigern.

## Nachweise und Rueckweg

Sanitierte Belege: [DEV](evidence/ai-platform-20261210/dev-android32-catalog.json),
[Stage](evidence/ai-platform-20261210/stage-android32-catalog.json),
[unabhaengiger Readback inklusive PROD](evidence/ai-platform-20261210/android32-catalog-readback.json).
Keine Secrets, ENV-Inhalte oder privaten Sicherungen werden versioniert.
Helper SHA256 `7dc916a61939c39e7bbbab116c6f79c721e58ca80125fbf8226e2511f8dd3b31`.

Rueckweg nur nach exaktem aktuellen Hashvergleich: eigene Vorherbilder von
ENV und Cache einschliesslich Owner/ACL wiederherstellen, FPM kontrolliert neu
laden und Bootstrap pruefen. Bei paralleler Konfigurationsaenderung separat
vereinigen, niemals die ganze fremde Konfiguration ueberschreiben. Der Helper
fuehrt diese begrenzte Ruecknahme bei Fehler automatisch aus.

Bestehende Backend-Katalogtests und Mobile-Updatebanner-Regressionen bleiben
Teil der vollstaendigen Pflichtsuite vor dem abschliessenden Push. Ein Update
erscheint beim naechsten frischen Bootstrap nur fuer dieselbe native Kennung
und Plattform mit aelterem Build. Persoenliche Geraeteabnahme bleibt separat.
