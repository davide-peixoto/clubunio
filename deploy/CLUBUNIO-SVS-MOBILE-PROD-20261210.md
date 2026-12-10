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

## Push und Geräteabnahme

Das Firebase-Projekt für beide Vereinskennungen ist `my-sv-sissach`.
Die auf diesem Arbeitsplatz verifizierten Dienstkontodateien gehören
zu `clubunio-e8d01`. Der aktuell angemeldete Firebase-Benutzer hat
keinen bestätigten Zugriff auf das Vereinsprojekt. Sobald der
berechtigte FCM-Zugang verfügbar ist, müssen beide Vereinspakete in
`CLUBUNIO_MOBILE_PUSH_APPS` an dieses Projekt, Mandant 12 und die
exakte PROD-Origin gebunden werden. iOS benötigt zusätzlich die für
die Vereinskennung wirksame APNs-Anbindung und Push-Provisionierung.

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
