# Registrierung in My SV Sissach

Die SV-Sissach-App liest die Registrierungsfreigabe über den öffentlichen
Bootstrap. Auf PROD ist der Ablauf auf die freigegebene Vereinsdomain, den
zugeordneten Mandanten und dessen vorhandenen Keycloak-Client beschränkt.
`CLUBUNIO_MOBILE_IDENTITY_ORIGINS` gibt die Vereinsdomain für die öffentliche
Identitäts-API frei. `CLUBUNIO_REGISTRATION_APP_RETURN_DOMAINS` ordnet dieser
Domain das bereits im Markenbuild enthaltene App-Schema zu.

Der Bestätigungslink verwendet den bestehenden Vereinscallback. Der
signierte Rücksprung ist an Domain und Mandant gebunden und erteilt keine
Sitzung. Der bisherige Ablauf auf der zentralen Domain bleibt verfügbar.
Bestehende Vereinsbenutzer werden im Rahmen dieser Freigabe weder aktiviert
noch eingeladen. Die Freigabe bestehender Benutzer wartet auf den bestätigten
öffentlichen Google-Play-Eintrag.

## Native Abnahme

Die Prüfungen umfassen die öffentliche Bootstrap-Antwort, den Vereinsclient,
den DE/EN-Rücksprung, die Ablehnung eines auf die zentrale Domain kopierten
Links und die Erhaltung der Konten, Zuordnungen und Registrierungsanfragen.
Die Probe verwendet eine wiederhergestellte PROD-Kopie und simulierte
Provider. Ein physischer Gerätetest und echte Verifikationsmails werden damit
nicht belegt.

PROD-Release `b765f0b2a4e14231bf343e87b60cb6a3` wurde vom Release-Wrapper
aktiviert. Die Kandidatenprüfung auf der wiederhergestellten Kopie bestand
15 Funktionsprüfungen. Die Wrapperprüfung bestätigte 370 Erhaltungsprüfungen,
identisches Schema und keine geänderten Datentabellen. Die erste Aktivierung
wurde automatisch zurückgesetzt, weil der HTTP-Prüfclient am öffentlichen
Eingang 403 erhielt. Der erneute versiegelte Lauf nutzte denselben geprüften
Kandidaten und den regulären HTTPS-Prüfclient.

Öffentlich geprüft wurden der Bootstrap mit Mandant 12 und aktiver
Konto-Registrierung, der DE/EN-Rücksprung in die Vereins-App (HTTP 200)
und die Formularvalidierung ohne Kontodaten (HTTP 422). Die Schweizer
Play-Store-Seite zeigte den App-Namen und «Installieren». Diese Prüfung
ändert keine bestehenden Benutzer und löst keine Einladungen aus.

## DEV und Stage

Die App verwendet für DEV `dev-clubunio.svsissach.ch` (Mandant 4) und für
Stage `stage-clubunio.svsissach.ch` (Mandant 3). Der frühere DEV-DNS-Verweis
auf `peixoto.cloud` führte direkt zur Origin-Prüfung (HTTP 403). Für Stage
fehlte das Cloudflare-Zertifikat für die Vereinsdomain.

Beide Vereinsdomains sind als aktive Cloudflare Custom Hostnames mit TLS 1.2
als Mindestversion eingerichtet. Sie verwenden `dev.clubunio.com` und
`stage.clubunio.com` als getrennte Origins. Die vorhandenen Regeln für die
Origin-Kennung akzeptieren jeweils genau den ursprünglichen und den
zugehörigen Vereins-Hostnamen. Der DEV-Verkehrs-CNAME zeigt jetzt auf
`customers.clubunio.com`. Der vorhandene Stage-CNAME zeigt weiterhin auf
`stage.clubunio.com`. Zwei delegierte `_acme-challenge`-CNAMEs ermöglichen
die Zertifikatserneuerung. Der TXT-Eintrag `_cf-custom-hostname.dev-clubunio`
belegt den Besitz des DEV-Namens. Die PROD-Domain und ihr Eintrag blieben
erhalten.

Von aussen lieferten beide Vereinsdomains den App-Bootstrap und den nativen
Pairing-Start mit HTTP 200. Der Aufruf der nativen Loginroute leitete mit
PKCE S256 auf den jeweiligen Keycloak-Client weiter und zeigte das
Anmeldeformular. DEV verwendete `clubunio-sv-sissach-dev`, Stage
`clubunio-verein-stage`. Die öffentlichen Prüfungen wurden ohne Anmeldung
eines bestehenden Benutzers durchgeführt.

In My SV Sissach 2.0.0 (Build 52) auf einem Android-Emulator wurden über das
Umgebungsmenü beide Vereinsdomains ausgewählt. In DEV und Stage erschien
jeweils die Anmeldeseite und der Button «Anmelden» öffnete das echte
Keycloak-Formular. Auf PROD zeigte derselbe Build «Registrieren».
