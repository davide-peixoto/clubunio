# Bexio-Rechnungen nach einer erneuten Autorisierung

Am 23. Dezember 2026 auf DEV, Stage und PROD ausgerollt. Die
Rechnungszuordnung bleibt beim erneuten Verbinden derselben verifizierten
Bexio-Firma erhalten. ClubUnio verwendet dafür die von Bexio bestätigte
Firmen-ID. Die Autorisierung für Schreibvorgänge bleibt an die aktuelle
Verbindung gebunden.

Vor der Übernahme eines neuen Zugangs prüft ClubUnio die Firmen-ID und ruft
ein bekanntes Rechnungs-PDF ab. Wenn es noch keine Referenzrechnung gibt,
prüft ClubUnio die Rechnungsliste und ruft bei einem Treffer das erste PDF
ab. Fehlende Berechtigungen oder eine abweichende Firmen-ID halten die
Übernahme an. Geschäftsstelle und Administration erhalten eine Meldung
im Web mit einer Referenz für die Abklärung.

## Abgleich für SV Sissach

Die 2’881 gemeldeten und 45 danach erfassten Fälle wurden anhand des
historischen Bexio-Originals, des aktuellen Importbelegs und der eindeutigen
ClubUnio-Mitgliedszuordnung geprüft. **2’926 Zuordnungen** waren eindeutig.
Davon betreffen 2’894 importierte Bexio-Spiegel und 32 bestehende
ClubUnio-Rechnungen. **0 Fälle** aus diesem Abgleich brauchen eine manuelle
Prüfung. Der Abgleich änderte weder Buchungen noch Rechnungsbeträge. Er
änderte ausschliesslich Importzuordnungen und hinterlegte die verifizierte
Firmen-ID für den bestehenden SV-Sissach-Zugang.

## Abnahme

- DEV und Stage bestanden je elf Prüfungen gegen isolierte
  PostgreSQL-Datenbanken und simulierte Bexio-Antworten. Dazu gehörten der
  PDF-Abruf nach der Wiederverbindung, die Ablehnung einer fremden Firma,
  der Zugriffstest und die deutsch- und englischsprachige Meldung.
- Auf PROD lief die versiegelte Datenprobe auf einer frischen Kopie mit
  370 Erhaltungsprüfungen. Release `b1c34f99abcb4a329aaf047cf5ef9868`
  basiert auf `4ea51f328689384ebfe78894d7c8c315d1953264`.
- Der mobile Serverpfad für Rechnung 13429 lieferte HTTP 200 und ein gültiges
  Original-PDF. Vier weitere Originale wurden über die laufende
  Bexio-Verbindung abgerufen. Der Import-Timer verwendet dieselbe dauerhafte
  Rechnungszuordnung und läuft nach der Freigabe wieder.

Für Rücknahmen sind die privaten Release-Vorherstände und die aktuellen
Zeilenrevisionen massgeblich. Token, Firmenkennungen und Beleginhalte bleiben
im geschützten Betriebssystem.

## Nachkontrolle älterer Originale

Nach dem ersten Release wurden zusätzlich 94 ältere Rechnungen geprüft, die
im aktuellen Importlauf noch keinen bestätigten Eintrag hatten. Lesezugriffe
auf die Bexio-Originale bestätigten 91 Zuordnungen. Das versiegelte
PROD-Nachpaket `764cace262154cf4a22cdaadc0699a3c` stellte 46 Spiegel und
45 Verknüpfungen zu vorhandenen ClubUnio-Rechnungen wieder her. Die
frische PROD-Kopie bestand 370 Erhaltungsprüfungen. Alle 91 Zuordnungen
wurden anschliessend auf PROD erneut verifiziert.

Damit wurden insgesamt 3’017 Zuordnungen wiederhergestellt. Für drei
weitere historische Bexio-Originale liefert die aktuelle Kontaktprüfung
kein zuordenbares ClubUnio-Mitglied. Die drei Referenzen liegen im privaten
Prüfbericht und bleiben zur manuellen Abklärung offen.

## Abschluss der drei manuellen Kontaktprüfungen

Die Bexio-Originale und die aktuellen Bexio-Kontakte bestätigten in allen drei
Fällen denselben eindeutigen Namen und dieselbe Rechnungsadresse wie das
bereits verknüpfte ClubUnio-Dossier. Der Abgleich verwendete die Kombination aus
Name und Adresse auch bei gemeinsam genutzten E-Mail-Adressen.

Das PROD-Paket `7502afe18e854db8be15a4910808a4da` stellte die drei Rechnungsansichten wieder her.
Es hinterlegte protokollierte, signierte Kontaktzuordnungen für den Import. Die
Mitgliederdossiers, ihre primären Kontakt-IDs und die Buchungsdaten blieben
erhalten. Auf einer frisch wiederhergestellten PROD-Kopie bestanden 370
Erhaltungsprüfungen. Die Anwendung lieferte für alle drei Rechnungen ein
gültiges Original-PDF mit HTTP 200. Auch die erneute Zuordnung im Import
wurde für alle drei Kontakte über die produktive Auflösungslogik geprüft.

Damit sind alle 3’020 Rechnungszuordnungen aus diesem Abgleich erledigt.
