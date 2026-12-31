# Keycloak 26.8.4 – Mailversand am 01.01.2027

## Ursache und Umfang

Im optimierten Build war das ClubUnio-JAR registriert, die explizite Auswahl
des E-Mail-Providers fehlte. Der unveränderte Build reproduzierte den Fehler
`EmailTemplateProvider.setRealm` beim Versand. Der neu gebaute Stand verwendet
`kc.spi-email-template--provider=clubunio`. Geändert wurden ausschliesslich
`generated-bytecode.jar` und `transformed-bytecode.jar` im Quarkus-Build.
Version, Provider-JAR, Themes, SMTP-Konfiguration und Datenbankschema blieben
gleich. Keycloak ist ein gemeinsamer Dienst für DEV, Stage und PROD auf dem VPS.

## Verbindliche Mailprüfung für den Patch-Agenten

1. Vor dem Build das Provider-JAR und die Themes für die Zielversion prüfen.
   In der getrennten Kandidateninstallation
   `bin/kc.sh build --db=postgres --spi-email-template--provider=clubunio`
   ausführen. Den optimierten Build einschliesslich Provider und Themes sichern
   und mit dem zu prüfenden Artefakt abgleichen.
2. Auf dem VPS als root den geprüften Test mit
   `python3 -I -B tools/keycloak-mail-smoke.py /absoluter/Pfad/zum/Kandidaten`
   starten. Das Werkzeug benötigt systemd, Python 3.12, PostgreSQL 16, Java,
   OpenSSL und einen für die isolierte Testkennung lesbaren Build. Geprüfte
   SHA-256 des Skripts für beide Automationen
   `6fa958be25ba9651599c3fa9db9a41ca4eaedd7b5fa8cf35d2ba63f7be193c10`.
   Nach Skriptänderungen die Hashbindung erst nach Prüfung aktualisieren.
3. Der Test verwendet eine flüchtige systemd-Instanz mit eigenem Netzwerk,
   unprivilegierter Kennung und privatem temporärem Verzeichnis. Sie startet
   eine leere PostgreSQL-Instanz, HTTPS mit lokal geprüftem Testzertifikat und
   einen SMTP-Empfänger auf Loopback. Die einzige Testdomäne für Empfänger
   ist `example.invalid`. Produktive Anmeldedaten werden nicht übernommen.
4. Für die beiden Login-Themes ClubUnio und SV Sissach jeweils DE und EN
   testen. Je Kombination müssen Bestätigung, Einladung mit Passwortaktion
   und Passwort-Reset über das Browserformular gelingen. Geprüft werden
   auch Empfänger, lokalisierter Betreff und Aktionslink in Text und HTML.
   Erwartet sind genau zwölf Nachrichten und Exit-Code 0. Bei Abweichung
   vor der Aktivierung stoppen. Die regulären Gate- und Freigaberegeln gelten.
5. Nach dem Dienstneustart dasselbe Werkzeug mit `/opt/keycloak` erneut
   ausführen. Zusätzlich am laufenden Dienst OIDC-Discovery, Login- und
   Resetformulare für DEV, Stage und PROD und die Fehlerprotokolle prüfen.
   Bei Fehlern den gesicherten Stand wiederherstellen und melden.
   Keine automatischen Nachsendungen. Der isolierte Test prüft weder externe
   SMTP-Relays der Vereine noch die Zustellung in echte Postfächer.

## Sicherung und Rückweg

Der private Releaseordner enthält das geprüfte Sicherungsarchiv, das
Keycloak-Backup sowie den bisherigen Quarkus-Build. Die Wiederherstellung
der separaten Keycloak-Datenbank in einer abgeschotteten PostgreSQL-Instanz
wurde geprüft. Vor dem Austausch die versiegelten Hashes erneut vergleichen.
Bei einem Fehler den Dienst stoppen, das bisherige Verzeichnis `lib/quarkus`
wieder einsetzen, starten und Erreichbarkeit prüfen. Das stellt auch den
bekannten Mailfehler wieder her. Keine Datenbanksicherung über den laufenden
Bestand spielen und keine bereits angenommenen Mails erneut auslösen.

## Releasebeleg

Für das gemeinsame System wurden zwei getrennte Owner-Pläne mit dem
ClubUnio-PROD-Wrapper geprüft. Beide verwenden den Teststand
`77d1686755124ed8bdbf0413f7efa3840c27cddf` und den unveränderten
Gate-Code aus `8f601de1`. Bei jedem Plan durchliefen inspect, check und
apply je eine frisch wiederhergestellte PROD-Kopie. Je 377 Bestandsprüfungen,
16 geschützte Runtime-Dateien und gleiches Schema. Keine DDL.

| Schritt | Release-ID |
| --- | --- |
| Keycloak neu starten, Build prüfen und bei Fehler zurücksetzen | `34a3b5ba060246ba9fb8bca7b2bf10ff` |
| Zwei einzeln freigegebene Bestätigungsmails über den bestehenden Registrierungsablauf nachsenden | `1acab27c0b4c453fb27281e0a0055bc1` |

Der bisherige Build scheiterte im isolierten Kontrollversuch. Kandidat und
installierter Build bestanden je zwölf Prüfungen. Keycloak wurde um 00:41 Uhr
Schweizer Zeit neu gestartet. Der Host lief durch. Die Anzahl der Keycloak-
Migrationseinträge blieb bei 238. OIDC-Discovery, Login- und Resetformulare
mit frischen Sitzungen in DE und EN sowie die Statusseiten von DEV, Stage
und PROD waren erreichbar. Im Protokoll erschienen einzelne Warnungen wegen
fehlender Cookies bei als Bot gekennzeichneten Abrufen. Der Providerfehler trat bei den Nachsendungen nicht auf.

Die Kopieprobe des Owner-Kommandos lief auf einem getrennten PostgreSQL-
Server im isolierten Netzwerk mit simulierten HTTP-Antworten. Sie bestätigte
den Übergang von zwei offenen Zustellungen in den Versandstatus. Erst danach
wurden die beiden eindeutig zugeordneten offenen Anträge nochmals auf dem
VPS geprüft. Die zuständige Anwendung prüfte Identität, E-Mail-Adresse,
Kontoverknüpfung, Tenant und Rücksprungziel. Beide Anträge erhielten ein
um 00:45 Uhr Schweizer Zeit ein neues 24-Stunden-Fenster. Je ein HTTP 204 von Keycloak, je eine abgeschlossene
Zustellung im Backend. Die verschlüsselten Antragsinhalte wurden dabei wie
im regulären Ablauf entfernt. Die Konten wurden durch die Nachsendung weder
freigeschaltet noch manuell verifiziert. Die Bestätigung durch die Empfänger
und der tatsächliche Posteingang sind eigenständige Schritte.
