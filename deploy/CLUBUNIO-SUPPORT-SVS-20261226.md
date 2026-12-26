# SV Sissach · Supportkette und zentrale Wiki-Redaktion

**Folgestand** · [Aktive Fallzuweisung, zwei Wartungsaufgaben und Wiki-Freigabe](CLUBUNIO-SUPPORT-FREIGABE-20261226.md).
Die nachfolgenden Angaben zum offenen Bearbeitungskonto und zur Entwurfsphase
beschreiben den früheren Teststand.

26.12.2026 · [Umsetzungsplan](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) · [Vorgängerstand](CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md)

| Instanz | Aktiver Verein | Fall im Plattform-Support | Wiki |
| --- | --- | --- | --- |
| DEV | SV Sissach, ID 4 | [ISS-2026-00001](https://dev.clubunio.ch/platform/support?ticket=84cd9815-1548-4d0b-a300-6024d50061bf) | [Redaktion](https://dev.clubunio.ch/platform/support?tab=knowledge) |
| Stage | SV Sissach, ID 3 | [ISS-2026-00002](https://stage.clubunio.com/platform/support?ticket=0cda6b8a-82a5-4f8e-8636-908ee1590dcd) | [Redaktion](https://stage.clubunio.com/platform/support?tab=knowledge) |

## Abnahme des Supportwegs

Der [SVS-Test](owner-support-pilot/svs-chain/README.md) nutzt pro Instanz den
aktiven Vereinsmandanten, je einen eigenen Kunden im gemeinsamen Betreiber-ERP
und synthetische Identitäten. Der native ClubUnio-Controller wurde auf den
Anwendungsservern aufgerufen. Der Test umfasste die ERPNext-Schnittstelle,
den Antwortimport und die Sicht der Geschäftsstelle. Es gab keine persönliche
Browseranmeldung. PROD und die separaten Vereins-ERP blieben unberührt.

Je Umgebung wurde ein Vereinsticket mit interner Notiz angelegt und eine
Zusammenfassung eskaliert. Die interne Notiz blieb im Verein. Zwei getrennte
Testkonten haben den Entwurf und die Freigabe im ERP übernommen. Genau eine
Antwort wurde pro Fall importiert. Beide Fälle sind geschlossen. Die Testkonten
sind deaktiviert und ihre temporären Fallrechte entzogen. Die Betreiberkunden
und gekennzeichneten Testvorgänge bleiben als Nachweis erhalten.

Die Dashboards auf [DEV](https://dev.clubunio.ch/platform/support?tab=dashboard)
und [Stage](https://stage.clubunio.com/platform/support?tab=dashboard) zeigen
CU-P3, geschlossen und Reaktionsziel erreicht. Der Samstag hatte keine
Dienstzeit. Die null Dienstminuten messen keine Bearbeitungsdauer. Für die
fachliche Abnahme der Fristüberschreitung braucht es weitere Fälle in der
Dienstzeit. Die Synchronisation verarbeitet auch den nativen ERP-Status
`On Hold` und stellt ihn wie `Hold` als pausiert dar.

Die vorgeschlagene Bearbeitung bleibt vorgemerkt. Persönliche Fallzuweisung,
Stellvertretung und dauerhafte Antwortfreigabe bleiben offen. Ein Testkonto
darf dafür nicht reaktiviert werden.

## Wiki bedienen

Unter Plattform → Support → Wissen im Abschnitt Frappe Wiki zuerst Deutsch
oder Englisch auswählen, dann Supporthandbuch oder Vereinsvorlage öffnen und
«Entwurf bearbeiten» wählen. Titel und Text werden mit einer Versionsprüfung
gespeichert. Bei Konflikten die eigene Fassung aus der Fehleransicht kopieren
und mit der aktuellen Fassung abgleichen. Die beiden Sprachvarianten sind
unabhängig. Weder die lokale Hilfe noch der Assistent übernehmen Texte automatisch.

Die [Redaktion](owner-support-pilot/editor/README.md) umfasst die vier
vorhandenen Entwürfe je Wiki. Für den Test haben die bereits zugeordneten
Keycloak-Plattformadministratoren getrennte Redaktionsidentitäten erhalten
(DEV eine, Stage zwei). Der Zugriff setzt die Plattform-MFA voraus. Geprüft
wurden die Berechtigungen, native Textänderungen samt Revision im Rollback,
identische Speicherung per HTTPS, Schutz vor doppelten Anfragen und sechs
abgelehnte veraltete Versionen über den Laravel-Client. Keine Entwürfe wurden
veröffentlicht. Ein persönlicher Browserdurchlauf mit MFA steht aus.

## Betrieb und Rückweg

- [Datenbankzugänge der Worker](owner-support-pilot/queue-fix/README.md) sind
  auf die einzelnen Dienstadressen begrenzt. Beide Warteschlangen haben je
  zwei echte Aufträge ausgeführt. Die automatische Planung von 89 ungeprüften
  Frappe-Jobtypen bleibt pausiert. Die beiden ClubUnio-Timer sind aktiv.
- Nach einem Pi-Neustart zuerst den internen Wiki-Stack und die Lesedienste
  wie im Vorgängerbericht starten, danach die Editordienste gemäss
  Redaktionsanleitung. Statt der ursprünglichen Prüfung `verify-readers`
  vom Projektstamm `py -3.12 -B deploy/owner-support-pilot/editor/manage.py dev verify`
  und analog für Stage verwenden.
- [Anwendung](owner-support-pilot/editor-release.py) je Umgebung mit
  `check`, `apply`, `verify` gegen den Commit `b542603a` geprüft. Für eine
  erneute Kontrolle nur `py -3.12 -B deploy/owner-support-pilot/editor-release.py dev verify`
  bzw. `stage verify` auf dem ausgelieferten Stand ausführen.
- Bei Problemen die betroffenen Schreibdienste stoppen. Im privaten
  Releaseordner `owner-support-access-20261226/app-<Umgebung>/before-*`
  das Manifest dieses Schritts mit neun Dateien prüfen. Nur bei unverändertem
  Folgestand sieben Vorgänger wiederherstellen und zwei neue Dateien entfernen.
  Kundenzuordnung, Antworten und Revisionshistorie erhalten. Die Rückwege
  für die Datenbankrechte und Editordienste sind separat dokumentiert.
