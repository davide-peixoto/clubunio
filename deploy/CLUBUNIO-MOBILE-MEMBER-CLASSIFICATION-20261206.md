# Mitgliederliste: Status und Mitgliedertyp (06.12.2026)

Die persoenliche Mitgliederliste liefert Status und Typ samt Bezeichnung direkt
mit dem vorhandenen Seitenabruf. Eager Loading begrenzt dies auf je eine
Lookupabfrage pro Katalog und Seite; keine Detailabfrage pro Mitglied.
Lookuprelationen sind an denselben Mandanten gebunden. Die bestehende Auswahl
sichtbarer Mitglieder bleibt unveraendert, fremde Lookupdaten werden verworfen.

Vollstaendige Dossiers liefern dieselben Werte. Im bestehenden Bearbeitungsdialog
stehen Status und Mitgliedertyp ausschliesslich Admin/Geschaeftsstelle zur Wahl.
Die API prueft die Rolle frisch im jeweiligen Mandanten sowie members.view und
members.update. Trainer, technische Leiter, Eltern, Spieler und reine
Profilberechtigungen erhalten keine Bearbeitungsfreigabe fuer diese Felder.
Mannschafts-Kontaktansichten und archivierte Mitglieder bleiben eingeschraenkt.

Vertrag: Status/status_id und MitgliederArt/type_id werden getrennt von den
Kontaktfeldern gefuehrt. EditableFields erlaubt sie nur fuer die genannten
Rollen. contact-options liefert MemberStatuses/MemberTypes mit aktiven sowie
jeweils aktuell zugeordneten inaktiven Werten. Der bestehende MemberService
validiert Katalogzugehoerigkeit/Version und protokolliert die Aenderung; bestehende
Eintritts-/Austrittsregeln gelten weiter. Andere Rollen koennen diese Felder
auch nicht ueber einen Kontakt-Aenderungsantrag setzen.

Appbeschriftungen verwenden vorhandene lokale Sprachschluessel in allen fuenf
Katalogen (zentral freigegeben DE/EN). Katalogbezeichnungen sind bestehende
Mandanten-Freitexte mit dokumentiertem Originalnamen-Fallback; keine automatische
Uebersetzung oder Aenderung dieser Daten. Dropdowns expandieren innerhalb der
verfuegbaren Breite. Nach Rueckkehr aus dem Dossier wird die Liste aktualisiert.

## Pruefung und Auslieferung

Neue Offline-Regression prueft Rollengrenze trotz vorhandener Modulberechtigung,
API-only-Ausschluss, mandantenfremde Katalogdaten und gebuendelte Listenabfragen.
Flutter prueft Metadaten ohne Zusatzabrufe, Berechtigungssteuerung des Dialogs
und den versionsgebundenen Status-Payload. Bestehende Dossier-/Listenregression
bleibt erhalten. Vor Push gelten die vollstaendigen isolierten Backendtests sowie
die volle Flutter-Suite, Analyse und Sprachpruefung.

Quellcodeaenderung ohne Datenbankmigration. Noch kein Backenddeployment,
kein nativer Build oder Store-/Versionskatalogwechsel in diesem Auftrag.
Aktivierung auf einer Instanz benoetigt Backenddelta und neuen App-Build;
PROD-Release ausschliesslich ueber den verbindlichen PROD-Release-Gate.

## Backend auf Stage / PROD (07.12.2026)

Zusammen mit der Teamreihenfolge als gezieltes Paket ausgerollt; je21 native
Kopie-/17 lesende Liveprüfungen und HTTPS200. Keine DDL/Datenmigration, PROD
über das verbindliche Gate mit273 Erhaltungschecks. Nativer App-Build separat.
[Releasebeleg](CLUBUNIO-TEAM-ORDER-20261207.md).
