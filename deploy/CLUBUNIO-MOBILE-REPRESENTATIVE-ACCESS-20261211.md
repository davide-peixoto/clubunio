# Gesetzliche Vertretungen in der App

Die App verwendet auf freigegebenen Mandanten die kanonischen Vertretungen.
Das vollständige Mitgliederdossier projiziert genehmigte, aktuell gültige
Kontaktdaten, ohne Login-Adressen, Grantwerte oder interne IDs auszugeben.
Kontaktlisten aus eingeschränkten Teamdossiers bleiben eingeschränkt. Die
Geschäftsstelle pflegt Vertretungen weiterhin über den bestehenden,
revisionsgeschützten Verwaltungsendpunkt. Die alten Elternfelder sind im
kanonischen Mitgliederdossier keine editierbaren Felder mehr.

Die Aufnahme zeigt die Vertretungen aus dem autorisierten Anmeldedossier und
die mandantenspezifischen Beziehungsbezeichnungen. Probetrainings mit
eingeschränkter Trainersicht erhalten weiterhin nur die Basisprojektion.
Vereine ohne Freigabe verwenden ihren bisherigen Formularvertrag.

## Zugriff

- Der persönliche Einstieg in die mobile App akzeptiert eine wirksame
  Einzelberechtigung. Die Berechtigung wird aus dem bestätigten, aktuellen
  Konto-/Vertretungslink berechnet. Die Web-Portal-Einstiegsregel bleibt getrennt.
- Mitgliederansicht, Teamplanung, Dokumente, Rechnungen und Änderungen prüfen
  weiterhin ihre jeweiligen Rechte. Der Einstieg allein gewährt keines davon.
  Bestehende Rollen-, Modul-, Mandanten-, Dokumentensignatur- und Chatprüfungen
  bleiben Teil der jeweiligen Backend-Autorisierung.
- Das Profil zeigt die tatsächlich wirksamen Rechte. Über die Vertreteransicht
  lassen sich Rechnungen auch mit einem einzelnen Rechnungsrecht öffnen, sofern
  das zugehörige App-Modul freigegeben ist. Die Rechnungsabfrage prüft beides
  erneut. Die Auswahl eines Rechnungsempfängers bleibt eine eigene Handlung.
- Die U18-Automatik für bestätigte gesetzliche Vertretungen und die ausdrückliche
  Zustimmung ab 18 verwenden dieselbe bestehende Policy. Ablauf, Sperre und
  Widerruf werden frisch ausgewertet. Die vorhandene Datenmigration wird nicht
  erneut ausgeführt.

## Abnahme und Auslieferung

Keine Schemaänderung. Backend und App gemeinsam auf DEV/Stage mit einem
synthetischen U18-Konto, Terminrecht ohne Dossierrecht, Rechnungsrecht ohne
Dossierrecht, über 18 ohne/mit Freigabe, Widerruf sowie deaktiviertem Modul
prüfen. Neue und bestehende Anmeldungen sowie die Geschäftsstellensicht
überprüfen. Die physische Geräteabnahme und ein neuer nativer App-Build sind
separate Schritte. Für PROD gilt der bestehende Release-Gate.
