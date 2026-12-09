# Restabnahme: U18, Lizenz, Beitraege und Kontodatenschutz

Technische Laufkennung `remaining-qa-20261204`. Freigabe: alle ohne
Benutzereingriff moeglichen Resttests erledigen, ausschliesslich synthetische
Daten und kein echter Versand oder Zahlungsauftrag. Ausfuehrung auf Stage;
DEV und PROD weder deployt noch in Daten/Konfiguration veraendert.

## Fachliche Ergebnisse auf Stage

`tools/admission-native-qa.php`: **35 Checks bestanden**, reale PostgreSQL-
Services mit DB-Runtime-Rolle `clubunio_stage_app`, vollstaendiger Rollback:

- U18-Anmeldung ohne gesetzliche Vertretung abgewiesen.
- Zuweisung, absolviertes Probetraining und echtes zugeordnetes Trainerfeedback.
- Sportliche TL-Zusage erzeugt noch kein Mitglied, TL darf nicht final annehmen.
- Fehlendes Einverstaendnis, eigene Einwilligung des Minderjaehrigen und eine
  unbekannte Vertreterauswahl blockieren die Aufnahme.
- Mit gueltiger gesetzlicher Vertretung finale Aufnahme erfolgreich;
  kanonische Vertretung und genau eine Mannschaftszuordnung uebernommen.
- Kein automatischer Rechnungsentwurf durch die Aufnahme.
- Beitrag ohne Lizenzbestaetigung blockiert, Lizenzbestaetigung ohne Referenz
  abgewiesen; ausschliesslich synthetische Referenz, keine SFV-Meldung.
- Expliziter Beitragsentscheid erforderlich. Saisonbezogene Kooperation
  ergibt null Beitrag, aber keine dauerhafte Gratis-Mitgliedschaft.
- CHF300.00 Jahresbeitrag mit50Prozent ergibt exakt CHF150.00. Genau ein
  Entwurf auch nach identischer Wiederholung, kein Bexio-/E-Mail-Versand.
- Bestehende Rechnung wird bei geaenderter Policy nicht still neu berechnet.
  Manipulierte Betraege oder entferntes Beitragskennzeichen umgehen den
  Freigabenachweis nicht. Lizenzstatus wird vor Finanzfreigabe erneut geprueft.
- Doppelte Aufnahme abgewiesen; kein doppeltes Mitglied.

`tools/account-privacy-native-qa.php`: **26 Checks bestanden**, gleiche native
Runtime und vollstaendiger Rollback:

- Unter13 ohne explizite Elternfreigabe gesperrt, Freigabe und Widerruf wirksam.
- Veraltete Revision, unberechtigte Kontaktperson und Selbstfreigabe des Kindes
  abgewiesen; unbekanntes Alter bleibt gesperrt.
- Gesetzliche Vertretung, Dokumentberechtigung, Gueltigkeitszeitraum und
  aktiver Elternlogin werden bei bestehender Freigabe frisch geprueft.
- Wiederholter Kontoloeschantrag erzeugt genau einen eigenen Supportfall.
- Antragsteller darf ihn nicht selbst schliessen, Office aus fremdem Verein
  wird abgewiesen. Berechtigte Geschaeftsstelle kann ihn auf geschlossen setzen.
- Dabei bleiben Konto, Mitgliedschaft und Verknuepfungen unveraendert.
  Schliessen des Supportfalls ist keine Kontoloeschung oder Vereinsaustritt.
- Auch eine Wiederholung prueft die aktive Identitaet erneut.

Diese Checks sind native Service-/Controllerabnahmen, keine behaupteten
HTTP-Login-, Browser- oder Geraetetests. Bei der Support-Komponentenpruefung
wird der bereits verifizierte mobile Actor im kontrollierten Testrequest
gesetzt; sie ersetzt keine Token-/MFA-Abnahme.

## Schutz vor Seiteneffekten

Je Lauf neuer zufaelliger synthetischer Mandant, ausschliesslich
`example.invalid`-Adressen. Keine echten Konten aktiviert oder Rollen erweitert.
Keine bestehenden Daten zurueckgesetzt oder neu importiert. Mail, Notifications
und Queue gefakt, fremde HTTP-Aufrufe verboten; Aufnahmevorlagen im Testmandanten
vor dem ersten Ereignis deaktiviert. SQL-Schreibvorgaenge bleiben innerhalb
einer aeusseren Transaktion; anschliessend alle Transaktionsebenen zurueckgerollt.
Zusaetzliche lesende Nachkontrolle: **persistent_fixture_rows0** in beiden Laeufen.
PostgreSQL-Sequenzen duerfen durch Rollbacktests Luecken erhalten; sie werden
nicht zurueckgesetzt und sind kein Indiz fuer verbliebene Fachdatensaetze.

Die fuenf bisherigen Stage-QA-Konten sind weiterhin deaktiviert: Portalflags0,
temporare Subjects0, Vertreterflag0, Fremdvereinszuordnung0, Plattformadmins0.
Versandbereite Aufnahmeereignisse, Push-Outbox/-Kommandos, Testmails,
Benachrichtigungen und Kampagnenempfaenger jeweils0. `/up` liefert200.
SSH direkt von Windows, nur abgeschlossene One-shot-Verbindungen.

## Lokale Regressionen und Mehrsprachigkeit

- Erweiterte Fachsuite:215 Tests/2258 Assertions bestanden.
- Neue Formular-Renderpruefungen:2 Tests/38 Assertions bestanden (DE/EN).
- Zusaetzliche Endwiederholung der geaenderten Policy-/Markupfaelle:
  43 Tests/256 Assertions bestanden. Diese Zahlen nicht zu den anderen
  Suites addieren, da ihre Faelle teilweise ueberlappen.
- U18-Freigabe wird nach Entzug der gesetzlichen Eigenschaft, Widerruf,
  kuenftigem Beginn oder Ablauf der gewaehlten Vertretung erneut blockiert.
- Deaktivierung bzw. API-only eines Elternkontos entzieht bestehende
  Chatfreigabe sofort; auch ein altes geladenes Actorobjekt hilft nicht.
- Native datetime-local-Eingaben, Pflichtfelder, Schweizer Zeitzone,
  Versionsfelder und HTML-Escaping in beiden Sprachen geprueft.
- Oeffentliche Datenschutzseiten enthalten Sprachkennzeichnung und mobilen
  Viewport.3079 DE/EN-Schluessel bestanden, keine neuen sichtbaren Texte.
- Stage liefert Datenschutzinformationen DE/EN und die bestehenden Portal-/
  Workflow-CSS-Dateien jeweils HTTP200 mit passendem Content-Type.

## Noch erforderliche Sicht-/Geraeteabnahme

**Keine neue visuelle Mobilabnahme als bestanden ausweisen.** Windows verweigert
der Browsersteuerung den Zugriff mit `GetCursorPos failed: Zugriff verweigert
(0x80070005)`, sowohl beim Inventar als auch beim Chrome-Verbindungsversuch.
Keine alternative Fernsteuerung oder Schutzumgehung eingesetzt.

Technische Formularpruefungen und responsive CSS-Regeln ersetzen keine
Pixel-/Touchpruefung. Fortsetzung nach Entsperren des Desktops: DE/EN,
390/430px und Desktop, lange Bezeichnungen, native Datumseingabe, Menue,
Dialoge und Scrollverhalten mit isolierten Testdaten pruefen. Die fruehere
Desktop-Browserabnahme bleibt ein eigener Nachweis.

Echte iOS-/Android-App-Abnahme mit Testgeraeten und deren Anmeldung bleibt
gemeinsam; keine Neuinstallation, Store-Veroeffentlichung, echten Pushs oder
Kontoloeschungen in diesem Paket.

## Migration und Auslieferung

Keine neue Geschaeftsfunktion oder Schemaaenderung notwendig; bei den
ausgefuehrten Fachfaellen kein Produktfehler nachgewiesen. Daher keine App-
Runtime-Promotion und kein PROD-Release. Geaendert wurden Tests, native
Rollbackwerkzeuge und Doku. Native Werkzeuge privat unter
`/root/clubunio-releases/remaining-qa-20261204/`, nicht als Webendpoint.
Keine Credentials, Testinhalte oder Laufzeitdateien im Repository.
[Sanitisierter Testnachweis](evidence/remaining-qa-20261204.json).

English summary: Stage native checks passed U18 admission, licensing gates,
season-specific contribution approval/draft idempotency, parental consent and
office handling of deletion requests. All synthetic writes rolled back, no
outbound delivery. DEV/PROD unchanged. Mobile browser visual acceptance remains
blocked by Windows desktop access; physical app device acceptance is separate.
