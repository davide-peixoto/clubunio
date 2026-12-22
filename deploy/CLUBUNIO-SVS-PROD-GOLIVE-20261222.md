# My SV Sissach · PROD-Freigabe

Der öffentliche Schweizer Google-Play-Eintrag und der Schweizer Apple App
Store wurden am 22.12.2026 geprüft. Der öffentliche App-Bootstrap für Mandant
12 liefert beide Store-Einträge für Version 2.0.1 (Build 56) und weiterhin die
Konto-Selbstregistrierung.

## Konten und App-Funktionen

Alle bestehenden lokalen SV-Sissach-Konten waren bereits aktiv. 43 bisher
geschlossene Portalzuordnungen mit gültiger, bereits genehmigter persönlicher
Dossierzuordnung wurden geöffnet. Verein, Rolle, Profile und bestehende
Dossierzuordnungen wurden beibehalten. Der Chat wechselte für SV Sissach von
Pilotbetrieb auf Freigabe nach den bestehenden Rollen- und Kontaktrechten
(Revision 5 → 6). Die übrigen vorhandenen Modulfreigaben waren bereits offen.

Keycloak nahm 45 Ersteinladungen und vier Ersatzeinladungen für abgelaufene
Links an. Aktuelle Einladungen blieben gültig. Die E-Mail-Bestätigung und die
erste Anmeldung bleiben persönliche Schritte. Der konfigurierte Absender war
`noreply@svsissach.ch`. Die Annahme durch Keycloak belegt keine Zustellung in
den Posteingang. Der Kontrollstand nach dem Lauf war 12 bestätigte Zugänge,
62 offene Einladungen, zwei ausstehende Konten, zwei ungültige E-Mail-Adressen
und vier Konten ausserhalb des Einladungsablaufs. Von den zwei ausstehenden
Konten hat eines bereits eine bestätigte zentrale Identität ohne sichere
lokale Bindung. Beim anderen fehlt eine gültige Portalzuordnung.

Die Community-Nachricht wurde als Entwurf vorbereitet. Der separate
Einladungsversand für Antragsstatus-Zugänge bleibt im bisherigen Testbetrieb.

## Abnahme und Rückweg

Release `abd272e509f64a7dad5acf6fe5539b88` wurde über den PROD-Wrapper
aktiviert. Die frische Kopie bestätigte die 43 Portaländerungen, die
Chat-Revision und die zwei Katalogeinträge. Die Vorprüfung des Wrappers
bestand 370 Erhaltungsprüfungen mit unverändertem Schema. Die öffentlichen
Katalogeinträge wurden nach dem Release über HTTPS geprüft. Die geschützten
Runtime-Pfade und die übrigen Env-/Cachewerte wurden beibehalten.

Der private Release-Ordner `svs-golive-20261222` enthält die gesicherten
Vorherbilder, die genaue Kontomenge und den Versandnachweis. Eine Rücknahme
der Portal- oder Chatfreigabe erfordert eine neue Kopieprüfung und muss
zwischenzeitliche Benutzeraktionen respektieren. Bereits angenommene
Einladungsmails lassen sich nicht zurückrufen.

## Nachprüfung der vier Ausnahmen

Die bisherige Anmeldung eines Geschäftsstelle-Kontos entsprach dem lokalen
Teil seiner eindeutigen Vereins-E-Mail-Adresse. Das aktive Dossier und der
Vereinsbenutzer hatten denselben Namen. Es gab weder eine zweite lokale
Zuordnung noch ein bestehendes Keycloak-Konto für diese Adresse. In PROD wurde
genau der Loginname korrigiert und auditiert. Keycloak nahm anschliessend
die reguläre Einladung an. Die bestehende MFA-Pflicht der Geschäftsstelle
wurde vor dem Versand bestätigt. Der Zugang wartet auf die persönliche
Bestätigung und Anmeldung.

Ein Austritt und ein technischer Website-Zugang gehören nicht zur
persönlichen Einladungsgruppe. Ein weiterer Fall bleibt offen, da der
Name im bestätigten Keycloak-Profil nicht zum Vereinsdossier passt. Die
Konten und ihre Berechtigungen wurden in diesen drei Fällen nicht geändert.

PROD-Release `8e690954bdc74cbbbf4d6f1fcd133fad` wurde über den
Release-Wrapper aktiviert. Die frisch restaurierte Kopie bestätigte
370 Erhaltungsprüfungen und genau die erwarteten Änderungen an `accounts`
und `object_changes`. Die erste Kopieprüfung stoppte vor Live-Änderungen
wegen eines falschen JSON-Typs im Audit-Insert. Nach dessen Korrektur wurde
der versiegelte Plan mit einer neuen Kopie geprüft und angewandt.

## PHPMaker-Sperren und Rollenentscheidung

Nach Betreiberkorrektur wurden die ClubUnio-Konten mit dem vorhandenen
PHPMaker-Export vom 11.12.2026, 16:44 UTC, abgeglichen. Die Prüfsumme der
exportierten Benutzertabelle wurde bestätigt. Die Zuordnung erfolgte über
den ursprünglichen Benutzernamen. Für die inzwischen korrigierte
Loginadresse wurde der vorige Benutzername aus dem Audit verwendet. Die
übrigen lokalen Konten und alle Vereinsrollen ausser der ausdrücklich
korrigierten Rolle wurden beibehalten. Der Abgleich führte keinen Import aus.

Release `9dfabdbc5c2043d3a893f09ff9ea5b82` deaktivierte auf PROD alle 41
eindeutig zugeordneten Konten mit `Activated=0`, schloss deren Portalzugang
und widerrief zwei bestehende App-Sitzungen. Die Rolle der ausdrücklich
genannten Person wurde von Geschäftsstelle auf Mitglied gesetzt. Beide
Profilzuordnungen wurden entfernt. Diese Person hatte die bereits vom
Provider angenommene Einladung noch nicht bestätigt und keine App-Sitzung.
39 Konten des gesperrten Bestands hatten zuvor eine Einladung erhalten.
Die frühere Einladung gewährt bei deaktiviertem ClubUnio-Konto keinen
Vereinszugang. Dieser Release versandte keine Einladungen.

Der PROD-Wrapper prüfte 370 Bestandstabellen auf einer frischen Kopie.
Die erwarteten Abweichungen betrafen `accounts`, `tenant_accounts`,
`mobile_sessions` und `object_changes`. Nach Aktivierung waren alle 41
Konten und Portalzuordnungen gesperrt, ohne verbleibende App-Sitzungen.
Der öffentliche Vereins-Bootstrap blieb erreichbar. Die Auswahl und die
Releasebelege liegen im privaten Release-Ordner `svs-legacy-user-hold-20261222`.

## Freigabe für die FF-11-Trainerrolle

Die ausdrücklich genehmigte Ausnahme öffnete den PROD-Zugang für genau
ein Konto mit einer aktiven Trainerzuordnung zu FF-11 (Saison 2026/2027).
Das Konto wurde aktiviert und der Portalzugang geöffnet. Die übrigen
40 Konten aus der Sperrliste waren bei der Nachprüfung weiterhin gesperrt.

Release `d70c4fff838642d7a1b36bdc2009fd94` wurde nach 370 Erhaltungsprüfungen
auf der frisch restaurierten PROD-Kopie über den Wrapper aktiviert. Der
Plan bestätigte ausschliesslich die Konto- und Portaländerung sowie den
Audit-Eintrag. Eine allfällige Rücknahme benötigt einen neuen geprüften
Plan und muss eine zwischenzeitliche Verknüpfung berücksichtigen.

Microsoft 365 nahm eine persönliche Einladung des Vereins an. Sie enthält
einen zwei Stunden gültigen Einmalcode und verlangt die erneute Anmeldung
mit dem vorhandenen Keycloak-Konto. Die öffentliche Einlöseseite war über
HTTPS erreichbar. Bei der Nachprüfung war die Einladung offen und die
Keycloak-Verknüpfung ausstehend. Der private Release-Ordner
`svs-ff11-trainer-20261222` enthält die Freigabe- und Versandbelege.

## Nachtrag zum Migrationsplan vom 22.12.2026

Release `88a820d609c14feb850038da2870f802` öffnete Konto und Portal
für drei bereits registrierte Mitglieder der Ba-Junioren 2026/27.
Alle drei hatten eine aktive Spielerzuordnung, ein genehmigtes eigenes
Dossier und eine bestätigte Keycloak-Verknüpfung. Bei der ersten Probe
griff noch die Trainerprüfung. Nach der Korrektur auf Spieler durchlief
der neue Plan inspect, check und apply mit 370 Bestandsprüfungen.
Geändert wurden nur accounts, tenant_accounts und object_changes.

Die produktive Prüfung mit MemberAccessService::canEnter wechselte bei
allen drei Konten von false auf true. HTTPS lieferte 302 am Einstieg und
200 am Health-Endpunkt. Die Rolle Mitglied blieb bestehen. Es gab keine
neuen Einladungen oder Passwortänderungen. Von den ursprünglich 41
gesperrten Konten bleiben 37 geschlossen. Weitere Ausnahmen einzeln
prüfen. Eine Rücknahme erfordert einen neuen geprüften Plan mit Prüfung
der aktuellen Rechte, Revisionen und Sitzungen. Der private Beleg liegt
unter `svs-ba-restore-20261222`.

## Abschluss der Kontenprüfung am 22.12.2026

Für die verbliebene Sperrliste entscheidet auf Anweisung des Betreibers
die aktuelle Mitgliedschaft in ClubUnio. Der frühere Aktivierungswert
des Altsystems ist für diese Freigabe unerheblich. Release
`884d04df4617499c8c88bb21d9a4def2` öffnete 26 Mitgliederzugänge und
zehn Trainerzugänge mit aktueller Teamzuordnung. Darunter ist ein
früheres Geschäftsstellenkonto mit unveränderter Vereinsadresse und
ausschliesslich der Rolle Mitglied. Es erhielt eine geprüfte Zuordnung
zum eigenen Dossier. Die früheren Zusatzprofile bleiben entfernt.

Nach Korrektur der Rollenprüfung auf der Kopie bestätigten inspect,
check und apply 370 Bestandsprüfungen. Nur account_member_links,
accounts, tenant_accounts und object_changes änderten sich. Der
PROD-Zugriffstest über MemberAccessService::canEnter bestätigte für
die ursprüngliche Gruppe 29 Mitglieder und elf Trainer. Ein ausgetretenes
Mitglied bleibt gesperrt. HTTPS ergab 302 und Health 200.
Keine Einladungen, Passwortänderungen oder Änderungen in Keycloak.
Die persönliche Erstaktivierung bleibt bei offenen Einladungen nötig.
Rücknahme nur über einen neuen geprüften Plan nach Abgleich der Sitzungen,
Revisionen, Verknüpfungen und späteren Freigaben. Privater Beleg unter
`svs-active-members-20261222`.
