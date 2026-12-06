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

Status: vorbereitet. Kopieabnahme, verbindliches PROD-Gate und Liveabnahme folgen.
Kein Versand, keine Keycloak-Rollenvergabe und kein neuer App-Build erforderlich.
