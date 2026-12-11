# PROD: Kindersicht nach Vertreter-Migration (10.12.2026)

Aktueller Folgeabgleich10.12.: weitere Eltern-/Bexio-Korrekturen auf PROD angewandt,
3360 Bindungen ohne ungeklaerte Status-/Betraegdifferenz live bestaetigt;
2 fehlende Bexio-Kontakte und konkrete Familienangaben bleiben offen.
[Neuer aktueller PROD-Nachweis](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).
Die folgenden bisherigen Zaehler beschreiben die jeweils fruehere Abnahme.

Aktualisierung spaeter am10.12.:323 weitere Elternbeziehungen und drei Igloo-Boxen
auf PROD angewandt und live nachgelesen;20 Elternbeziehungen und Hardwaretest
bleiben offen. Die folgenden Zahlen sind der historische Stand vor diesem Paket.
[Neuer PROD-Nachweis](CLUBUNIO-PROD-IGLOO-PARENTS-20261210.md).

## Ursache und Einordnung

Der Betreiber meldet nach dem Teststart, dass sein bestehendes persoenliches
Gmail-Konto die beiden Kinder nicht sieht. Der gesetzliche Vertreterdienst ist
auf PROD aktiviert; die beiden bestaetigten gesetzlichen Vaterbeziehungen sind
vorhanden. Die Kontakt-/Rechnungsempfaengermigration hat jedoch `login_enabled`,
`right_view` und `right_schedule` jeweilsfalse und die Loginadresse leer gelassen.
Die zwei alten Elternlinks stehen deshalb weiterhin aufpending. Der echte,
verifizierte E-Mail-Nachweis des Kontos ist vorhanden und aktuell; ein weiteres
Keycloak-Konto oder ein neu erfundener Identitaetsnachweis ist nicht erforderlich.

Die zuvor genannten **0 offenen Mitglieder-Migrationsfaelle** stammen aus der
Rechnungsempfaengerliste (`MigrationReviewList`); sie sind kein Nachweis fuer
vollstaendig eingerichtete Eltern-Loginrechte. Diese Bereiche muessen getrennt
bewertet werden. Die allgemeine Teststartfreigabe ersetzt keine persoenlichen
Vertretungsrechte.

## Gezielte Korrektur und Grenzen

Nur die beiden vorhandenen bestaetigten gesetzlichen Vaterbeziehungen ueber
`VerifiedMinorParentRepair` und `RepresentativeService` korrigieren. Konto,
verifizierte E-Mail, kanonische Beziehung, Mutter-/Vateradresse und Minderjaehrig-
keit muessen uebereinstimmen; exakte Ausgangsrevisionen verhindern das
Ueberschreiben zwischenzeitlicher Fachbearbeitung. Kein neuer Kontakt oder
neues Benutzerkonto, keine automatische allgemeine Elternfreigabe.

Die Korrektur setzt Loginadresse sowie Login/Ansicht/Termine und synchronisiert
die beiden kanonischen Kontoverknuepfungen. Trainerrolle, eigene Mitglieds-
verknuepfung, E-Mail-Nachweis, Mitglieder-/Rechnungsempfaengerdaten sowie
Dokument-, Rechnungs- und Aenderungsrechte bleiben erhalten. Wiederholung
aendert keine Daten und erzeugt keine weiteren Auditzeilen. Keine Nachricht,
Provideraktion oder PHPMaker-Synchronisation.

## Kopieabnahme

Frische vollstaendige PROD-Kopie mit362 Tabellen und echter nativer Anwendung:
23 Checks bestanden. Ausgangszustand0 sichtbare Kinder reproduziert; danach
beide Kinder fuer Ansicht und Termine, in der App-Mitgliederliste und in der
Teamprojektion sichtbar. Beide Kinderdossiers lassen sich durch die native
App-Datenprojektion lesen. Rechnungsrechte bleiben unveraendert eingeschraenkt.
Das ist keine persoenliche MFA-/Geraeteanmeldung durch den Agenten.

Nur Kontoverknuepfungen, kanonische Kontakte, Vertreter und Audit aendern sich;
358 andere Tabellen sind vollstaendig identisch. Eigene Rolle/Mitgliedschaft,
Nachweis, Eigenlink und vollstaendige Kind-Mitgliedsdatensaetze unveraendert.
Kopie entfernt, keine Produktions-DB-Rollen oder HBA-Regeln erweitert.

## Produktiver Stand

Release `616597a69a7e4e9d9442682266da9ae8` um19:35:01 Europe/Zurich
erfolgreich angewandt.285 native Erhaltungschecks, Delta-Merge auf der Kopie
0 Inserts/0 Updates/0 Konflikte/0 Missing-Review und Wiederholung0Writes.
Schema199/hash2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf
unveraendert, keine Runtimeabweichung und kein Live-Import.

Zwoelf anschliessende lesende Checks als tatsaechlicher PROD-App-Benutzer:
beide Kinder in Mitglieder-/Teamprojektion sowie beide Dossiers lesbar;
Ansicht/Termine und eindeutige kanonische Links bestaetigt. Rolle und
Rechnungsempfaenger unveraendert, /up200. ENV, Konfigurationscache und alle
geprueften nativen Dienstdateien bytegleich. Kein neues App-Paket erforderlich;
die laufende App muss ihre Daten neu laden.
[Sanitisierter Nachweis](evidence/prod-parent-login-20261210.json).
Der verpflichtende Gesamtlauf und anschliessende GitHub-Status werden fuer
den genauen Dokumentationscommit separat kontrolliert.

## Weiterer Bestand

Die gesonderte lesende Pruefung vor dieser Korrektur findet345 bestaetigte
gesetzliche Vertretungsbeziehungen aktiver minderjaehriger Mitglieder mit
ausgeschaltetem Login/Ansicht/Terminen (134 Vater-,211 Mutterbeziehungen).
Das sind Beziehungsdatensaetze, keine345 Benutzer und keine345 nachgewiesenen
eindeutigen Loginidentitaeten. Eine weitere Vatervertretung ist bereits aktiv.

Nach der produktiven Korrektur verbleiben343 solcher Beziehungen,25 alte
ausstehende Elternlinks und3 bestaetigte kanonische Elternlinks. Diese Zahlen
wurden auf PROD erneut gelesen; sie werden nicht als erledigt ausgewiesen.

Die beiden konkret vom Betreiber bestaetigten Beziehungen sind ein eng
beauftragter Teil dieses Bestands. Andere Loginrechte, bewusste Sperren,
abweichende Adressen, geteilte Postfaecher und Einwilligungen duerfen nicht durch
eine pauschale Massenfreigabe ersetzt werden. Fuer jede spaeter benannte
Testperson Konto-/Vereinsaktivierung und persoenliche Vertreterrechte zusammen
pruefen; Keycloak-Einladung allein behebt die importiertenfalse-Flags nicht.
Diese Eltern-Loginmigration bleibt als eigene Pendenz sichtbar und darf nicht
mit der erledigten Rechnungsempfaengermigration zusammengezaehlt werden.

Private Vorbilder, personenbezogene Zielkennungen und Operatorpaket:
`/root/clubunio-releases/gmail-parent-20261210`. Rueckweg nur fuer die eigenen
unveraenderten Revisionen und Loginlinks anhand der Auditbelege; kein
Datenbankrestore und kein Ueberschreiben spaeterer Fachbearbeitung.
