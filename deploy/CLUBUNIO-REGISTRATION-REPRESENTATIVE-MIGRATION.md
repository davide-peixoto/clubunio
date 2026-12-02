# Mitgliederanmeldungen: gesetzliche Vertretungen

Auftrag02.12.2026: offene Anmeldungen und neue Erfassung auf das kanonische
Vertretermodell umstellen. DEV zuerst, Stage/PROD nach erfolgreicher Abnahme.

Migration betrifft nur aktive, noch nicht angenommene oder abgelehnte Anmeldungen.
Historische Mutter-/Vaterwerte, Freitexte, AHV und Originaldokumente bleiben
unveraendert. Eindeutige benannte Elternkontakte werden als verschluesselte
Anmeldeangaben uebernommen, nicht als genehmigte Mitgliedsvertretungen.
login_enabled=false, login_email=null; keine Konten, Links oder Einwilligungen.
Die ausdrueckliche alte Rechnungsempfaengerauswahl wird nur bei gueltiger
kanonischer Entsprechung uebernommen. Keine erste Auswahl als Fallback.
Unvollstaendige/ungueltige Kontakte, U18 ohne Vertretung oder ungueltige
Rechnungsauswahl erhalten einen verschluesselten Reviewmarker; keine erfundenen
Daten und keine fachliche Annahme. Bereits kanonische Anmeldungen bleiben erhalten.

CLI: clubunio:migrate-registration-representatives TENANT ACTOR liefert zuerst
nur Aggregatzaehler und HMAC-Plan. --apply --plan-hash=HASH bindet alle Quellen,
Revisionen, Kataloge, Datum, Mandant und frisch berechtigten Office-/Adminactor.
Mandant und Anmeldungen gesperrt; neue Revision, PII-freier Objektaudit und
Idempotenz. Keine neue DDL. Sicherung vor Bestandsapply erforderlich.

Oeffentliches Formular/Backoffice erklaeren gesetzliche Vertretung und getrennte
Rechnungsauswahl; Portal zeigt kanonische Kontakte/Review und uebergibt die
Auswahl an den unveraenderten Annahmedienst. Reviewfaelle zeigen ihre alten
Angaben weiter, damit sie fachlich vervollstaendigt werden koennen. DE/EN.

Lokale Formen-/Vertreter-/Billingpruefung:112 Tests/644 Assertions gruen.
Native Vorabpruefung:16 Checks, vollstaendiger Rollback und kein Versand.
Auslieferung und Bestandszaehler werden nach tatsaechlichem Apply ergaenzt.


## Auslieferung und Bestand

02.12.2026: DEV14 konvertiert/0 Review; Stage1:24/1, Stage3:0/25;
PROD12:0/22. Formular und DE/EN-Hinweise auf allen drei Umgebungen installiert.
Reviewfaelle bleiben mit Originalangaben sichtbar und muessen fachlich ergaenzt
werden; keine automatische Annahme oder unterstellte Rechnungsauswahl.
Native17 Checks je Stage/PROD inklusive Schemaaufbau, Annahmeschutz, Revision,
Entzug, Idempotenz und Vollrollback; keine Versandversuche. Nachkontrolle ohne
weitere anwendbare Aenderungen. Mitglieder/Vertreter-Gesamtmigration,
Sicherungen und Rueckweg: [Promotionsnachweis](CLUBUNIO-PENDING-PROMOTION-20261202.md).


## Freigegebener Nachlauf: Eltern und Lieferanten (02.12.2026)

Status/Art Lieferant jetzt ebenfalls wie Firma, ohne Firmenfeld vorauszusetzen.
Vorhandene Mutter-/Vaterkontakte und bisheriges Rechnung an uebernehmen;
explizit freigegebener Fallback Vater vor Mutter. Neue Anmeldungsformulare aus
Legacy-Daten schreibfrei vorbelegt, gespeicherte kanonische Wahl erhalten.
PROD jetzt86 offene Mitgliederfaelle und1 Anmeldung. Aeltere97-/22-Zaehler
oben sind historische Staende. [Vertrag und Auslieferung](CLUBUNIO-PARENT-RECIPIENT-RULES-20261202.md).
