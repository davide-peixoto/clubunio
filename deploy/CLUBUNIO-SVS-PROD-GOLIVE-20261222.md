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
