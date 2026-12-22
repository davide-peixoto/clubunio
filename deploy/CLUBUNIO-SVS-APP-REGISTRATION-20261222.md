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

## DEV und Stage

Die App verwendet für DEV `dev-clubunio.svsissach.ch` (Mandant 4) und für
Stage `stage-clubunio.svsissach.ch` (Mandant 3). DEV erreicht die vorgesehene
Cloudflare-Eingangsprüfung direkt über den alten DNS-Verweis und erhält 403.
Stage erreicht Cloudflare, doch der TLS-Handshake für die Vereinsdomain
scheitert. Die zentralen Instanzen liefern ihre Bootstrap-Antwort weiterhin.
Zur Abnahme müssen beide Vereinsdomains öffentlich HTTP 200 mit Vereins-ID
und Keycloak-Freigabe liefern.
