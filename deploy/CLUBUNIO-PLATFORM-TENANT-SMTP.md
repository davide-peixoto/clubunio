# Vereinsbezogener E-Mail-Versand

Stand 16.12.2026. Die Erweiterung für Microsoft 365, die Vereinsverwaltung
und die Rotation sind auf PROD ausgeliefert. Der PROD-Release hat das
vorhandene Datenbankschema und die zentralen Mail- und Providerkonfigurationen
erhalten. Das SV-Sissach-Profil verwendet Microsoft Graph mit dem Absender
`noreply@svsissach.ch` und einem bis 16.12.2028 gültigen Client-Secret.
Graph hat die einzelne Testnachricht `CU-SVS-M365-20261216-073903` an das
Vereins-Adminpostfach angenommen.

## Einrichtung und Versand

Vereinsadministratoren verwalten den Versand unter **Einstellungen → E-Mail-Versand
des Vereins**. Die Plattformverwaltung steht auf zentralen Plattformhosts unter
`/platform/tenants/{id}/smtp` zur Verfügung. Speichern erfordert eine Begründung,
die aktuelle Revision und eine erneute Berechtigungsprüfung in der Transaktion.

- **Microsoft 365 über Graph.** Die als Entra-Benutzername (UPN) erreichbare
  Absenderadresse, Entra-Mandanten-ID,
  Anwendungs-ID und den Wert des Client-Secrets hinterlegen. Die Entra-App
  erhält in Exchange Online die Rolle `Application Mail.Send` mit einem Scope
  für das betreffende Absenderpostfach. Eine parallele organisationsweite
  `Mail.Send`-Freigabe würde diese Einschränkung aushebeln. Der Dienst holt das
  Token automatisch und sendet über Graph `/users/{sender}/sendMail`.
- **Anderer SMTP-Anbieter.** Hostname, Port 465 mit TLS oder 587 mit
  verpflichtendem STARTTLS, Benutzername, Passwort und Absender hinterlegen.
  Bestehende Profile behalten dieses Format. Microsoft-SMTP-Hostnamen werden
  bei Aktivierung und bei der Transportauswahl zurückgewiesen.

Für SV Sissach das vereinseigene Microsoft-365-Absenderpostfach und dessen
App-Freigabe verwenden. Vor der Aktivierung die Scope-Prüfung in Exchange
ausführen und die Zustellung an einen freigegebenen Testempfänger verifizieren.
Graph-Status 202 bestätigt die Annahme zur Verarbeitung.

### Einrichtung und Rotation aus ClubUnio

Unter **Einstellungen → E-Mail-Versand des Vereins** die Absenderadresse
eingeben und das personalisierte Microsoft-365-Skript herunterladen. Das Skript
lokal mit PowerShell 7.4 oder neuer starten. Die Microsoft-Anmeldung erfolgt auf
dem Gerät des berechtigten Administrators. Das Skript übergibt das neue Secret
über HTTPS mit einem 30 Minuten gültigen Zugang für den Verein, den
Administrationsaccount, die Absenderadresse und die aktuelle Profilrevision.
ClubUnio prüft den Zugang bei Entra und speichert das Secret verschlüsselt.
Bei der Ersteinrichtung folgt die Aktivierung separat.

**Skript für neues Client-Secret herunterladen** erzeugt ein weiteres Secret
für dasselbe Postfach und die App aus der geführten Einrichtung. Das Profil
wechselt nach der Entra-Prüfung auf das neue Secret. Das bisherige Secret kann
nach dem Zustelltest in Entra entfernt werden. Die Standardlaufzeit beträgt
24 Monate. Kürzere Laufzeiten lassen sich für strengere Mandantenrichtlinien
direkt im Formular wählen.

### Eigenständiges PowerShell-Skript auf Windows

PowerShell 7.4 oder neuer in einer neuen Sitzung mit einem für Entra-App-Registrierung und
Exchange Application RBAC berechtigten Konto starten. Das Skript fragt nach dem
Absender. Der Mandant und das Adminkonto werden aus der Microsoft-Anmeldung
ermittelt. Die Werte lassen sich als `-TenantId`, `-ExchangeAdmin` und
`-Sender` vorgeben. `-Rotate` erstellt ein zusätzliches Secret für die vorhandene,
mit diesem Skript eingerichtete App. `-SecretMonths` legt die Laufzeit fest.

```powershell
pwsh.exe -NoProfile -ExecutionPolicy Bypass -File C:\ClubUnio\tools\Set-ClubUnioMicrosoft365Mail.ps1 -InstallDependencies
```

Die Execution Policy gilt für diesen Prozess. Microsoft kann bei der Anmeldung
für Graph und Exchange separat MFA und ein zugelassenes Gerät verlangen.
Das Skript prüft den Mandanten in beiden Sitzungen und den Exchange-Scope,
bevor es ein Client-Secret ausstellt.
Es verwendet keine organisationsweite Graph-Anwendungsberechtigung und
versendet keine Testmail.

Die Übergabedatei unter `%LOCALAPPDATA%\ClubUnio\Graph` enthält Absender,
Mandanten-ID, Client-ID und das Windows-DPAPI-verschlüsselte Secret. Für die
Übertragung in das ClubUnio-Profil nur das gleiche Windows-Konto auf diesem
Computer verwenden. Der ausgegebene Dateipfad reicht für die lokale Übergabe.
Nach einer Unterbrechung kann derselbe Aufruf die markierte App und den
geprüften Scope weiterverwenden. Eine bereits geschriebene Übergabedatei wird
vor der Ausstellung eines weiteren Secrets erkannt.

`PlatformTenantSmtp` verschlüsselt die gesamte Konfiguration mit Laravel Crypt.
GET liefert nur Metadaten. Ein leeres Secret erhält den gespeicherten Wert bei
unveränderten Anmeldedaten. Vor Validierung entfernt der Controller das Secret aus dem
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

Die beiden Versandarten verwenden das bestehende verschlüsselte Profil. Auf
Instanzen mit installierter Profiltabelle ist keine neue Migration erforderlich.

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
