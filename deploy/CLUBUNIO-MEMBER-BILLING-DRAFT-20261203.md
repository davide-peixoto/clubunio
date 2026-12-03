# Rechnungsempfaenger nach Geburtsdatum-Korrektur, 03.12.2026

## Ursache und Korrektur

Die Bearbeiten-Maske aktualisierte das Geburtsdatum bereits reaktiv. Fuer die
Rechnungsempfaenger verwendete sie bei bestehenden Mitgliedern jedoch weiterhin
den gespeicherten Member-Datensatz. Nach Korrektur eines falschen minderjaehrigen
oder zukuenftigen Datums zu einem volljaehrigen Datum blieb deshalb `self` aus
der Auswahl ausgeschlossen. Das blockierte die erforderliche Empfaengerauswahl.

Die Optionen verwenden jetzt einen nicht gespeicherten Klon mit Geburtsdatum
und Firma aus dem aktuellen Formularentwurf. Identitaet, Mandant, bestaetigte
Vertretungen und deren Gueltigkeit bleiben aus den bestehenden Daten bezogen.
Ungueltige oder geleerte Datumswerte eroeffnen keinen Eigenempfaenger. Das echte
Eloquent-Modell und dessen optimistische Versionspruefung bleiben unveraendert.

Volljaehrige koennen nach der Datumskorrektur sofort `Mitglied selbst` auswaehlen.
Die bestehende Auswahl wird nicht automatisch geaendert. Minderjaehrige ohne
anwendbare Organisationsausnahme brauchen weiterhin eine gueltige gesetzliche
Vertretung. Die Backend-Transaktion validiert bereits das korrigierte Datum und
die explizite Nominierung zusammen; dort war keine Lockerung erforderlich.

Keine DDL, Datenreparatur, Rechteaenderung, neuen Providerjobs oder neuen
UI-Zeichenketten. DE/EN nutzen die vorhandenen Uebersetzungsschluessel. Keine
persoenlichen Daten aus der Browserabnahme in diesen Nachweis uebernommen.

## Pruefung und Release

- Fehler zuerst in realen Livewire-Feldtests DE/EN reproduziert:2 Fehler vor Fix.
- Nach Fix69 Formular-/Empfaengertests mit419 Assertions gruen. Darunter
  Wechsel minderjaehrig/volljaehrig,18. Geburtstag, fehlendes Datum, Firma,
  unveraenderte gespeicherte Vertretung und gemeinsames Speichern von korrigiertem
  Datum und Eigenempfaenger.3078 DE/EN-Schluessel geprueft.
- Native PostgreSQL-Abnahme je18 Pruefungen auf DEV, Stage und PROD mit echten
  Formularfeldern und MemberService. Ausschliesslich synthetische Daten,
  vollstaendiger Rollback, keine Provider-HTTP-Aufrufe.
- Zwei Quelldateien pro Ziel: MemberResource und nativer QA-Helfer. Gezielter
  Blockaustausch bewahrt native Abweichungen. Vorherhash, atomarer Austausch,
  Erhalt benannter POSIX-ACLs, App-Benutzer-Bootstrap und geschuetzter Runtime-
  Hashvergleich. Owner-Rueckweg bei Abnahmefehlern; keine ENV-/Konfigurationsaenderung.
- PROD ausschliesslich durch den verbindlichen Release-Gate. Code-only-Plan,
  keine DDL,184 unveraenderte Migrationen, gepruefter Schemahash
  `a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`.
  Frische PROD-Kopie vor Schemaabnahme und erneut vor Live-Deploy; Delta-Merge,
  Wiederholung und Erhaltung lokaler Fachdaten verpflichtend.
- Release-Gate erfolgreich aktiviert:257 Erhaltungspruefungen, Merge0 Inserts/
  Updates/Konflikte, Wiederholung0Writes, keine Runtime-Baselineabweichung.
  PROD-native18 Pruefungen gruen, oeffentliches HTTPS `/up` liefert200.
- Ursache im offenen Chrome-Entwurf reproduziert (volljaehriger Formularwert,
  Eigenempfaenger fehlt). Beim abschliessenden Windows-Check war der Dialog
  geschlossen; die reale Datumskorrektur ist weiterhin ungespeichert. Keine
  realen Mitgliedsdaten durch die Browserabnahme geaendert. Erneute Eingabe
  und explizite Auswahl durch den Benutzer erforderlich; erfolgreiche native
  Formular-/Speichertests sind kein behaupteter Speichervorgang dieses Dossiers.

Quellcommit: `bce1ec7248146936055fe4be734af4b1cc87735f`.
Release-ID: `68cdafde9d5748698df25cfdfdd56382`.
Privater Plan: `/root/clubunio-releases/member-billing-draft-20261203/plan.json`.
Private Nachweise: `/root/clubunio-svs-production/release-checks/68cdafde9d5748698df25cfdfdd56382/`.
PROD-Quellvorherbild: `/root/clubunio-releases/member-billing-draft-prod-1796307693935685554`.
Sanitisierter Beleg: [Release-Evidence](evidence/member-billing-draft-20261203.json).

## Rueckweg

Vorherbilder und exakte Quellhashes liegen in den jeweiligen root-privaten
`member-billing-draft-<ziel>-<zeit>`-Releaseordnern. Quellrollback mit Erhalt
von UID/GID/Mode und benannten ACLs; PROD nur durch erneut geprueften Release-
Wrapper. Keine Datenbankruecksicherung notwendig oder vorgesehen.
