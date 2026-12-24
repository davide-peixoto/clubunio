# Websiteformular → ERPNext CRM (03.12.2026)

Auftrag: Anfragen von clubunio.com automatisch als Leads im produktiven
ERPNext erfassen. Keine Rechnungs-, Zahlungs-, Mahn- oder Kundenautomatisierung.

## Verhalten und Feldzuordnung

Die getrennte statische RunCloud-Webapp `unio` verwendet weiterhin ihr
bestehendes Formular mit Origin-, Laengen-, Auswahl-, Rate- und CAPTCHA-Pruefung.
Gueltige Anfragen werden ausserhalb des Webverzeichnisses verschluesselt und
atomar gespeichert. Erst danach bestaetigt das Formular den Eingang. Ein lokaler
Dienst liefert normalerweise innerhalb einer Minute an ERPNext; bei Stoerungen
bleibt die Anfrage erhalten und wird mit wachsendem Abstand bis maximal einer
Stunde erneut versucht. Es gibt keine automatische Verwerfung offener Anfragen.

- Neue E-Mail-Adresse: Lead mit vollstaendig erhaltener Kontaktperson in
  `first_name`, Verein in `company_name`, E-Mail in `email_id`, Drucksprache
  DE/EN, Quelle `utm_source = ClubUnio Website`, Lead Owner `info@clubunio.com`.
- Demo/Angebot/beides, Eingangszeit in UTC, Verein, Kontakt, E-Mail, Mitgliederzahl,
  Paket-ID, Interessen und unveraenderter Nachrichtentext stehen als CRM-Notiz
  in der Sprache der Anfrage. HTML aus Eingaben wird escaped.
- Bereits genau ein Lead zur E-Mail-Adresse: neue Notiz an diesem Lead. Keine
  Ueberschreibung von Kontakt-/Vereinsdaten, Quelle, Sprache oder Status;
  auch `Do Not Contact` bleibt erhalten. Keine Kontaktaufnahme durch den Dienst.
- Mehrere vorhandene Leads zur selben E-Mail: keine automatische Auswahl oder
  Zusammenfuehrung; Anfrage bleibt fuer die manuelle Klaerung in der Warteschlange.
- Jede Notiz hat eine eindeutige `custom_clubunio_request_id`. Eine wiederholte
  Zustellung nach Verbindungsabbruch oder Prozessneustart erzeugt keine zweite
  Notiz. Browser erhalten eine zufaellige Anfrage-ID; ohne JavaScript werden
  gleiche Inhalte am selben UTC-Tag dedupliziert. Geaenderte Inhalte sind neu.
- E-Mail-Laenge ist konsistent auf140 Zeichen begrenzt, passend zum nativen
  ERPNext-Leadfeld. Sonstige bisherige Formulargrenzen bleiben erhalten.

Die bisherige Formular-E-Mail bleibt bei vorhandener SMTP-Konfiguration als
zusaetzliche Benachrichtigung erhalten. Fehlender oder gestoerter Mailversand
verhindert die erfolgreiche CRM-Erfassung nicht. Bei deaktivierter CRM-Integration
bleibt der bisherige SMTP-Pfad als Rueckweg erhalten. Die ERP-Mail-/Schedulerpause
und die harten Zahlungssperren bleiben unveraendert.

## Technik und Rechte

Kein ERP-Administratorpasswort, API-Key oder API-Secret im Webprozess, HTML oder
JavaScript. Der FPM-Benutzer darf ausschliesslich die private Outbox verwenden:
`/var/lib/clubunio-website-crm`, root-owned, Sticky-Bit, Gruppe runcloud.
Payloads AES-256-GCM mit zufaelliger Nonce und authentifizierten Daten; Datei0600.
Der Schluessel ist root-owned0640, keine Webroot-/Git-Ablage. Atomarer Dateiaustausch,
Dateisperre und fsync; maximal5000 offene Anfragen, danach Fehler statt falscher
Erfolgsmeldung. Erfolgreiche Payloads werden geloescht, reine Zustellbelege nach30 Tagen.

Root-eigene Bridge unter `/opt/clubunio-website-crm`, systemd-Timer alle60 Sekunden.
Kein oeffentlicher ERP-Intake-Endpunkt. Die Bridge verarbeitet feste JSON-Felder
und ruft den nativen Frappe-ORM im bestehenden ERP-Container auf. Daten werden
niemals als Code oder Shellargument interpoliert. Symlink-Payloads werden abgewiesen;
Retry-Metadaten liegen ausserhalb des durch den Webprozess beschreibbaren Ordners.
PrivateNetwork, ProtectHome, ProtectSystem und NoNewPrivileges fuer den Dienst.

Technischer ERP-Benutzer `website-crm@clubunio.com`, zufaelliges nicht ausgegebenes
Passwort, keine API-Zugangsdaten oder Willkommensmail. Rolle
`ClubUnio Website CRM`: Lead lesen/anlegen/bearbeiten; keine Erstellung von
Sales Invoice, Payment Entry, Bank Transaction, Quotation, Customer oder Supplier.
Kein `ignore_permissions` bei der Lead-Erfassung. Nur die einmalige Einrichtung
von Rolle, Benutzer, Custom Field, DE/EN-Label und UTM-Quelle laeuft administrativ.
ERPNext16 verwendet `UTM Source`; keine alte `Lead Source`-DocType-Annahme.

Lokale Laravel-Marketingquelle verwendet denselben Outbox-Code, standardmaessig
deaktiviert (`CLUBUNIO_MARKETING_CRM_ENABLED=false`). Dieser Release aendert nur
die oeffentliche Website und die eigene ERP-/Bridge-Konfiguration; kein Nachzug
fremder Backend- oder Registrierungsarbeiten auf DEV, Stage oder ClubUnio PROD.
Static-Exporter kopiert den wiederverwendbaren Handler und das Anfrage-ID-Skript mit.
DE/EN-Datenschutzhinweise beschreiben die CRM-Verarbeitung und Zwischenablage.

## Abnahme und Release

Lokale Formular-/Outboxtests:7 Tests/62 Assertions. Verschluesselung, Idempotenz,
DE/EN-Erfolg erst nach Speicherung, Speicherfehler ohne Bestaetigung und
bisheriger Mailpfad sowie kombinierte CRM-/Mailzustellung mit In-Memory-Mailtransport
geprueft; kein echter Testmailversand. Sprachpruefer:
3078 Schluessel DE/EN erfolgreich; CRM-Notiz-/Feldlabelkatalog ebenfalls DE/EN.

Isolierte aktuelle ERP-Kopie mit eigenem DB-Benutzer, internem Netz, Redis und
Site-Volume: wiederholbare Einrichtung, unveraenderte bestehende Fachtabellen,
Lead-Anlage, doppelte Zustellung, Folgeanfrage, DE/EN-Notizen, HTML-Escaping und
`Do Not Contact` erfolgreich. Synthetische Daten ausschliesslich in der Kopie,
anschliessend alle temporaeren Ressourcen entfernt. Worker-Ausfalltest: offene
Payload bleibt erhalten, Wiederanlauf liefert und loescht sie, Symlinks ignoriert.
Separater echter PHP-HTTP-Test in privater Fixture: valide DE/EN-POSTs, Dedupe,
ungueltige E-Mail/Origin und PHP/Python-AES-GCM-Interoperabilitaet erfolgreich.
Live-CAPTCHA wird fuer keinen Test deaktiviert oder umgangen.

Gepinnter Quellstand `5bda3eb40c5a3402a2130a0551ed39cf5d75d575`, Release-ID
`3a8e0f1240314862944e618385c21d78`. Acht Website-Dateien gezielt vorbereitet:
Root/DE/EN, beide Datenschutzseiten, Handler, Outboxklasse und Anfrage-ID-JavaScript.
CAPTCHA-Konstanten aus dem bestehenden Handler uebernommen; Optionen, SMTP-/Google-
Umgebung und Integrations-JavaScript unveraendert. Vorherbilder mit POSIX-ACLs sichern,
Dateien atomar austauschen, PHP-Syntax und native FPM-Lesbarkeit pruefen.
Frische ClubUnio-PROD-Kopie,184 Migrationen, erwarteter Schemahash
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`,
keine History-Runtime-Abweichung; Installation ausschliesslich ueber versiegeltes Gate.

Erste Produktivfreigabe erfolgreich:257 Erhaltungspruefungen, Wiederholung0Writes,
sechs oeffentliche HTML-/JS-Dateien per HTTPS und SHA256 identisch. Ungueltige
Formularangaben werden abgewiesen; valide Angaben ohne CAPTCHA-Token erreichen
weiterhin nur die CAPTCHA-Fehlermeldung. Die kanonische Formularadresse liegt
auf `www.clubunio.com`; die Hauptdomain leitet dorthin weiter.

Produktive lokale Durchlaufpruefung als echter FPM-Benutzer: verschluesselte
Anfrage → systemd → native CRM-Rolle → ein Lead mit zwei DE/EN-Notizen,
doppelte Zustellung ohne zusaetzliche Notiz. Synthetischer Lead und seine Notizen
danach gezielt entfernt; keine echten Anfragen oder Kontakte geloescht.
Kein Testmailversand. Ein echter Browserabschluss mit Google-CAPTCHA ist damit
nicht belegt; der bestehende Schutz bleibt unveraendert aktiv.

Gezielter Mail-Nachzug: Quellstand `31c86b3cda49a05c7e2a912d6751dd4a897c9142`,
Release-ID `29b8a9629d8b44b2b2edb920be2c73c2`. Nur `inquiry.php` mit gleichen
CAPTCHA-Konstanten und ACLs austauschen. Bisherige SMTP-Benachrichtigung erhalten,
CRM-Erfolg unabhaengig vom Mailergebnis. Keine neue ERP-/Schemaaenderung.
Auch dieser Nachzug ist produktiv aktiviert: erneut257 Erhaltungspruefungen,
Wiederholung0Writes und unveraendertes Schema/History-Runtime. Zustell-/Dedupe-
Durchlauf danach erneut erfolgreich; synthetische Testeintraege entfernt.

## Betrieb, Sicherung und Rueckweg

`systemctl status clubunio-website-crm.timer clubunio-website-crm.service`,
`journalctl -u clubunio-website-crm.service` und private `health.json` zeigen
Zustellungen, Fehler, offene Anzahl und Alter der aeltesten Anfrage. Keine
Kontakt-/Nachrichteninhalte im Journal. Bei Fehlern Daten erhalten, Ursache beheben
und Dienst erneut starten; eindeutige Anfrage-ID macht Wiederholung sicher.
Keine unverschluesselten Exporte oder pauschales Loeschen der Warteschlange.

Native ERP-Sicherungen enthalten Lead-/Notizdaten, Unique-Index, Rolle, Benutzer
und Einstellungen. Zusaetzlicher stuendlicher AES-GCM-Backupdienst sichert Bridge,
offene Payloads, Zustellbelege und Outboxschluessel unter gegenseitigen Sperren.
30 Tage Aufbewahrung unter `/root/clubunio-backups/website-crm`; separater AAD,
bestehender geschuetzter ERP-Backupschluessel. Verschluesselte Arbeitsplatzkopie
zusaetzlich moeglich; automatische Offsite-Uebertragung bleibt separat offen.

Nach Einrichtung ERP-Sicherung mit805 Tabellen und Gesellschaft1 erfolgreich
in isolierte DB restauriert, Probe-DB entfernt. Zusaetzliche verschluesselte
Arbeitsplatzkopien von ERP und Bridge/Outbox: SHA256 und AES-GCM-Entschluesselung
lokal bestaetigt; keine Schluessel, Uploads oder Sicherungen im Repository.
[Sanitisierter Gesamtnachweis](evidence/website-crm-20261203.json).

Rueckweg als erneut gepruefter Release: Website-Dateien aus dem privaten
`before` gezielt mit ACLs zurueckspielen, CRM-Timer stoppen und Outbox erhalten.
Keine Loeschung echter Leads/Notizen. Custom Field/Benutzer nicht pauschal entfernen;
eindeutige IDs fuer spaetere Wiederaufnahme behalten. Deaktivieren des CRM-Flags
aktiviert den bisherigen SMTP-Pfad; dessen vorhandene Konfiguration erhalten.


## RunCloud-FPM und echter Browsernachweis (24.12.2026)

Beim Website-Refresh eine bestehende FPM-Pfadsperre gefunden: Die private Outbox
war für den CLI-Benutzer lesbar, aber realpath_turbo.open_basedir des Pools unio
enthielt nur Webroot, PHP-Sessions und /tmp. Deshalb blieb die SMTP-Bestätigung
möglich, während die CRM-Aktivierungsdatei im FPM-Prozess unsichtbar war.
Über Konfigurationsrelease d24c9644307146ab96974e9acb1949de gezielt
/var/lib/clubunio-website-crm ergänzt; keine andere Freigabe oder SMTP-Änderung.
Frische PROD-Kopieprüfungen, echte private FastCGI-Prüfung und danach Browser-
reCAPTCHA → Formular → Outbox → Timer → Lead/Notiz samt Zustellbeleg bestanden.
QA-Lead CRM-LEAD-2026-00001 ist ausdrücklich ein Test ohne Kontaktwunsch.
[Release, Rückweg und Erhaltung bei RunCloud-Neuerzeugung](CLUBUNIO-WEBSITE-REFRESH-20261224.md#crm-liveabnahme-und-gezielter-php-nachzug).
