# SV Sissach: letzte zwei Bexio-Importfaelle auf PROD erledigt (11.12.2026)

Release `19ba57971f574b4cae28b85d732bf110` auf **clubunio_prod angewandt** und um
**2026-12-11T00:26:46+01:00** separat ueber die normale Anwendungskonfiguration als
**clubunio-prod** nachgelesen. Kein reiner Datenbank-Kopietest.

Die zwei Rechnungen 3297/3298 waren wegen geloeschter Bexio-Stammkontakte blockiert.
Beide Originalrechnungen sind weiterhin authentifiziert abrufbar. Jeweils Name
bzw. Firma, Strasse/Hausnummer und PLZ/Ort passen exakt zu genau einem bestehenden
Mitglied. Die originalen PDFs wurden vor und nach der Anwendung gelesen.

Die Freigabe ist signiert und ausschliesslich an Mandant, Verbindung, einzelne
Rechnung, unveraenderten Originalempfaenger, Ausstellungsdatum, Waehrung und
bestehende Mitgliedsidentitaet gebunden. Identitaetsabweichung, Fremdmandant,
mehrere Ziele oder Widerruf sperren die Aufloesung. Zahlstatusaenderungen bleiben
moeglich. Die fehlenden Stammkontakte bleiben als404 dokumentiert; keine
Kontaktnummer erfinden, keine Mitglieder duplizieren und keine Anbieterrechnung
veraendern. Primare Mitglieds-/Bexio-IDs bleiben erhalten.

**2 neue Rechnungen**, 1 eindeutige Kategorie, keine erfundene Saison.
Danach **alle 3362 zugeordneten Bexio-Rechnungen** gegen den frisch gelesenen
Anbieterbestand geprueft: **0 Zahlstatusabweichungen,0 ungeklaerte
Betraegdifferenzen,0 offene Rechnungs-Importfaelle**. Zustaende2945 mirrored /
417 preserved. Ein storniertes Original bleibt mit Originalbetrag und offenem
Saldo0 erhalten. Fehlende historische Perioden/Mischleistungen werden dadurch
nicht nachtraeglich zu belegbaren Einzelsaisons.

Frische PROD-Kopie: **19454 Fachchecks**, alle9744 vorhandenen Rechnungen
und9695 Positionen vollstaendig unveraendert;356 andere von362 Tabellen identisch.
Wiederholung erzeugt keine zusaetzliche Rechnung oder Fachdatenaenderung.
Release-Gate erneut vor Liveanwendung: **285 Erhaltungschecks**,
Delta-/Wiederholung0Writes, unveraendertes Schema199 und exakte Runtime.
Nur die beiden versiegelten Bexio-Klassen wurden mit Eigentum/Modus/ACL erhalten
ausgetauscht; die parallel separat freigegebenen U18-Vertreterrechte bleiben erhalten.

Separate Liveabnahme: **12 App-Benutzerchecks**, beide PDFs gueltig,
Gmail beide Kinder, Alban sein Kind, vier Testkonten aktiv, drei Igloo-Boxen.
1130 Aussentrainingsvorkommen bis30.06.2027 ohne zeitlich-raeumliche
Trainingsueberlappung;16 SFV-Spiele mit unbekannter Zeit belegen keinen Platz.
Beide PROD-Healthchecks200.

Zusammen mit der [vorherigen PROD-Nacharbeit](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md)
sind12 Elternbeziehungen korrigiert, ein falscher Login deaktiviert, acht
Rechnungen neu uebernommen und ein vorhandenes Original bestaetigt. Kein
normaler PHPMaker-Abgleich, keine Nachricht und keine externe Geschaeftsbuchung.

Noch benoetigt: eindeutige Elternangaben fuer drei Familien (sechs Vertreterzeilen
bei vier Kindern; bei einem Kind ist die Mutter bereits vorbereitet), physischer
Igloo-Schlosstest und tatsaechliche SFV-Anspielzeiten, sobald veroeffentlicht.
Historisch unbelegte Perioden/Mischkategorien bleiben transparent erhalten.

Privates Operatorpaket/Vorbilder:
`/root/clubunio-releases/bexio-orphan-history-20261210`.
Ruecknahme nur anhand eigener Auditbelege und unveraenderter Revisionen;
keine Gesamtdatenbank zuruecksetzen oder spaetere Fachbearbeitung ueberschreiben.
[Sanitisierter Live-Nachweis](evidence/prod-bexio-orphan-history-20261211.json).
