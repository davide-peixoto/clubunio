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
