# Bestaetigte Elternvertretung und Teamplanung

06.12.2026: Betreiber hat die gezielte Freigabe einer bestaetigten Vaterzuordnung
auf PROD angefordert. Vorhandene Zuordnung war approved, aber Loginadresse,
Loginfreigabe, Ansicht/Teamplanung und wirksame Kontoverknuepfung fehlten.
Eine bestaetigte Vertretung ist nicht gleichbedeutend mit eingerichteten Loginrechten.

## Eng begrenzte Korrektur

VerifiedMinorParentRepair ist ein interner Operatorservice, kein oeffentlicher
Endpunkt und keine pauschale Freigabe aller Kontakte. Nur Geschaeftsstelle/Admin
mit bestehender unbeschraenkter Mitgliederpflege darf eine bestaetigte gesetzliche
Mutter-/Vatervertretung eines minderjaehrigen aktiven Mitglieds aktivieren.
Mutter-/Vateradresse, Konto und bereits verifizierter E-Mail-Nachweis muessen
uebereinstimmen. Kein neuer Identitaetsnachweis wird erfunden.

Bestandskontakt fuehrt hier eine andere Geschaeftsadresse als der bestaetigte
Vereinslogin. Sie darf fuer den Login nicht still ersetzt werden: Nur bei exakt
passendem gesetzlichem Elternnamen (Wortreihenfolge normalisiert) wird eine
gesonderte bestaetigte Loginvertretung mit Ansicht/Teamplanung eingerichtet.
Bestehender Kontakt und Rechnungsempfaenger bleiben unveraendert. Wiederholung
findet diese Vertretung wieder; Mehrdeutigkeit oder Widerruf stoppen weiterhin.

Bestehenden Vertreter ueber RepresentativeService speichern, Ansicht/Teamplanung
und Login aktivieren, persoenliches Portal ausdruecklich freigeben und regulaere
ParentAccessService-Synchronisierung verwenden. Sie erzeugt fuer Minderjaehrige
automatisch genau einen kanonischen Elternlink; es braucht keine zusaetzliche
Altersfreigabe. Andere Dokument-/Rechnungs-/Aenderungsrechte und Kontorolle bleiben
erhalten. Explizite Widerrufe, Mehrdeutigkeit, Fremdmandanten und Volljaehrigkeit
werden nicht uebergangen. Ab18 bleiben Mitglieds-/Geschaeftsstellenfreigabe und
die bestehenden Einzelrechte verbindlich. Keine globale Aufhebung von Sperren.

Die persoenliche Portalfreigabe ist fuer diese konkrete Zuordnung beauftragt;
die allgemeine Login-Synchronisierung hebt weiterhin keine Portalsperren auf.
Keine automatische Ausweitung auf weitere bestehende Vertretungen.

## Pruefung und Auslieferung

Vier neue Offline-Regressionen pruefen begrenzte Rechte, unveraenderte Wiederholung,
fehlenden E-Mail-Nachweis, Volljaehrigkeit und unveraenderten Geschaeftskontakt. Gesamtlauf vor jedem Push ueber
den isolierten Pre-Push-Hook, anschliessend GitHub-Status pruefen.

Ownerhelper prueft zuerst auf vollstaendig frisch restaurierter privater PROD-
Kopie: wirksame Ansicht/Teamplanung, eindeutiger Link, Mannschaft, unveraenderte
anderen Rechte, Rolle, Eigenverknuepfungen, Nachweis und ausbleibende Doppel-Audits.
Die kanonische Native-Schemaabbildung clubora->clubunio ist im Payload versiegelt.
PROD nur durch inspect/apply des verpflichtenden Importvertrags-Gates, ohne DDL.
Quelldatei neu und mit eingeschraenkter ACL; ENV/Cache/Dependencies bleiben gleich.
Numerische Zielkennungen nur im privaten Payload, keine Personendaten im Beleg.

Status: PROD aktiviert, Quellcommit12cec417. Frische eigene PROD-Kopie:
zweimal16 erfolgreiche Pruefungen, erster Durchlauf mit Aenderung nur auf der
Kopie, Wiederholung ohne weitere Aenderung. Temporaere Datenbankrolle und Kopie
anschliessend entfernt; Produktionsrollen und pg_hba unveraendert.

Gate45f53d81123c42c7a2613986d79576e9, Abnahme
apply-15c431f5266844d291190d8d6996ad45/proof.json (root-privat):
273 Erhaltungspruefungen, Wiederholung0Writes und keine Live-Importwrites.
Schema192 unveraendert; erwarteter Schemahash
2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1.
Geplante Datenkorrektur durch versiegelten Ownerhelper transaktional ausgefuehrt.

Liveabnahme zweimal16 Checks: Freigabe angewendet, erneuter Durchlauf ohne
Aenderung und mit Rollback. Ansicht/Teamplanung und die Mannschaft wirksam;
Kontakt, Rechnungsempfaenger, andere Rechte, Kontorolle, Eigenverknuepfungen und
verifizierter Nachweis erhalten. Quellhash exakt geprueft, HTTPS /up200.
Die App muss ihre Mitglieder-/Teamplanungsansicht neu laden; Geraeteabnahme
durch den Benutzer bleibt getrennt von der nativen Berechtigungspruefung.

Gezielte Auswahl:5 Tests/23 Assertions erfolgreich. Die Gesamtsuite des ersten
Zwischenstands118c62ff bestand mit2525 Tests/150056 Assertions;1296 bestehende
native Opt-in-Faelle waren wie vorgeschrieben offline deaktiviert. Der finale
Push wird nochmals auf seinem exakten Commit vollstaendig isoliert geprueft.
Kein Versand, keine Keycloak-Rollenvergabe und kein neuer App-Build erforderlich.

## DEV-/Stage-Nachzug am06.12.2026

Auf Betreiberauftrag die technische Korrektur auch auf DEV und Stage installiert.
Die fuenf beteiligten Berechtigungsdienste waren bereits bytegleich auf allen
drei Instanzen; es fehlte nur VerifiedMinorParentRepair. Exakt die schon auf
PROD gepruefte Datei aus60783fc8 (kanonische Native-Schemaabbildung) nachgezogen.
Kein pauschaler Runtime-Austausch und keine Uebernahme privater Konfiguration.

| Umgebung | Dienst-SHA256 | Native Pruefungen | Datenaktion dieses Nachzugs |
| --- | --- | --- | --- |
| DEV | 07accd7c168903ed289cc6ae32dffdb123db6b32961c3b5a5c69237bec01970a | 20 bestanden, HTTPS200 | keine |
| Stage | 07accd7c168903ed289cc6ae32dffdb123db6b32961c3b5a5c69237bec01970a | 20 bestanden, HTTPS200 | keine |
| PROD | 07accd7c168903ed289cc6ae32dffdb123db6b32961c3b5a5c69237bec01970a | 20 lesend bestanden, HTTPS200 | keine weitere |

Pruefung als jeweiliger App-Benutzer: PSR-4-Laden, exakte Datei/fuenf Abhaengigkeiten,
Operatorvertrag, richtige Datenbank, acht native Tabellenschnittstellen und
bestehende Eltern-/Vertreterkonfiguration. Nachrichtenversand bleibt gesperrt.
ENV, Konfigurationscache und composer.lock vor/nach Installation identisch.
Keine echten oder synthetischen Mitgliederfreigaben, Provideraufrufe oder DDL.
Die persoenliche PROD-Freigabe wird nicht zwischen Umgebungen kopiert.

Installer nimmt nur DEV/Stage an, ersetzt keine abweichende vorhandene Datei,
prueft vorab Abhaengigkeiten und nimmt seine neue Datei bei Fehlern zurueck.
Rechte bleiben auf App-Lesen beschraenkt. Private Installationsbelege liegen
auf DEV unter /tmp/clubunio-minor-parent-sync-20261206/installed-dev-*/complete.json
und auf dem VPS unter /root/clubunio-releases/minor-parent-sync-20261206/.
PROD wurde bei diesem Nachzug ausschliesslich lesend geprueft, nicht neu deployt.

Bei kuenftigen Nachzuegen den technischen Stand je Umgebung ausdruecklich
ausweisen; umgebungsgebundene Fachfreigaben bleiben getrennt. Der verpflichtende
PROD-Gate gilt unveraendert fuer jede weitere PROD-Aenderung.
