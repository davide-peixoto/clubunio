# My SV Sissach auf PROD

Das App-Profil `sv_sissach_prod` bindet Version 2.0.0 (49) an
`https://my.svsissach.ch` und an den SV-Sissach-Mandanten 12. Der
öffentliche Mobile-Bootstrap und der native Keycloak-Einstieg benötigen
diese Origin in `CLUBUNIO_MOBILE_BOOTSTRAP_ORIGINS`.

## App-Links

Die produktive Domain erhält das Profil `svs_prod` in
`CLUBUNIO_EVENT_LINK_HOSTS`. iOS verwendet das Team `XP7296D478` mit
`com.my.sportvereinSissach`; AASA gibt nur `/event-check-in/*` frei.
Android verwendet `com.my.sportvereinsissach` mit
`CLUBUNIO_APP_LINKS_ANDROID_SVS_PROD_SHA256`. Als Quelle dient der
Digital-Asset-Links-Eintrag für diese App in der Google Play Console.
Die Test- und Core-Zertifikate bleiben getrennt.

## PROD-Freigabe und Abnahme

Release `02026e78e99b4222b9004328f57c45ec` hat den Mobile-Bootstrap
und die iOS-/Android-Zuordnung produktiv aktiviert. Der SV-Sissach-
Importvertrag wurde mit 199 Migrationen und identischem Schema auf
frischen Kopien geprüft. 285 native Erhaltungsprüfungen, null
Wiederholungsschreibvorgänge und kein Runtime-Drift. Die Betriebs-
konfiguration ausserhalb von Bootstrap und App-Links blieb erhalten.

Weitere 12 Prüfungen auf einer isolierten PROD-Kopie bestätigten
DE/EN, Mandant 12, HTTPS und die getrennten Store-Kennungen. Öffentlich
liefern Bootstrap, beide AASA-Pfade und `assetlinks.json` HTTP 200.
Die native Kopplung mit den App-Parametern führte per 302 über den
SV-Sissach-Client mit PKCE S256 zum Keycloak-Anmeldeformular (HTTP 200).
Der Geräte-Login inklusive Kontoanmeldung und Rücksprung steht aus.
[Sanitisierter Releasebeleg](evidence/svs-mobile-prod-20261210.json).

Privater Release-Ordner `/root/clubunio-releases/svs-mobile-20261210`.
Der Owner-Adapter erhält die Datei-Eigentümer und POSIX-ACLs bei der
Installation. Die Vorherbilder liegen in `before-install`. Ein
späterer Rückweg läuft erneut über den PROD-Release-Wrapper.

## Profilaufruf nach der Anmeldung

Der native Profilcontroller enthielt eine nicht initialisierte
Foto-Berechtigung. Der Account-Abschnitt des Stage-Patches behebt
auch den identischen PROD-Befund. Er berechnet die Berechtigung mit
dem bereits vorhandenen `ProfilePhotoService`; der Stage-Pilot-
Abschnitt gehört nur nach Stage. [Nativer Account-Patch](runtime-adapters/stage-store-review-20261210.patch).

Acht lesende Profilprüfungen in DE/EN auf der PROD-Kopie sowie acht
Prüfungen mit dem Kandidaten als tatsächlicher PROD-App-Benutzer
bestätigten HTTP 200. Der Gate-Release ist
`049b55901df548f0893e1c80fff0e898`. Der private Ordner
`/root/clubunio-releases/svs-mobile-profile-20261210` enthält
Kopiebeleg, exakten Kandidaten, Rückweg und die Ausgabe des erneuten
Apply in `apply-retry.json`.

Beim ersten Versuch war die generierte Laravel-Datei `services.php`
für den App-Benutzer nicht lesbar. Nach dem FPM-Neuladen lieferten
die Gesundheits- und Bootstrap-Endpunkte vorübergehend HTTP 500.
Der Profilcode wurde zurückgerollt. Die vorherige Importfreigabe
wurde nach Abgleich von Schema, Runtime, Konfiguration und
Push-Schlüssel bytegenau wiederhergestellt. Die Wiederherstellung
der App-Leserechte änderte den Inhalt der Cachedatei nicht.
Beide Gesundheitsendpunkte und der Vereins-Bootstrap lieferten
danach wieder 200. Der erneute Kopietest verwendet eigene
Laravel-Cachepfade ausserhalb der produktiven App.

## Push und Geräteabnahme

Das Firebase-Projekt für beide Vereinskennungen ist `my-sv-sissach`.
Im Sissacher Firebase-Konto ist FCM HTTP v1 aktiv. Die iOS-App hat
APNs-Schlüssel für Entwicklung und Produktion. Die vorhandenen
Dienstkontodateien auf dem Arbeitsplatz gehören zu `clubunio-e8d01`.
Die frühere Übernahme aus dem alten Backend hat das Vereins-Dienstkonto
bereits verschlüsselt unter `FCM_SERVICE_ACCOUNT_JSON` in Mandant 12
hinterlegt. Der Schlüssel entspricht dem privaten Importbeleg vom
02.12.2026. Der OAuth- und der FCM-HTTP-v1-Test mit `validate_only`
waren erfolgreich. Der Test sendete keine Benachrichtigung.

Release `3c9fabc3e75d4b6cb00cf9115de9afc6` hat die beiden
Vereinskennungen in der PROD-Push-Registry aktiviert. Beide Einträge
sind an Mandant 12, `https://my.svsissach.ch` und das Vereinsprojekt
gebunden. Die App liest den vorhandenen Schlüssel über eine private,
für den PROD-App-Benutzer lesbare Datei. Die Core-Einträge blieben
erhalten. Neun Push-Prüfungen auf der Kopie, acht weitere lesend als
tatsächlicher PROD-App-Benutzer und 285 Checks im Release-Gate bestanden.

Die allgemeine PROD-Versandsperre ist weiterhin wirksam. Die App kann
daher noch keine produktiven Pushs zustellen. Private Release- und
Vorherbilder liegen in `/root/clubunio-releases/svs-mobile-push-20261210`.
Die unabhängigen Zuordnungen wurden auch über Apples AASA-CDN und
Googles Digital Asset Links geprüft.
[Sanitisierter Push-Beleg](evidence/svs-mobile-push-prod-20261210.json).

Am 10.12.2026 wurde Associated Domains für die bestehende iOS-App-ID
aktiviert und nach erneutem Öffnen geprüft. Push Notifications war
bereits aktiv. Der App-Store-Profilassistent bot für diese App-ID kein
verfügbares Zertifikat an. Für den nächsten Build die Profile am Mac
mit Xcodes automatischer Signierung und dem passenden Distribution-Zertifikat
aktualisieren. Die Share Extension braucht ihre eigene Provisionierung.

Die Geräteabnahme verwendet die signierten 2.0.0-Builds. Prüfschritte
sind Anmeldung bis zur Rückkehr aus Keycloak, sichtbarer Verein,
Push-Registrierung und Zustellung im Hintergrund sowie Öffnen eines
Eventlinks vor und nach der Anmeldung. Android prüft zusätzlich den
verifizierten Domainstatus. HTTP- und Kopietests dokumentieren die
Serverseite separat.

## Review-Testzugänge

Die beiden vorbereiteten Konten wurden auf ausdrücklichen Auftrag
ausschliesslich auf Stage aktiviert. Sie haben jeweils genau eine
Trainerzuordnung im synthetischen Mandanten 184, private Ablage und
keinen Plattformzugriff. Das produktive Vereinsprofil bleibt fest
an Mandant 12 gebunden. In den Stores sind die Stage-Zugänge daher
noch nicht als Zugang für die PROD-Binärdatei eingetragen.

Der vollständige native HTTPS-Anmeldeablauf war für beide Konten
erfolgreich, einschliesslich Keycloak, Rücksprung und Token-Einlösung.
Profil, Bootstrap, My Teams, Teamplanung und Mitglieder lieferten 200.
Der Zugriff auf SV Sissach Stage lieferte 403. Beide Testsitzungen
wurden widerrufen.

Die native Stage-Pilotliste erhielt genau die beiden Reviewkonten.
Bei der Profilprüfung wurde ausserdem eine fehlende Initialisierung
der Foto-Berechtigung entdeckt. Sie verwendet jetzt die vorhandene
Berechtigungsprüfung. Der Stage-Adapter hat 14 lesende Prüfungen
bestanden. [Reproduzierbarer Stage-Patch](runtime-adapters/stage-store-review-20261210.patch).

Die privaten Zugangsdaten liegen auf dem VPS unter
`/root/clubunio-review/stage/credentials.json` und auf dem
Betreiberarbeitsplatz in `C:\ClubUnio-Secrets\store-review`.
Für Stage gelten diese Prüfschritte

1. Im signierten Build anmelden und den sichtbaren Demoverein prüfen.
2. Einen Demotermin unter **Termine** öffnen und die Teilnahme bestätigen.
3. Unter **Mitglieder** den eigenen Demoausweis öffnen.
4. Unter **Spesen** einen synthetischen Beleg als Entwurf erfassen.
5. Mit den Reviewer-Konten den Zugriff auf andere Vereine, fremde
   Mitglieder und die Plattform prüfen.

## Nachtrag: Vorstartsperre aufgehoben

Am10.12.2026 um19:13 Europe/Zurich wurde die allgemeine Vorstartsperre
auf Betreiberauftrag nach frischer PROD-Kopie und Release-Gate aufgehoben.
Die oben dokumentierte fruehere Versandsperre beschreibt den damaligen Stand.
Push-Registry und Providerkonfiguration blieben unveraendert, keine Nachricht
wurde gesendet. Persoenliche Registrierung/Zustellung auf den Testgeraeten
bleibt abzunehmen. [Abnahme und Grenzen](CLUBUNIO-PROD-TESTSTART-20261210.md).
