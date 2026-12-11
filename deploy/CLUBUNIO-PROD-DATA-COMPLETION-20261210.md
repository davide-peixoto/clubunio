# SV Sissach: weitere Datenkorrekturen auf PROD (10.12.2026)

Nachtrag 11.12.2026: Auch die zwei letzten Bexio-Rechnungen sind inzwischen auf PROD
zugeordnet, beide PDFs live geprueft; alle 3362 Belege ohne Status-/Betraegdifferenz
und ohne offenen Importfall. Die geloeschten Stammkontakte wurden nicht erfunden.
[Abschliessender Live-Nachweis](CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md).

## Ausgefuehrt und live nachgelesen

Release `11e7079106a24bf492dd8d8a3f6cd66d` auf **clubunio_prod angewandt**. Eigenstaendige
Read-only-Abnahme als **clubunio-prod** um **2026-12-10T23:10:51+01:00**.
Dies ist eine tatsaechlich ausgefuehrte Daten-/Codepromotion, keine reine Kopie.

| Umfang | Kopie | PROD angewandt | Separat live bestaetigt |
| --- | --- | --- | --- |
| Weitere Eltern-Loginbeziehungen |12 aktiviert,1 falscher Login deaktiviert|ja|ja|
| Bexio-Kontaktbindungen |6 bestaetigt|ja|ja|
| Bexio-Rechnungen |6 neu,1 vorhandene Originalbindung erhalten|ja|ja|
| Kategorien/Saisons |7 Kategorien,2 Saisons|ja|ja|
| SFV-Platzhalter |16 Spiele ohne bestaetigte Zeit belegen keinen Platz|ja|ja|

## Eltern, persoenliche Kontakte und historische Rechnungsadressen

Bei11 Beziehungen stimmen persoenliche E-Mail, normalisierte Telefonnummer,
Haushaltsadresse, Elternrolle und Geschwisterdaten eindeutig ueberein. Abgekuerzte
oder unterschiedlich geschriebene Namen waren der bisherige Ausschlussgrund.
Nur die versiegelten initialen Importrevisionen wurden freigegeben; kein
allgemeiner unscharfer Namensabgleich und kein Ueberschreiben manueller Sperren.

Eine weitere Mutterzuordnung hatte einen zusaetzlichen persoenlichen Kontakt
mit vertippter Domain. Die richtige bestehende Kontaktadresse wird durch den
Geschwisterdatensatz mit identischem Namen, Telefon und Haushalt bestaetigt.
Den richtigen Datensatz fuer Login/Ansicht/Termine freigeben; den faelschlich
aktivierten Login der Tippfehleradresse samt Ansichts-/Terminrecht deaktivieren.
Keine Originaladresse oder finanzielle Empfaengeridentitaet ueberschreiben.
Vorhandene Mail-Verifikation auf der falschen Adresse haette die Anwendung
vor jeder Aenderung gestoppt; es gab dort keinen verifizierten Nachweis.

Die vorher als20 offen gezaehlten abgeschalteten Vertreterzeilen waren keine
20 offenen Benutzerkonten. Zwei historische Rechnungskontakte sind bereits
durch korrekte persoenliche Vertreterdatensaetze abgedeckt, darunter Alban.
Sein eigener Kindzugriff ist tatsaechlich bestaetigt. Nach der Nacharbeit
bleiben **6 Beziehungen bei4 Kindern** mit fehlenden/widerspruechlichen Angaben;
bei einem Kind ist der Mutterzugang bereits vorbereitet. Fuer **3 Familien**
fehlt die eindeutige Zuordnung eines Eltern-Logins. Dazu konkrete Angaben beim
Betreiber angefragt; keine Mailbox zwei unterschiedlichen Personen zugeschrieben.

Rechnungsempfaenger je betroffenen Mitglied vorher/nachher identisch; Dokument-,
Rechnungs- und Aenderungsrechte erhalten. Kein neues Konto, keine neue Rolle,
keine Einladung. Bexio-Kontaktsynchronisation nur innerhalb dieses einmaligen
CLI-Laufs waehrend der Loginmetadatenpflege unterdrueckt und danach restauriert.
Der verifizierte persoenliche E-Mail-Nachweis bleibt Voraussetzung fuer Zugriff.

## Bexio: echte Quellenpruefung und dauerhafte Identitaetsbindung

Frischer authentifizierter GET-Abruf aller **3'362 Bexio-Rechnungen** vom
2026-12-10T22:52:51+01:00; keine fehlenden Quellbelege und keine
ungueltigen Status-/Saldo-Summen.3353 bestehende Bindungen zunaechst vollstaendig
mit lokalen Zahlungs-/Workflow-/Positionsstatus und Betraegen verglichen.
Eine scheinbare Betraegdifferenz ist eine stornierte Rechnung: Originalposition
CHF360 bleibt inaktiv aufbewahrt, der bestaetigte Restbetrag ist null. Keine
Forderung neu erzeugen und das Original nicht aufnull umschreiben.

Bei sechs Rechnungen existieren die Personen/Firmen bereits. Eindeutige Kombination
aus Namen/Firma, Postort, Adresse und persoenlichem Telefon/E-Mail bzw. benanntem
Ansprechpartner bestaetigt die richtige bestehende Identitaet. Vorhandene primaere
Bexio-Kontakte bei zusaetzlicher Quellkontakt-ID separat beim Anbieter geprueft.
Keine neuen Scheinmitglieder und keine Umnummerierung vorhandener Mitglieder.

`BexioContactBindings` akzeptiert ausschliesslich explizite, signierte
Operatorbelege aus dem bestehenden Auditjournal. Sie binden Mandant, Verbindung,
Kontakt-ID/-Nummer, Zielmitglied sowie exakte Fingerprints beider Identitaeten.
Eine geaenderte Identitaet, unpassende Signatur, fremde Verbindung, widersprechende
numerische Bindung oder mehrere Ziele stoppt die Zuordnung. Signierte spaetere
Widerrufe sind moeglich. Normale numerische und bestehende Merge-Pruefungen
bleiben erhalten; neue Bindungen geben keine Benutzerrechte.

Fuenf bisher nicht importierbare Rechnungen plus eine inzwischen neue Rechnung
ueber den vorhandenen nativen Spiegelungsdienst angelegt. Die sechste Altbindung
verweist auf ein vorhandenes lokales Original; eindeutige Mitglieds-/Quell-ID und
exakte lokale Summe bestaetigt, als **preserved/provider_owned=false** erhalten.
Nur Status/Workflow und fehlende Klassifikation aktualisieren; keine duplizierte
Rechnung und kein Austausch ihrer Originalbetraege. Insgesamt7 Kategorien und
2 Saisons ueber den vorhandenen Klassifikationsdienst ergaenzt.

Nach Anwendung **3360 zugeordnete Rechnungen** nochmals mit dem frischen Anbieter-
bestand verglichen: **0 Zahlstatusabweichungen,0 ungeklaerte Betraegdifferenzen**.
Native Zustaende:2943 mirrored,417 preserved,2 attention. Die zwei verbleibenden
Kontakte liefern auch mit show_archived weiterhin404. Deren Rechnungen existieren
beim Anbieter, aber ein bestaetigter Quellkontakt fehlt; keine Kontaktidentitaet
erfinden oder Bexio-Dokumente extern bearbeiten, um den Zaehler aufnull zu bringen.

Die12 angebundenen Belege aus den13 historischen Klassifikationsfaellen anhand
aktuell gelesener Bexio-Positionen erneut geprueft. Fehlende Jahre, echte Mehr-
perioden, Mischleistungen und ein leerer Testbeleg bleiben als solche erhalten;
der13. Beleg ist ein bereits archiviertes lokales Original. Keine sachlich falsche
Einzelsaison setzen. Diese historischen Informationsluecken sind keine offenen
Zahlstatus- oder Betragfehler. [Einzelbelege](CLUBUNIO-INVOICE-PENDING-20261209.md).

## Trainings- und Platzplanung

Aktueller direkter SFV-Abruf bestaetigt bei16 Fruehlingsspielen weiterhin
Datum mit00:00, ohne veroeffentlichte konkrete Anspielzeit. Diese Datumsplatzhalter
werden in der gemeinsamen Web-/App-Platzprojektion nicht mehr als physische
Reservierung behandelt. Termine, Teams, Quell-ID, Feld und Aktivstatus bleiben
unveraendert; kein Spiel abgesagt und keine Anspielzeit erfunden.

Separater Live-Abgleich bis30.06.2027: **1130 Aussentrainingsvorkommen,0 zeitlich-
raeumliche Trainingsueberlappungspaare**. Die16 unbekannten Spielzeiten erzeugen
keine Platzbelegung mehr und damit keine daraus abgeleiteten Scheinkonflikte.
Manuelle Mitternachtstermine bleiben reservierbar. Hallentermine wie beauftragt
erhalten. Historische Plaene, Teilflaechen und Trainingseinheiten nicht neu importiert.

## Pruefung und Betriebsgrenzen

Gezielte Offline-Regressionen fuer Bexio-Bindungen/Import und Platzprojektion
bestanden. Frische PROD-Kopie: **19478 Checks**,362 Tabellen,354 andere Tabellen
identisch. Alle9738 vorhandenen Rechnungsbetraege und9689 Positionsbetraege
erhalten; nur das konkret bestaetigte Original darf seine Status-/Klassifikations-
felder aktualisieren. Wiederholte Spiegelung erzeugt keine weitere Rechnung und
aendert keine lokalen Rechnungs-/Positionsdaten.

Gate-inspect, erneute apply-Kopie,285 native Erhaltungschecks, Delta-Merge und
Wiederholung0Writes bestanden. Schema199/hash2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf
und History-Runtime unveraendert. Die drei exakt geprueften nativen Dateien
erhalten Dateieigentuemer, Modi und benannte POSIX-ACLs; anschliessend FPM neu laden.
**30 separate Livechecks** als echter App-Benutzer bestanden; beide PROD-/up200.
Vier Testkonten aktiv; Gmail hat weiterhin beide Kinder, Alban sein Kind, Igloo3Boxen.

Keine Nachrichten, Provider-Schreiboperation, Kontoaktivierung oder neue Jobs.
Der normale PHPMaker-Abgleich bleibt beendet. Nur Export-only fuer das weiterhin
verbindliche Release-Gate; kein allgemeiner Live-Delta-Import.

Private Vorbilder, Quellbelege und Operatorpaket:
`/root/clubunio-releases/prod-data-completion-20261210`.
Rueckweg nur anhand eigener Auditbelege und unveraenderter Revisionen; keine
vollstaendige Datenbank zuruecksetzen oder spaetere Fachbearbeitung ueberschreiben.
Offen bleiben die benoetigten Familienangaben, zwei fehlende Bexio-Quellkontakte,
historisch nicht belegbare Perioden/Mischkategorien sowie der physische Igloo-Test.
[Sanitisierter PROD-Nachweis](evidence/prod-data-completion-20261210.json).
