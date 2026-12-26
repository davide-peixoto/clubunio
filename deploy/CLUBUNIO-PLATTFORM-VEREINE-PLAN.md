# ClubUnio · Umsetzungsplan für Plattform und Vereine

26.12.2026 · [Produktroadmap](CLUBUNIO-PRODUKTROADMAP.md) · [Arbeits- und Migrationsplan](CLUBUNIO-ROADMAP.md) · [Einrichtung und Prüfergebnisse auf DEV und Stage](CLUBUNIO-SUPPORT-KB-PILOT.md)

**Erstes Ziel** ist ein durchgängiger Supportfall. Die Geschäftsstelle meldet ein Problem an ClubUnio. Der Plattform-Support bearbeitet es im Betreiber-ERP, gibt eine Antwort für diesen Verein frei und verlinkt eine geprüfte Anleitung. Beim nächsten Auftreten findet die Geschäftsstelle die Lösung direkt in der Hilfe. Dieser Weg soll auch für Vereine ohne eigenes ERP funktionieren.

**Vereinswissen am 26.12.2026** · [Release auf DEV, Stage und PROD](CLUBUNIO-KNOWLEDGE-SVS-20261226.md).
Die Geschäftsstelle und Vereinsadministration von SV Sissach können drei
Anleitungen in DE/EN über die Hilfe und den Assistenten abrufen. Die
Plattformredaktion kann weitere Kategorien und Artikel anlegen.

**Vierter Pilotschritt am 26.12.2026** · [Zuweisung und Wiki-Veröffentlichung](CLUBUNIO-SUPPORT-FREIGABE-20261226.md).
Neue SVS-Eskalationen werden auf der Plattform zugewiesen. Für die erste
reguläre Vereinsveröffentlichung eine aktuelle Sprachfassung einreichen und
durch eine zweite Person prüfen lassen. Auf DEV fehlt dafür noch ein zweites Konto.

**Dritter Pilotschritt am 26.12.2026** · [SV Sissach und zentrale Redaktion](CLUBUNIO-SUPPORT-SVS-20261226.md).
Nach der [Einrichtung der Fallrechte und Reaktionsziele](CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md)
sind die aktiven SV-Sissach-Instanzen mit getrennten Kunden verbunden.
Die Redaktion kann interne Wiki-Entwürfe bearbeiten. Persönliche Fallrechte,
Stellvertretung und die Freigabe von Vereinsartikeln bleiben weitere Schritte.

## Reihenfolge und Verantwortung

| Priorität und Bezug | Plattformmandant | Vereine | Entscheid vor dem nächsten Schritt |
| --- | --- | --- | --- |
| Jetzt · SUP-01/02 und KB-01/02 · Module 25, 26 | Betrieb und Redaktion beginnen parallel mit ERPNext Support und der zentralen Knowledge Base auf DEV und Stage. | Geschäftsstelle und Vereinsadmin testen mit synthetischen Fällen. | Umgebung, Rechte, Wiederholung und Rückweg je Instanz belegen. |
| Danach · SUP-03/04 und KB-03/04 · Module 17, 25 | Supportleitung prüft Antwortzeiten, Auswertungen und Veröffentlichung. Redaktion überführt freigegebene Inhalte in die Hilfe. | Web- und App-Hilfe mit zwei Vereinen prüfen. Interne Anleitungen bleiben geschützt. | Freigabe für den jeweiligen Kanal einzeln entscheiden. KI kommt nach der Berechtigungsprüfung. |
| Nächster Ausbau · LC-01 bis LC-03 · Module 22, 25 | Entwicklung erprobt Low-Code und No-Code zuerst intern. | Vereinsadmins erhalten geprüfte Vorlagen und eingeschränkte Gestaltungsmöglichkeiten. | Pilot im Verein erst nach Rechteprüfung und Versionswechsel mit Rückweg. |
| Optional · SHOP-01 bis SHOP-03 · Module 19, 21, 24 | Betrieb prüft Frappe Webshop, ERP, Kasse und Zahlweg. | SV Sissach als erster Stage-Pilot vorgesehen. Weitere Vereine entscheiden einzeln. | Kasse, Bestand, Belege, Rückgabe und Zahlungsstatus müssen übereinstimmen. |
| Später · SHOP-04 · Modul 24 | Produktleitung bewertet einen eigenen ClubUnio-Shop. | Vereinsshops bleiben unabhängig. | Über Angebot, wiederkehrende Abrechnung und Modulfreischaltung gesondert entscheiden. |

Die Paketnummern gliedern bestehende Roadmap-Module. Der aktuelle Einrichtungsauftrag umfasst Support und Knowledge Base auf DEV und Stage. Produktivbetrieb, neue Liveanbieter, SaaS, Store-Publikationen und kostenpflichtige Pakete bleiben gesonderte Entscheidungen.

## ERPNext Support

**SUP-01 · Bestehende Anbindung prüfen.** Unter [Plattform → ERPNext](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md) bleibt der Verein ein explizit verknüpfter Kunde. Das lokale Mitgliederticket gehört dem Verein. Nur die bewusst eskalierte Zusammenfassung und spätere freigegebene Beiträge erreichen das Betreiber-Issue. Interne Notizen bleiben lokal, Anhänge liegen geschützt in ClubUnio. Website-Anfragen gehen weiterhin ins CRM. Frappe Helpdesk bleibt zurückgestellt.

DEV und Stage nutzen gemäss [Pi-Anbindung](CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md) dieselbe Betreiber-Site. Vor Änderungen Ziel, App-Versionen, Rollen, Timer und getrennte Namensräume prüfen. Gemeinsam sichtbare ERP-Konfiguration nur einmal anlegen. Fallbezogene Regeln auf den jeweiligen Namensraum begrenzen. Keine Vereinsbuchhaltungszugänge nutzen. Je Umgebung einen synthetischen Kunden und Fall mit identischen lokalen Nummern prüfen. Nach Wiederholung muss je Umgebung genau eine Zuordnung bestehen.

**SUP-02 · Bearbeitung einrichten.** Die Supportleitung definiert Zuständigkeit und Stellvertretung. Zunächst manuelle Zuordnung mit Sicht auf unzugewiesene Fälle. Danach Regeln nach Kategorie und Dringlichkeit mit Auffangliste testen. DE/EN-Vorlagen für Eingang, Rückfrage, Zwischenstand und Lösung vorbereiten. Ein Entwurf, ein ERP-Kommentar und eine Antwort ohne Sichtfreigabe bleiben intern. Genau eine freigegebene Antwort ergibt genau eine Benachrichtigung im richtigen Verein. Das Schliessen der Eskalation lässt das ursprüngliche Mitgliederticket unverändert.

Kategorien für die Erstkonfiguration sind Allgemein, Anmeldung und Benutzerverwaltung, Mitglieder, Mannschaften und Spielbetrieb, Finanzen und Buchhaltung, Mobile App, Website und CMS, Schnittstellen, technische Störung, Datenschutz und Sicherheit, Erweiterungswunsch, Einführung und Migration sowie Vertrag und Abrechnung. Sensible Meldungen an einen begrenzten Personenkreis weiterleiten.

**SUP-03 · Reaktionszeiten messen.** Folgende interne Ziele gelten als Vorschlag für den Test. Die Supportleitung legt Dienstzeiten in Europe/Zurich, Feiertage und Vertretungen vor der Aktivierung fest. Es gibt noch keine vertragliche Zusage.

| Priorität | Beispiel | Ziel für die erste fachliche Antwort innerhalb der Dienstzeiten |
| --- | --- | --- |
| CU-P1 · Kritisch | Plattform nicht erreichbar | 2 Stunden |
| CU-P2 · Hoch | Zentraler Ablauf blockiert | 4 Stunden |
| CU-P3 · Normal | Einzelner Funktionsfehler | 1 Arbeitstag |
| CU-P4 · Niedrig | Verbesserungsvorschlag | 3 Arbeitstage |

Ab Eskalation bis zur ersten für den Verein verfügbaren fachlichen Antwort messen. Übertragungszeit zum ERP separat ausweisen. Prüfen, ob ERPNext die eigene Dokumentart `ClubUnio Support Reply` korrekt zählt. Interne Kommentare und Empfangsbestätigungen dürfen die Uhr nicht stoppen. Falls nötig, den Freigabezeitpunkt in einer eigenen Auswertung berücksichtigen. Dienstschluss, Feiertag, Rückfrage, Wiedereröffnung und verzögerte Synchronisation durchspielen. Keine globale SLA-Regel auf bestehende Fälle anwenden.

**SUP-04 · Dashboard abnehmen.** Offene, kritische, überfällige und unzugewiesene Fälle sowie ausstehende Kundenantworten getrennt anzeigen. Antwort- und Lösungszeiten, Aufwand pro Verein, häufige Module und offene Wünsche auswerten. `Hold` und `Replied` vor der Zusammenfassung in ClubUnio unterscheiden. Arbeitsaufwand aus erfassten Zeiten berechnen. Unbekannter Aufwand bleibt offen. Mit einer bekannten Fallliste je Umgebung nachzählen und den Zugriff für Vereinsrollen verweigern.

## Knowledge Base und Hilfe

**KB-01 · Zentrale Redaktion vorbereiten.** [Frappe Wiki](https://docs.frappe.io/wiki/introduction/what-is-frappe-wiki) ist der erste Kandidat für die redaktionelle Ablage. Version, Betrieb auf dem Pi, Ressourcen, Installation, Sicherung und Wiederherstellung separat prüfen. Vor dem ersten internen Inhalt Gastzugriff entfernen und Rollen unter [Space Access](https://docs.frappe.io/wiki/introduction/roles-and-permissions) mit einem Fremdkonto testen. Bis zur Abnahme bleiben die heutigen Kataloge und die vorhandenen ClubUnio-Artikel führend. `docs.clubunio.com` ist ein möglicher späterer Veröffentlichungsort.

| Bereich | Beispiele | Leserechte |
| --- | --- | --- |
| Öffentliche Hilfe | Erste Schritte, Anmeldung, FAQ, Release Notes | Gäste nach ausdrücklicher Veröffentlichung |
| Produkthandbuch | Web, App, Module, bekannte Fehler und Lösungen | Angemeldete Kunden mit passender Modulfreigabe |
| Vereinshandbuch | Lokale Abläufe, Reglemente, eigene Anleitungen | Mitglieder des jeweiligen Vereins nach Rolle |
| Fachanleitungen | Konfiguration, Rechte, Rechnungen, ERP, Integrationen | Vereinsadministration oder jeweilige Fachrolle |
| Internes Handbuch | Onboarding, Support, Vertrieb, Verträge, Schulung | Zuständige Plattformteams |
| Technik und Betrieb | Architektur, API, Deployment, Überwachung, Sicherung, Wiederanlauf | Eingeschränkte Betriebsrollen. Technische Originale und Releasebelege bleiben in Git. |

**KB-02 · Redaktion und Freigabe erproben.** Mit der Anleitung zur Eskalation für die Geschäftsstelle (`club_escalation`) und der internen Antwortanleitung (`owner_issue_reply`) in DE/EN beginnen. Stabile Artikel-ID, Sprache, Version, Kanal, Modul, Zielgruppe, Vereinsbezug, Quelle, verantwortliche Redaktion und Prüftermin festhalten. Entwurf → Prüfung durch zweite Person → Freigabe → Veröffentlichung → Archiv oder Widerruf. Eigenfreigabe organisatorisch ausschliessen und technisch prüfen. Nur ausgewählte geprüfte Git-Dokumente verlinken oder übernehmen. Keine Zugangsdaten, Ticketinhalte oder privaten Betriebsdateien kopieren.

**KB-03 · Inhalte schrittweise übernehmen.** Der [Stand vom 22.12.2026](CLUBUNIO-HELP-RELEASE-20261222.md) enthält 82 Web- und 46 App-Anleitungen je Sprache sowie 256 Schrittübersichten. Zuerst Bestand je Zielumgebung vergleichen. IDs, Links, Bilder, Suchbegriffe und Sprachpaare zuordnen. Vorabvergleich mit Konfliktliste erstellen. Eine kleine Artikelgruppe über die ClubUnio-API schreibgeschützt in Web und App ausliefern. Erst nach fachlicher Abnahme je Gruppe die redaktionelle Verantwortung umstellen. Je Artikel genau eine bearbeitbare Quelle führen.

ClubUnio prüft Verein, Fachrecht, Modul, Sprache und Freigabestand auch bei Suche, Direktlink und Medienabruf. Fehlt eine Übersetzung, bleibt die letzte gültige Fassung derselben Sprache und Berechtigung verfügbar, andernfalls wird der Artikel ausgeblendet. Widerruf oder Rollenentzug hat Vorrang vor jedem Cache. Bei Wiki-Ausfall die bisherige Hilfe ohne neue Berechtigungen weiterbetreiben. Vor Rückkehr zur vorigen Version widerrufene IDs sperren.

**KB-04 · Support und KI verbinden.** Passende Anleitungen im Modul, vor der Ticketerstellung und in der Antwort vorschlagen. Quelle, Version und Link anzeigen. Erfolg über Suchanfragen ohne Treffer, Rückmeldungen und wiederkehrende Fälle prüfen. Nach KI-05 bis KI-07 nur freigegebene Quellen im aktuellen Zugriffskontext verwenden. Keine neuen externen Datenwege. Redaktion darf aus manuell anonymisierten Lösungen Entwürfe erstellen. Kein automatisches Publizieren, Antworten oder Schliessen. Ohne passende Quelle bleibt der Weg zum Support offen.

**Ergebnis KB-03/04 vom 26.12.2026.** Die [öffentliche Sammlung](CLUBUNIO-HELP-LIBRARY-20261226.md)
ist auf DEV, Stage und PROD in der ClubUnio-Plattformredaktion verfügbar.
Für die 128 Anleitungen in DE und EN ist die Datenbank führend. Der
Webzugang nutzt 58 Themen für 198 Routen. Die API übergibt der App einen
Index für 17 Module. [Artikelvorschläge und Assistent](CLUBUNIO-HELP-SUGGESTIONS-20261226.md)
greifen vor der Ticketerstellung und bei Fragen auf den jeweiligen
Veröffentlichungsstand zu. Die Plattform behält die Freigabe der
KI-Kurzfassung unter eigener Kontrolle. Der persönliche Abnahmelauf mit
zwei Konten, die Geräteprüfung, die Auswertung von Rückmeldungen und
die Aufnahme weiterer Vereine bleiben offen.

## ClubUnio Studio · Low-Code und No-Code

**LC-01 · Plattform zuerst.** Mit den [Werkzeugen des Frappe Framework](https://frappe.io/erpnext/framework) einen internen Onboarding-Ablauf mit Formular, Aufgaben, Freigabe und Erinnerung erstellen. Als weitere Vorlagen Supporteskalation, Wissensfreigabe, Vertriebs- und Vertragsprozess, Funktionswunsch, Qualitätssicherung und Release-Checkliste planen. Bestehende Betriebs- und Releaseprüfungen bleiben verbindlich. Frappe Studio für individuelle Oberflächen auf der eingesetzten Version prüfen. Frappe Builder für Webseiten und Print Designer für Druckvorlagen getrennt bewerten.

**LC-02 · Vereinsvorlagen erproben.** Mit Helferanmeldung und Materialantrag beginnen. Beispielregel für einen Testverein ist die Freigabe bis einschliesslich CHF 200 durch die Sportleitung, darüber durch den Vorstand. CHF 200 und CHF 200.01 prüfen. Der Antrag löst keine Zahlung aus. Danach Lageranmeldung, Aufnahmegesuch, Sponsorenanfrage, Umfrage und Vereinsessen vorsehen. Schlüssel, Fahrzeuge, Gerätekontrollen, Fundbüro, Jubiläen, Ehrenmitglieder und Checklisten mit vorhandenen Fachmodulen abgleichen.

**LC-03 · Freigabe je Verein.** Unter dem Arbeitstitel «ClubUnio Studio» einen Vorlagenkatalog für Formulare, freigegebene Zusatzfelder, Datenverwaltung, Abläufe, Benachrichtigungen, Berichte, Dashboards und Druckvorlagen planen. Vereinsadmins dürfen Vorlagen kopieren, anpassen, vorab ansehen und vereinsintern veröffentlichen. Nur die Plattform verwaltet geteilte Vorlagen, Datenmodelle, Systemrechte und geprüften Code. Keine freien Skripte, SQL-Abfragen oder Änderungen an Finanzfreigaben für Vereinsrollen. ClubUnio validiert die Rechte serverseitig auch in App, Export und Folgeauftrag. Versionswechsel und Rückkehr zur Vorgängervorlage müssen bestehende Eingaben erhalten. Ein zweiter Verein darf weder Antworten noch private Vorlagen finden.

## Webshop für Vereine und später für ClubUnio

**SHOP-01 · Machbarkeit auf DEV.** [Frappe Webshop für v16](https://github.com/frappe/webshop/blob/version-16/pyproject.toml) mit konkreter ERP-Version, Schweizer Erweiterungen und Kasse in einer Testumgebung prüfen. Pro Verein eigene ERP-Site, Artikel, Kunden, Preise, Lager, Belege und Zahlungszugänge. ClubUnio führt Mitgliedschaft und Fachrechte. Ohne bestätigte Anbindung und explizite Aktivierung bleibt der Shop aus.

**SHOP-02 · Vereinspilot auf Stage.** Ein Trikot mit Grösse und Farbe, Mitgliederpreis, Abholung und Rückgabe vollständig durchspielen. Website im Vereinsdesign, Web und Flutter sollen denselben Bestand und Bestellstatus anzeigen. Beim letzten Artikel konkurrieren POS und Warenkorb. Nur eine Reservierung darf bestehen. Nach Fristablauf wird sie freigegeben. Doppelte Zahlungsrückmeldung erzeugt keinen zweiten Auftrag. Rückgabe korrigiert Bestand und Gutschrift. Persönliche Dressausgabe getrennt halten.

**SHOP-03 · Erweiterungen und Freigabe.** Personalisierung, Trainingsbekleidung, Fanartikel, Sammel- und Vorbestellung, Versand, Gutscheine und Rabattcodes einzeln abnehmen. TWINT, Karten und QR-Rechnung je Anbieter und Verein im Testbetrieb prüfen. Keine echten Bankzahlungen. Abhängigkeiten sind ERP P8, B4, A3 und Integration P1–P6. Erst nach Kassenabschluss, Zahlungsabgleich, Test mit zweitem Verein und Rückbauprobe über Aktivierung entscheiden. Bei Abschaltung neue Bestellungen sperren und offene Lieferungen und Retouren weiterführen.

**SHOP-04 · Separater Betreiberentscheid.** Später Einrichtung, Migration, Schulungen, Supportpakete, Hardware und Merchandise im eigenen Betreiber-Shop prüfen. Abonnemente und Zusatzmodule wie Website, ERP, Studio und Vereinsshop brauchen eigene Regeln für Laufzeit, Verlängerung, Kündigung und Berechtigungen. Aufwand, Hosting, Support und Kosten pro Verein erfassen, bevor über Preise oder Premium-Angebote entschieden wird.

## Gemeinsame Abnahme und Rückweg

Für jedes Paket Ausgangsstand, Zielumgebung, Versionen, erwartete Änderungen, Sicherung, Prüfergebnis, offene Abweichungen und Rückweg dokumentieren. DEV zuerst prüfen und auf Stage mit getrennten Testidentitäten wiederholen. Bei gemeinsamem ERP dieselbe Konfiguration von beiden ClubUnio-Instanzen aus prüfen. Keine Testkunden zwischen den Umgebungen kopieren. Zwei Vereine, DE/EN, berechtigte und gesperrte Rollen, Rollenentzug, Wiederholung und Ausfall gehören zur Abnahme. Neue Oberflächen zusätzlich auf Desktop und Mobilgerät mit Tastatur und Screenreader prüfen.

Bei Fehlern die betroffene neue Regel oder Veröffentlichung deaktivieren und nur die eigenen Änderungen gezielt zurücknehmen. Bestehende Tickets, Kunden, Inhalte, Buchungen und Belege erhalten. Vor jedem späteren PROD-Schritt gilt das [verbindliche Releaseverfahren](CLUBUNIO-PROD-RELEASE-GATE.md).
