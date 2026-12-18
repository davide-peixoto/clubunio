# SV Sissach: PROD-Teststart und Migrationsabnahme (10.12.2026)

Aktueller Folgeabgleich10.12.: weitere Eltern-/Bexio-Korrekturen auf PROD angewandt,
3360 Bindungen ohne ungeklaerte Status-/Betraegdifferenz live bestaetigt;
2 fehlende Bexio-Kontakte und konkrete Familienangaben bleiben offen.
[Neuer aktueller PROD-Nachweis](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).
Die folgenden bisherigen Zaehler beschreiben die jeweils fruehere Abnahme.

Aktualisierung spaeter am10.12.:323 weitere Elternbeziehungen und drei Igloo-Boxen
auf PROD angewandt und live nachgelesen;20 Elternbeziehungen und Hardwaretest
bleiben offen. Die folgenden Zahlen sind der historische Stand vor diesem Paket.
[Neuer PROD-Nachweis](CLUBUNIO-PROD-IGLOO-PARENTS-20261210.md).

## Auftrag und Umfang

Die technische Umstellung ist erfolgt; Testbuilds stehen laut Betreiber bereit.
Alban, Kiona und die beiden bestehenden Davide-Konten auf PROD pruefen,
ueberholte Startblockaden entfernen und den Stand der Fachmigration offenlegen.
Das zusaetzliche +1-Konto ist ausdruecklich nicht erforderlich. Weitere
Testpersonen werden spaeter benannt; der Betreiber versendet ihre Keycloak-
Einladungen selbst. Dieser Lauf versendet keine Einladung oder Benachrichtigung.

Der PHPMaker-Abgleich bleibt beendet. Die Automation wurde entfernt; letzter
erfolgreicher Live-Import war am10.12.2026 um13:49:45 Europe/Zurich, Ledger61,
0 Inserts/92 Updates/0 Konflikte. Der damalige Releaseprüflauf verwendete noch
einen lesenden Export. Heute wird die Releaseprobe ausschliesslich mit einer
ClubUnio-PROD-Kopie durchgeführt. [Aktueller Ablauf](CLUBUNIO-PROD-RELEASE-GATE.md).

## Zugaenge und Freigabe

Die Konten88/130 sind aktiv, persoenlich und beim SV Sissach Vereinsadmins.
Die Konten105/106 sind aktiv und haben Trainer-/Geschaeftsstellenrechte.
Alle vier Keycloak-Identitaeten sind eingeschaltet und E-Mail-verifiziert;
vorhandene exakte Subjectbindungen einschliesslich der geschuetzten nativen
Konfiguration sind erhalten. Der Portal-Rechtepruefer erlaubt allen vier den
Zugang; die drei Verwaltungskonten erhalten zusaetzlich Backofficezugang.
Kein Passwort, MFA-Verfahren, Plattformadminrecht oder manuelles Sonderrecht
wurde vergeben oder geaendert. Keine persoenliche Geraeteanmeldung behauptet.

Gefunden wurden deaktivierte Plattform-Keycloak-Migration und Vereins-
Einladungen sowie eine fehlende aktive Cachekonfiguration der allgemeinen
Versandsperre. Bestehende Servicezugangsdaten funktionieren: echter lesender
Keycloak-Adminaufruf200/JSON, keine Benutzer-/Mailaktion.

Die Freigabe aendert nur drei ENV-/Cache-Schalter:
`CLUBUNIO_KEYCLOAK_MIGRATION_ENABLED`,
`CLUBUNIO_VEREIN_OIDC_INVITES_ENABLED` und
`CLUBUNIO_MESSAGE_DELIVERY_ENABLED`. Die bestehende zeitliche Grenze10.12.2026
bleibt erhalten. Der Chat-Pilotfilter fuer Admin/Geschaeftsstelle wird ueber den
bestehenden versionierten Verwaltungsdienst auf `all` gesetzt. Fachrechte,
Mandantentrennung und persoenliche Chat-/Kontaktsicht bleiben wirksam.
Keine Queue gestartet, kein Nachrichtenrueckstand abgearbeitet und keine
allgemeine SMTP-, Marketing-, Provider- oder Zahlungseinstellung freigegeben.

## Chat-Testbetrieb wiederhergestellt (11.12.2026)

Beim Teststart wurde der Chat-Modus auf `all` gestellt. Eine spätere
Bearbeitung ergänzte die Rollen Admin und Geschäftsstelle, beliess den
Modus aber auf `all`. Die Rollenliste wirkt im Modus `pilot`.

Der ClubUnio-Verwaltungsdienst hat die PROD-Regel für SV Sissach auf
`pilot` mit den Rollen `admin` und `office` zurückgestellt
(Revision 4 → 5). Profil- und Einzelkontofreigaben sind leer. Der
Kopietest prüfte 80 aktive Konten, die Module-API für vier Rollen und
einen synthetischen Geschäftsstelle-Zugang. Nur die Modulfreigabe und
ihr Audit-Eintrag änderten sich. Die anderen 368 Tabellen blieben
identisch. Die regulären Portal- und Chatrechte gelten zusätzlich.

Der erste Live-Versuch rollte beim Modul-API-Test eines Kontos ohne
wirksamen Portalzugang zurück. Der unveränderte Schema-/Runtime-Stand und
die unveränderte Chat-Regel wurden vor Wiederherstellung der vorherigen
Importfreigabe geprüft. Der korrigierte Lauf
`b1dbe1bc38fd4d18ab06142a63b55a6f` bestand das PROD-Release-Gate
mit 293 Prüfungen und null Schreibvorgängen im Wiederholungslauf.

Die anschliessende lesende Prüfung als App-Dienstbenutzer prüfte die
Freigabe für alle 80 aktiven Konten und den Chat-Zugriff stichprobenweise
für Admin, Trainer und technische Leitung. Die Geschäftsstelle wurde
im Kopietest mit Portalzugang geprüft. PROD meldete HTTP 200. Es wurden
keine Nachrichten oder Benachrichtigungen versendet.

## Fachlicher Iststand

| Bereich | Nachweis / verbleibender Umfang |
| --- | --- |
| Schema |199 Migrationen ausgefuehrt; keine ausstehende Datei der nativen App.|
| Rechnungsempfaenger-/Anmeldungsreview |Live-Fachlisten jeweils0 offen;216 Mitgliederfaelle erledigt,820 historische/inaktive Faelle bewusst ausgeklammert.|
| Rechnungsempfaenger |Abschlussvorschau0 offene Selbst-Fallbacks/0 neu zu verknuepfende Vertreter; bestehende kanonische Entscheidungen erhalten.|
| Trainingsplaene |34 verifizierte Verknuepfungen,0 fehlende Planlinks. Historische Reviewkennzeichen bleiben als Archivnachweise erhalten;19 Qualitaetsprueffaelle sind kein fehlender Erstimport.|
| Planung |1'452 Vorkommen10.12.2026 bis30.06.2027 geprueft;0 Konfliktreferenzen bei Aussentrainings,0 abgesagte Eintraege in der Belegungsprojektion.|
| Spiele |7 Ueberlappungspaare an5 Fruehjahrsdaten; unterschiedliche SFV-Spielnummern und jeweils Quellzeit00:00. Keine erfundenen Anstosszeiten und keine entfernten Spiele.|
| Platzstatus / Halle |17 Aussenplatz-Sperrhinweise bei Spielen;404 Hallen-Konfliktreferenzen einschliesslich Verfuegbarkeit. Bestehende Sperren/Hallentermine gemaess Auftrag erhalten.|
| Automatische Termine |28 Mannschaften aktiv; regelmaessiger Job erfolgreich.|
| SFV |Gezielter bestehender Timer aktiv; letzter Lauf10.12.2026 14:15:02 Europe/Zurich erfolgreich. Kein neuer Providerjob.|
| Bexio |OAuth-/Rechnungsabruf200 mit echtem JSON; autorisierter PDF-Abruf als gueltiges PDF bestaetigt. Kein finanzieller Schreibaufruf.|
| Bexio-Sonderfaelle |8 erneut gegen den Anbieter geprueft:6 Kontakte weiterhin ohne eindeutige Mitgliederbindung,2 Abrufe weiterhin404. Vorher dokumentierte13 mehrdeutige Klassifikationsfaelle bleiben fachlich offen.|
| Eltern / Vertreter |518 kanonische Vertreter; automatische Identitaets-/Elternzuordnung eingeschaltet.1 bestaetigter Elternlink,27 alte ausstehende Kandidaten. Keine pauschale Rechtevergabe.|
| Igloohome |Verwaltung/Notfall-Unterbau vorhanden, aber0 persoenliche Boxen/0 Grants. Provider-/PIN-Ausgabe, Betriebs-/Widerrufsbestaetigung und Geraetefreigaben fehlen weiterhin. Keine physische Ausgabe ausgeloest.|

Die Spielkonflikte liegen am21.03.,11.04.,25.04.,02.05. und30.05.2027.
00:00 ist kein belegter sportlicher Termin; vor der endgueltigen Platzplanung
muessen die echten Anstosszeiten vom SFV bzw. der Spieladministration vorliegen.
Aktuelle Platzsperren werden nicht fuer eine gruene Statistik aufgehoben.

## Ablauf fuer die naechsten Testpersonen

Vor dem Versand muss das lokale persoenliche Konto aktiv sein und dem richtigen
Verein mit passenden Rechten angehoeren. Die Plattform-Vorschau weist
inaktive/API-/Plattformkonten, vorhandene widerspruechliche Identitaeten und
ungueltige Adressen weiterhin ab. Eine Einladung ist keine pauschale
Vereinsadmin-, Mitglieder- oder Elternfreigabe.

Nach verifiziertem Login werden eindeutige aktuelle Mitglieder und zulaessige
Elternrechte automatisch ueber die kanonischen Vertreterdaten abgeglichen.
Ausdrueckliche Sperren/Widerrufe und die Einwilligungsgrenzen fuer volljaehrige
Kinder bleiben wirksam. Unklare Vertreter-/E-Mail-Daten brauchen Fachpruefung.
Direkte Keycloak-Selbstregistrierung bleibt deaktiviert; App-Registrierung und
Keycloak-Passwortreset behalten den bestehenden Ablauf.

## Kopie und Release

Release `acdf5a4d0af64e809448e8b0e4230090` am10.12.2026 um19:13:09
Europe/Zurich erfolgreich aktiviert:285 native Erhaltungschecks, Wiederholung
0Writes, Schema199 unveraendert und keine Runtimeabweichung. Der frische
Quellvergleich auf der Kopie meldet0 Inserts/0 Updates/0 Konflikte/0 Missing-Review;
kein ausstehendes Delta im eingefrorenen freigegebenen Importumfang. Keine
Rueckkehr des beendeten normalen Live-Abgleichs.
[Sanitisierter Nachweis](evidence/prod-teststart-20261210.json).
Frische Kopie:17 Checks,362 Tabellen nach Ruecknahme unveraendert; exakte
Konfigurationskandidaten und der spaetere Chat-Schreibpfad geprueft. Beim
anschliessenden Commit auf der Kopie aendern sich nur Modulfreigabe und Audit;
360 andere Tabellen bleiben identisch. Alle vier Testkonten erhalten Chat.
Alle Kopien entfernt,0 Provider-/Mail-/Queueaktionen im Kopietest.

Produktive Nachkontrolle als echter App-Benutzer: vier Konten aktiv, Portal
und Chat erlaubt, Plattformmigration/Einladungen und allgemeine Versandsperre
freigegeben. Beide /up200, my/login302, my/signage200 und oeffentlicher App-
Bootstrap200 mit loginAllowed=true/maintenanceMode=false. Keycloak-SMTP wurde
mit geprueftem TLS authentifiziert (235), ohne Nachricht. Die vorhandene
Push-Registry mit vier Eintraegen und ihre getrennten aktivierten Pushschalter
bleiben erhalten; persoenliche Zustellung ist auf den Testgeraeten abzunehmen.

Der anonyme Bootstrap der Kundendomain meldet registrationActive=false und
membershipActive=false. Die jetzige Freigabe ist fuer den angeforderten
Plattform-Einladungsweg. Eine oeffentliche Selbst-/Vereinsregistrierung auf
my.svsissach.ch ist damit nicht als abgenommen oder freigegeben behauptet.
Allgemeines Mandanten-SMTP bleibt disabled; Keycloak nutzt seine vorhandene
eigene Realm-SMTP-Konfiguration. Kein pauschaler Freibrief fuer alle Nachrichten.

Native private Releaseakte: `/root/clubunio-releases/readiness-20261210`.
Rueckweg nur fuer die drei belegten Flags und die unveraenderte eigene
Chatrevision; keine ganze Datenbank oder spaetere Fachbearbeitung ersetzen.
Konfigurationsaustausch erhaelt UID/GID, Dateimodus und POSIX-ACLs.
Gesamttest vor Push und exakten neuen GitHub-Status pruefen.

## Nachtrag: Eltern-Loginrechte

Die oben genannten0 offenen Mitgliederfaelle messen Rechnungsempfaenger, nicht
Eltern-Loginrechte. Nach der persoenlichen Rueckmeldung wurden zwei bestaetigte
Vaterbeziehungen korrigiert; beide Kinder sind produktiv in App und Dossiers
sichtbar.343 weitere gesetzliche Vertretungsbeziehungen brauchen gesonderten
Loginabgleich. Keine pauschale Elternfreigabe durch Teststart oder Einladung.
[Ursache und aktueller Restbestand](CLUBUNIO-PARENT-LOGIN-PROD-20261210.md).
