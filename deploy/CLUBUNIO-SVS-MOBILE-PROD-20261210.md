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

## Push und Geräteabnahme

Das Firebase-Projekt für beide Vereinskennungen ist `my-sv-sissach`.
Im Sissacher Firebase-Konto ist FCM HTTP v1 aktiv. Die iOS-App hat
APNs-Schlüssel für Entwicklung und Produktion. Die vorhandenen
Dienstkontodateien auf dem Arbeitsplatz gehören zu `clubunio-e8d01`.
Im alten SV-Sissach-App-Repository wurden die beiden Clientdateien
gefunden. Ein Dienstkontoschlüssel war dort nicht vorhanden. Sobald der
berechtigte FCM-Zugang verfügbar ist, müssen beide Vereinspakete in
`CLUBUNIO_MOBILE_PUSH_APPS` an dieses Projekt, Mandant 12 und die
exakte PROD-Origin gebunden werden.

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

Je ein Konto für Apple und Google mit rein synthetischen Vereinsdaten
vorbereiten. Die bestehende Stage-Review-Instanz ist ausserhalb des
festen PROD-Profils. Für die Store-Binärdatei muss der Review-Einstieg
einen isolierten Datensatz erreichbar machen. Das Konto darf weder
den produktiven SV-Sissach-Datenbestand noch Plattformzugriff erhalten.
Vor dem Hinterlegen der Zugänge im Store die Anmeldung mit der
einzureichenden Binärdatei reproduzieren. Zugangsdaten bleiben in
privater Ablage.

Die lesende Stage-Abnahme vom 10.12.2026 hat beide isolierten Konten
im synthetischen Mandanten 184, jeweils genau eine Trainerzuordnung,
die private Ablage und sechs synthetische Mitglieder bestätigt. Die
Konten sind weiterhin im Status `pending_keycloak`. Die Prüfung der
Einreichung verwendet nach verfügbarer Verknüpfung diese Schritte

1. Im signierten Build anmelden und den sichtbaren Demoverein prüfen.
2. Einen Demotermin unter **Termine** öffnen und die Teilnahme bestätigen.
3. Unter **Mitglieder** den eigenen Demoausweis öffnen.
4. Unter **Spesen** einen synthetischen Beleg als Entwurf erfassen.
5. Mit den Reviewer-Konten den Zugriff auf andere Vereine, fremde
   Mitglieder und die Plattform prüfen.
