# Zwei bestaetigte Organisationen im PROD-Bestand

Benutzerfreigabe02.12.2026 anhand der Excel-Pruefliste: ClubUnio-ID4452 ist
eine Firma;918 bezeichnet den Fussballverband. Zielidentitaet vorab geprueft:
4452 ist die bestaetigte Firma.918 ist **Mitgliedsnummer**, keine existierende
PROD-ClubUnio-ID; eindeutige Zuordnung zum Verband ist ClubUnio-ID3333.
Andere aehnlich benannte Verbandsdatensaetze nicht einbezogen.

Nur diese zwei Datensaetze auf PROD/Mandant12 korrigiert. Firmen-/Organisations-
bezeichnung aus den vorhandenen Namensbestandteilen ins Firmenfeld uebernommen,
Original-Vorname/Nachname erhalten. Rechnungsauswahl self, Vertretungs-ID null,
Rechnungsrevision erhoeht. Status, Mitgliederart, alle Adress-/Kontaktangaben,
Geburtsdaten, Loginrechte und sonstige Felder unveraendert; vor Transaktionsende
feldweise verifiziert. Normale Rechnungsoption self anschliessend vorhanden.
Keine Nachricht, Bexioaktion oder Zahlung. Kein App-/Serverbuild notwendig.

Persoenlicher Verwaltungskontext frisch autorisiert, Tenant und Zielzeilen
geprueft/gesperrt, Vorschau-HMAC gegen komplette Vorherzeilen gebunden. Jeweilige
Identitaet, Mitgliedsnummer und vorhandene Namen explizit geprueft. Veraltete
Vorschau oder bereits veraenderte Zuordnung bricht ab. Objektaudit mit vier
geaenderten Feldern. Vorherzeilen und Plan nur verschluesselt rootgeschuetzt
unter /root/clubunio-releases/confirmed-organisations-prod-20261202-1796219956447513336,
Entschluesselung und Hashvergleich vor Apply erfolgreich.

42 Mitglieder-Migrationsfaelle und0 Anmeldungs-Migrationsfaelle verbleiben.
Der aehnliche zweite Verbandsdatensatz ist nachweislich unveraendert. DEV/Stage
nicht anhand gleicher numerischer IDs veraendert. Excel bleibt die unveraenderte
Pruef-Momentaufnahme; keine etwaigen Korrekturen in der Datei ueberschrieben.
Evidenz: deploy/evidence/confirmed-organisations-20261202, ohne Kontaktdaten.

Rueckweg objektbezogen aus verschluesselten Vorherzeilen nach Pruefung der
aktuellen Revision, kein globaler Restore ueber spaetere manuelle Arbeit.
