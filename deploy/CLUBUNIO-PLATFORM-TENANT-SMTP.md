# Vereinsbezogene SMTP-Konfiguration

Stand 01.12.2026, lokal implementiert. Keine Servermigration oder Testsendung
ausgeführt.

## Einrichtung und Versand

Plattformadministratoren richten je Verein unter
`/platform/tenants/{id}/smtp` Hostname, Port 465/TLS oder 587/STARTTLS,
Benutzername, Passwort und Absender ein. Die Seite ist ausschliesslich auf
zentralen Plattformhosts verfügbar. Jede Änderung benötigt eine Begründung und
die aktuelle Revision; Plattformfreigabe wird in der Transaktion frisch geprüft.

`PlatformTenantSmtp` verschlüsselt die gesamte Konfiguration mit Laravel Crypt.
GET liefert nur Metadaten, niemals das Passwort. Leeres Passwort erhält den
gespeicherten Wert. Vor Validierung entfernt der Controller das Passwort aus dem
Request, damit es nicht als alte Eingabe in die Sitzung gelangt. Im Journal stehen
nur Revision, Aktivierungsstatus und Begründung; keine Zugangsdaten oder Providerantworten.

`TenantMailSettings::mailer()` und `fromAddress()` wählen die vereinsbezogene
Konfiguration. Ohne aktiviertes Profil beziehungsweise vor Migration bleibt der
bisherige globale Transport erhalten. Die dynamischen Mailer werden pro Aufruf
erstellt und nicht unter einem globalen Namen im MailManager gespeichert; dadurch
werden im Worker keine Zugangsdaten zwischen Vereinen wiederverwendet.

Folgende bestehende Versandpfade verwenden diese Auswahl:

- `TestMailService`: Vorlagen-Testversand.
- `CampaignMailQueue`: bestehender freigegebener Kampagnen-Testpfad.
- `TestOutboxDispatcher`: Spesen, Anmeldungen und Platzanfragen.
- `SponsorRunPublicService`: bestehende öffentliche Sponsorenlauf-Testoutbox.

Alle bestehenden Umgebungs-/Featurefreigaben, Empfängerbegrenzungen,
`TestMailGuard`, Wiederholungsregeln und Berechtigungen bleiben erhalten.
Die Konfiguration aktiviert keine neuen Versandabläufe. Authentifizierungs-/
Aktivierungs-/Passwortmails behalten ihren getrennten dedizierten Transport und
ihre vorhandenen Identitätsnachweise; Plattformmarketing bleibt zentral.

## Transportgrenzen

Nur FQDNs, keine IP-Literale/URLs und nur Ports 465 oder 587. DNS-Auflösung erfolgt
bei Transporterstellung. Alle A-/AAAA-Antworten müssen öffentlich sein; private,
Loopback-, Link-Local-, Shared-, Dokumentations-, Multicast- und reservierte Netze
werden abgewiesen. Gemischte öffentliche/private Antworten sind ebenfalls gesperrt.
Die Verbindung nutzt die bereits geprüfte IP statt einer zweiten Namensauflösung.
TLS prüft Zertifikatskette und ursprünglichen Hostnamen mit SNI; STARTTLS ist
verpflichtend. Kein Abruf frei wählbarer HTTP-URLs und kein Verbindungstest beim
Speichern. Laravel-Mailfakes werden respektiert, ohne echten Transport zu erzeugen.

## Migration und Rückweg

Gezielte additive Migration
`database/clubunio/2026_12_01_030040_platform_tenant_smtp.php`, Tabelle
`clubora.platform_tenant_smtp`. Enthält `tenant_id`, Revision, Aktivierungsstatus,
verschlüsselte Konfiguration, Bearbeiter und Änderungszeit. Zielguard erlaubt nur
die vorhandenen geprüften Instanzdatenbanken beziehungsweise den bestehenden
StageMigrationTarget-Vertrag. Vor Installation private Sicherung prüfen, nur diese
Migration anwenden und minimale Instanzrechte vergeben. Keine Vertrags-/Benutzer-
oder Vereinsdaten werden übernommen. Beim Coderückweg bleiben Tabelle und Audit
erhalten; `down()` ist gesperrt. Ein Profil kann vor Rückweg deaktiviert werden.

Routen aus `routes/clubunio-platform-smtp.php` innerhalb des bestehenden Webstacks
mit Session und CSRF laden. Texte vollständig DE/EN in `platform_smtp.php`.

## Prüfungen

Isolierte In-Memory-SQLite-Tests in `PlatformTenantSmtpTest`: Verschlüsselung,
Passworterhalt, keine Secret-Ausgabe/Session/Audit, Mandantentrennung, private und
gemischte DNS-Antworten, festgelegte IP, Zertifikatsnamensprüfung, TLS-Pflicht und
Ports, HTTP-Validierung, veraltete Revision und Rechtewiderruf. Die Transporttests
erzeugen ausschliesslich Transportobjekte, ohne Socketverbindung oder Mailversand.
WorkflowMailTheme-/TestMailGuard-Regressionen prüfen bestehende sichere Empfänger
und markentreue Ausgabe mit Array-Transport. PostgreSQL-DDL und native
Profilconstraints sind im GitHub-Lauf46536576805 auf isoliertem PostgreSQL16
geprüft. Instanzinstallation sowie Provider-/TLS-Verbindungsabnahme mit eigens
freigegebenem Testempfänger vor Aktivierung eines echten Profils bleiben separat.

## Owner-Oberfläche

Die Seite zeigt zuerst Versandstatus, Absender und Server als Übersicht.
Bestehende Zugangsdaten werden in „SMTP-Einstellungen bearbeiten“ geändert;
bei erstmaliger Einrichtung und Validierungsfehlern ist der Bereich geöffnet.
Server-/Zugangsfelder sind gruppiert, Versand-/Sicherheitshinweise separat
aufklappbar. Passwörter erscheinen weiterhin weder als Vorbelegung noch in
Fehlerrückgaben. DOM-/HTTP-Prüfungen bestätigen die standardmässig geschlossene
Bearbeitung, Revisionsfeld und automatische Wiederöffnung nach einem ungültigen
Port. Gemeinsamer gezielter Ansichtslauf: 22 Tests/133 Assertions, DE/EN grün.
