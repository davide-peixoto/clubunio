# PROD: fehlende Elternkontakte vervollständigt (11.12.2026)

Die frühere Rechnungsempfänger-Migration übernahm den ausgewählten Elternteil,
ergänzte aber nicht zuverlässig den zweiten gepflegten Elternkontakt. Die spätere
Elternprüfung übersprang bereits kanonisch zugeordnete Mitglieder. Die damalige
Aussage „keine offenen Mitglieder-Migrationsfälle“ bezog sich auf die bearbeitete
Freigabe-/Rechnungsempfängerwarteschlange, nicht auf die Vollständigkeit beider
Elternkontakte. Dieser zusätzliche Vollständigkeitsabgleich ist jetzt erfolgt.

## Tatsächlich in PROD angewandt

Alle 2454 SV-Sissach-Mitglieder geprüft; davon 996 aktuell. Bei 297
Mitgliedern 348 eindeutig fehlende Elternbeziehungen ergänzt: 126 Mütter und
222 Väter. 218 Beziehungen betreffen bekannte Minderjährige und sind gesetzliche
Vertretungen; 130 sind reine Elternkontakte bei Volljährigen oder unbekanntem
Alter. Historische, inaktive oder ausgetretene Bestände bleiben unverändert.
Bei den beiden gemeldeten Kindern sind Mutter und Vater im App-Dossier sichtbar.
Der bestehende Gmail-Zugang ist weiterhin für beide Kinder berechtigt.

Bestehende 2458 Mitgliederdatensätze der gesamten Datenbank, 519 kanonische Kontakte
und 519 Vertreterzuordnungen bytegenau erhalten. Rechnungsempfänger, Rechnungen,
Positionen, Konten, Benutzer-/Vereinsverknüpfungen und Migrationsledger unverändert.
Nur neue Kontakt-/Vertreterzeilen und ihre Auditbelege geschrieben. Alle 367
anderen Tabellen von insgesamt 370 unverändert; keine Tabellenmigration.
Keine automatischen Loginrechte, neuen Konten, Nachrichten oder Provideraufrufe.
Auch die effektiven bestehenden Elternrechte vor/nach der Ergänzung identisch.

## Prüfung und Freigabe

- Fachlauf auf frischer nativer PROD-Kopie: 6313 Prüfungen; Wiederholung ohne neue Schreibvorgänge.
- Autorisierungs-, Mandanten-, veralteter-Plan- und Erhaltungstests; 14 gezielte Tests mit 116 Assertions.
- PROD-Release-Gate: `138eff4754fd47cb81803ef76f3b0d73`; 293 native Erhaltungsprüfungen, Delta-Merge und Wiederholung ohne Änderungen. Exportquelle nur für den Testvertrag, kein Live-Delta und kein Neustart des beendeten Normalimports.
- Exakter Schema-/Runtime-Abgleich und versiegelter Wrapper; Schema unverändert `22dcaac19e599a43d7a24f2be62662a8c2a411cfaf99766ee86cf8f77e3dcc8d`.
- Anwendung als echter App-Benutzer `clubunio-prod` auf `clubunio_prod`: 6307 transaktionale Prüfungen vor Commit.
- Unabhängige schreibgeschützte Nachprüfung mit normalem App-Boot: 2794 Prüfungen am 2026-12-11T12:41:41+01:00; beide PROD-Health-Endpunkte HTTP 200.

Der erste Ausführungsversuch scheiterte vor dem PHP-Start an der Linux-Grenze
für eine einzelne Umgebungsvariable. Keine Datenänderung; die neue Klassendatei
wurde zurückgerollt. Der unveränderte zuvor freigegebene Importvertrag wurde nach
erneutem nativen Kopietest bytegleich wiederhergestellt. Die korrigierte, separat
versiegelte Version überträgt den gebundenen Plan über PHP-Standardeingabe.

## Bewusst offene Quelldaten

Zwölf Elternangaben ohne brauchbaren Namen bleiben zur manuellen Identifikation
offen. Sieben weitere Elternkontakte konnten ergänzt werden, enthalten jedoch
ein fehlerhaftes optionales E-Mail-/Telefonfeld: nur dieses Feld bleibt leer,
der unbearbeitete ursprüngliche Wert bleibt erhalten und ist zur Korrektur
protokolliert. Keine Person oder Kontaktangabe geraten. 289 historische
Elternangaben nicht aktiviert. Bestehende manuelle Änderungen, entfernte Rollen,
ausstehende oder gesperrte Zuordnungen werden nicht überschrieben.

Die personenbezogene Prüfliste liegt ausschließlich im geschützten
PROD-Nacharbeitsverzeichnis. [Anonymisierter Release-Beleg](evidence/prod-parent-contact-completion-20261211.json).

## Repository-Prüfung

Der erste vollständige isolierte Pre-Push-Lauf bestand mit 3015 Tests und
158009 Assertions. GitHub deckte danach einen zeitabhängigen bestehenden
Buchhaltungs-UI-Test auf: Die Fremdmandanten-Testrevision `9002` konnte auch im
Asset-Zeitstempel `?v=1796990022` vorkommen. Die Fixture verwendet jetzt eine
längere eindeutige numerische Revision; positive und negative Mandantenprüfung,
DTO-/Secret-Canaries und exakte Mandanten-Leseliste bleiben erhalten.
Mit isolierten synthetischen Asset-Dateien und genau diesem Zeitstempel ist der
alte Fehler reproduziert und die Korrektur erfolgreich geprüft. Keine produktive
Ansicht oder Daten geändert; vollständiger Pre-Push-Lauf für den korrigierten
Commit erneut erforderlich.
