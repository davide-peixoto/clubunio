# ClubUnio: Interessent bis Auftragsbestätigung

## Umfang und Mandantengrenze

Einrichtung ausschliesslich auf der Betreiber-Site `erp.clubunio.com`,
Gesellschaft **Clubunio**. Die rechtliche Absenderbezeichnung bleibt
**ClubUnio Teixeira Peixoto**, Davide Jose Teixeira Peixoto, Hofstettenweg 13,
4450 Sissach. Bestehende Leads, Notizen, Website-/Meta-Importe, Gesellschaft,
Buchhaltung, Rollen und die bisherigen Vorlagen bleiben erhalten.
Vereins-Sites, DEV/Stage, Kampagne und öffentliches Website-Preismodell werden
nicht umgestellt. Keine Mandantenbereitstellung, Rechnung oder Zahlung.

Die neuen Vorgänge verwenden eigene DocTypes, eine eigene Pipeline, ein
persönliches Workspace und eine begrenzte technische Rolle. Serverregeln
verhindern andere Gesellschaften und falsch verknüpfte Leads/Belege.
Zusatzfelder an Opportunity, Quotation und Sales Order werden nur für
ClubUnio-Vorgänge verwendet; andere Dokumente werden nicht geändert.

## Ablauf im ERP

Einstieg: **CRM → ClubUnio Vertrieb**. Unter „Vertriebsvorgang“ lässt sich
über das Ansichtsmenü **Kanban → ClubUnio Sales Pipeline** öffnen. Die
Spaltenüberschriften werden über die native Kanban-Erweiterung pro DocType
übersetzt; gespeicherte Statuswerte und andere Boards bleiben unverändert.

1. **Neue Anfrage.** Der bestehende Website-/Meta-Import legt den Lead an.
   Der private Vertriebsdienst ergänzt innerhalb etwa einer Minute genau
   einen Vertriebsvorgang, eine persönliche Aufgabe und einen E-Mail-Entwurf.
   Kontaktsperren und deaktivierte Leads werden ausgelassen.
2. **Kontakt geplant.** Entwurf öffnen, Empfänger und Inhalt prüfen. Der
   bestätigte Microsoft-Bookings-Link ist in der Einladung enthalten.
   Alternativ lassen sich persönliche Terminvorschläge eintragen.
   Erst **Freigeben und senden** löst den getrennten Versand aus.
3. **Demo vereinbart.** Gewählten Termin, Endzeit und tatsächlichen Teams-Link
   erfassen. Die Pipeline erzeugt einen privaten internen Kalendereintrag
   sowie Bestätigungs-/Erinnerungsentwürfe. Keine zusätzlichen Einladungen
   oder Erinnerungen werden ungeprüft gesendet.
4. **Demo durchgeführt.** Ergebnis und Bedürfnisse festhalten. Eine
   Nachbesprechungs-Mail steht als Entwurf bereit. Verkaufschance und
   Angebotsentwurf können aus dem Vorgang angelegt werden.
5. **Angebot vorbereiten.** Mitgliederstaffel auswählen; native Quotation mit
   Jahrespreis erstellen. Leistungsumfang, Extras, Vertragsbeginn, Preise,
   steuerliche Behandlung und verbindliche AGB-/Vertragsreferenz prüfen.
   Das Angebot selbst im ERP einreichen. Im Vertriebsvorgang die kommerzielle
   Prüfung bestätigen und die Vertragsreferenz erfassen.
6. **Angebot versendet.** Angebotsemail prüfen/freigeben; der private Dienst
   hängt das native Angebots-PDF im ClubUnio-Design an und protokolliert
   die SMTP-Annahme als Communication am Vorgang. Ein externer Versand kann
   durch Angabe des tatsächlichen Versandzeitpunkts dokumentiert werden.
7. **Nachfassen.** Erste Wiedervorlage nach drei Werktagen (Mo–Fr), zweite
   nach weiteren vier Werktagen ab dem ersten Nachfassen. Höchstens zwei
   automatische Nachfassentwürfe, beide mit persönlicher Versandfreigabe.
   Feiertage und Vereinsfristen bei Bedarf manuell berücksichtigen.
8. **Angenommen.** Annahmedatum und ausdrücklichen Annahmenachweis erfassen.
   Kunde aus dem Lead anlegen bzw. passenden Kunden verknüpfen. Aus dem
   angenommenen Angebot einen nativen Kundenauftragsentwurf erstellen.
9. **Gebucht/bestätigt.** Den passenden Kundenauftrag nach Prüfung selbst
   einreichen und den Vorgang auf „Won“ setzen. Erst dann ist die
   Auftragsbestätigung freigabefähig. Kein automatisches Rechnungserstellen,
   keine Zahlung und keine automatische Vereinsaktivierung.

Bei Absage oder Pause den Grund dokumentieren. Kontaktsperren stoppen den
Versand sofort; offene Entwürfe/Freigaben werden im nächsten Dienstlauf
abgebrochen. „Antwort vermerken“ stoppt das weitere automatische Nachfassen.
Bereits eingegangene, dem Lead/Vorgang zugeordnete ERP-Communications werden
ebenfalls erkannt. Ein Microsoft-Posteingang ist damit noch nicht verbunden.

## Bookings und Startdatum

Der vom Betreiber bereitgestellte Link steht in [bookings.json](bookings.json).
Persönliche Demo, 30 Minuten, Microsoft Teams. Öffentlich geprüft:
erste Termine am **04.01.2027 ab 17:00 Uhr**, 01.–03.01. nicht auswählbar.
Ein privater, beschäftigter Ganztagstermin sperrt den 01.01.; das Wochenende
war bereits geschlossen. Keine Teilnehmer und keine Erinnerung.

Bestehende Zeiten: Mo/Mi/Fr 17–20 Uhr, Di/Do 17–19 Uhr, Wochenende geschlossen.
Microsofts Kalenderabgleich bleibt für die tatsächliche Verfügbarkeit zuständig.
Die Buchungsbestätigung/Teams-Einladung kommt aus Microsoft. Termin und
Teams-Link werden vorerst persönlich im ERP erfasst. Keine Graph-Berechtigung,
kein Kalender-Token und keine behauptete automatische Bookings-Synchronisation.

Die persönliche Microsoft-Seite unterstützt nur vorgegebene Banner.
Einrichtung einer geteilten CI-Seite mit offiziellem U-Logo wurde vorbereitet,
Microsoft brach die Bereitstellung jedoch mit
`UpdateBookingService / System.NotImplementedException` ab. Keine fertig
gebrandete Seite oder neue funktionierende URL behaupten. Der bestehende
Link bleibt gültig; vollständige Seitenfarben/Logo bleiben offen.
Der bestehende öffentliche Beschreibungstext enthält den ClubUnio-Claim,
Firmenname, Website, Kontakt und Datenschutzlink sowie das Startdatum.
Speicherung und Anzeige auf der öffentlichen Seite wurden geprüft.

## Mailvorlagen und Corporate Design

Neun Anlässe jeweils Deutsch/Englisch: Einladung, Demo-Bestätigung,
Demo-Erinnerung, Nachbesprechung, Angebot, zweimal Nachfassen,
Auftragsbestätigung und Abschluss. Eigenes U mit Wortmarke, Blau `#164B8A`,
Akzent `#48A9E8`, helles `#F4F8FD`, rechtlicher Footer und Website.
Vorlagen als getrennte Sprachvarianten; fehlende Lead-Sprache fällt auf DE
zurück. Freitexte bleiben unverändert und werden bei Ausgabe HTML-escaped.
Bestehende ERPNext-Übersetzungen werden nicht überschrieben.

Technischer Absender über das bestehende Konto: **ClubUnio | Davide
<noreply@clubunio.com>**, Antwortadresse **info@clubunio.com**.
Die globale ERP-Mailstummschaltung und der pausierte ERP-Scheduler bleiben
erhalten. Nur der separate, private Dienst darf eine ausdrücklich durch
`info@clubunio.com` freigegebene Einzelmail über das vorhandene SMTP-Konto senden.
Keine vorhandene Native-Mailqueue wird aktiviert oder geleert.

## Interne Preise und Pilotplätze

| Bis Mitglieder | Monatlicher Vergleichspreis CHF | Jahresabo CHF |
|---|---:|---:|
| 50 | 29 | 348 |
| 150 | 49 | 588 |
| 500 | 99 | 1’188 |
| 1’000 | 149 | 1’788 |

Eigene interne Verkaufspreisliste, keine Veröffentlichung auf der Website.
Zusatzleistungen und externe Gebühren müssen im einzelnen Angebot geprüft
werden; keine erfundenen Zusatzpreise. Ein Signage-Bildschirm bezeichnet
ausschliesslich Software, keine Hardware.

Pilotanfragen werden als solche markiert. Der kostenlose Standard-Vereinsbuild
wird nicht automatisch zugesagt: Pilotplatz persönlich reservieren, maximal
zehn aktive Reservierungen; Jahresabo bleibt bezahlt. Zusagefrist und Annahme
spätestens 31.01.2027. Die Einrichtung erscheint separat als Nullposition,
ohne Zusatzentwicklungen oder externe Gebühren.

## Versandkontrolle, Sicherung und Rückweg

Eine Freigabe bindet Empfänger, Text, Betreff, Vorgangsstand und verknüpfte
Angebots-/Auftragsversion. Änderungen verlangen einen neuen Entwurf.
Vor SMTP wird ein unveränderlicher Versuch im privaten Host-Journal erfasst
und der native Status „Sending“ gespeichert. Keine Wiederholung bei
Timeout/Prozessabbruch oder nach bereits protokolliertem Versuch. „Review“
bedeutet: zuerst anhand der Nachrichtenkennung den tatsächlichen Versand
klären. SMTP-Annahme ist kein Nachweis für Eingang oder Lesen.

Die ERP-Sicherung enthält Daten, Vorlagen, Serverregeln und Dateien.
Das bestehende stündliche, verschlüsselte Website-/Meta-Archiv enthält
zusätzlich `owner-sales-runtime` und `owner-sales-state`; die bestehende
tägliche Offsite-Übertragung übernimmt das gesamte Archiv.
Website-/Meta-Schlüssel und Belege bleiben erhalten.

Vor Restore Vertriebs-Timer stoppen und Zustellung in den Vertriebseinstellungen
pausieren. Ein neueres Host-Journal niemals durch einen älteren Stand ersetzen.
Alte Freigaben und unklare Versandversuche anhand SMTP/Nachrichtenkennung
abgleichen, bevor die Zustellung wieder freigegeben wird. Server Scripts nur
auf der isolierten Betreiber-Bench aktivieren; keine fremde Site teilen.

Rollback: Vertriebs-Timer anhalten, Vorgänge/Journal/Belege und Schutzregeln
erhalten. Keine Live-Datenbank durch eine ältere Sicherung überschreiben.
Code-/Konfigurationsrücknahme nur über neuen versiegelten PROD-Gate-Plan.
Bestehende Website-/Meta-Importe weiterbetreiben. Keine pauschalen Rollen-
oder Vorlagenlöschungen.

## Prüf- und Releaseplan

Offline-Regeln und gemeinsame verschlüsselte Sicherung auf Linux prüfen.
Frische ERP-PROD-Kopie auf internem Netz: Einrichtung/Wiederholung,
Mandantengrenze, echte native Validierungen und API-Skripte, Freigabe,
geänderte Vorgänge, Demo, natives Angebots-PDF, zwei Nachfassvorgänge,
Antwort/Kontaktsperre, Kunde/Kundenauftrag und positive Bestätigung.
SMTP ausschliesslich durch aufzeichnenden Testadapter, nie realer Versand.
Vorhandene Lead-/Notiz-/Geschäftszeilen erhalten. Erst danach versiegeltes
ClubUnio-PROD-Gate `inspect`, `check`, `apply`, Live-Bestandsabnahme,
Entwurf-Wiederholung, Sicherungsprobe und Sichtprüfung. Vor jedem Push die
vollständige Offline-Regression des finalen Commits ausführen.
Zusätzlich: `node --test deploy/owner-sales/test_kanban.cjs` prüft DE/EN-
Beschriftungen und unveränderte Statuskennungen bei den Kanban-Aktionen.
