<?php

return [
    'access' => [
        'title' => 'Benutzer, Rollen und Modulprofile verwalten',
        'intro' => 'Kontozuordnung und Modulprofil bestimmen den Zugriff auf den Verein.',
        'steps' => [
            [
                'title' => 'Benutzer auswählen',
                'body' => 'Öffne Einstellungen und den freigegebenen Benutzerbereich. Suche das persönliche Konto und kontrolliere Verein und Kontostatus.',
            ],
            [
                'title' => 'Rolle und Profil prüfen',
                'body' => 'Prüfe die zugewiesene Vereinsrolle und gegebenenfalls das Modulprofil. Vergleiche Lesen, Bearbeiten, Freigeben und Herunterladen getrennt.',
            ],
            [
                'title' => 'Verknüpfung kontrollieren',
                'body' => 'Prüfe bei persönlichen Mitglieder- oder Elternzugängen zusätzlich die passende Kontoverknüpfung. Vergib nur die für die Aufgabe notwendigen Rechte.',
            ],
            [
                'title' => 'Zugriff prüfen',
                'body' => 'Speichere die autorisierte Änderung und lasse die Person den betroffenen Bereich erneut öffnen. Bei einem Rechtefehler Rolle und konkrete Aktion getrennt prüfen.',
            ],
        ],
        'notes' => [
            'API-Konten sind keine persönlichen Benutzerkonten. Plattformadministration und Vereinsverwaltung sind getrennt.',
            'Keine zusätzlichen Adminrechte vergeben, nur um einen einzelnen fehlenden Menüpunkt sichtbar zu machen.',
        ],
    ],
    'season' => [
        'title' => 'Eine Saison planen und abschliessen',
        'intro' => 'Der Saisonplanungs-Wizard trennt gespeicherte Entwürfe und verbindlichen Abschluss.',
        'steps' => [
            [
                'title' => 'Planungsentwurf öffnen',
                'body' => 'Öffne unter Sport den Saisonbereich und die Saisonplanung. Wähle einen vorhandenen Entwurf oder die angebotene neue Planung.',
            ],
            [
                'title' => 'Mannschaften und Beiträge prüfen',
                'body' => 'Bearbeite die vorgesehenen Schritte für Mannschaften und Beiträge. Prüfe Vorlage, Saison und Mannschaftsbezeichnungen vor der Übernahme.',
            ],
            [
                'title' => 'Personen und Trainingszeiten zuordnen',
                'body' => 'Ordne Spieler, Staff und technische Leitung zu. Ergänze Trainingszeiten mit Sommer- oder Winterplan, Anlage und Beginn beziehungsweise Ende.',
            ],
            [
                'title' => 'Abschluss kontrollieren',
                'body' => 'Prüfe alle Schritte und die angebotene Abschlussübersicht. Schliesse eine echte Vereinsplanung erst nach fachlicher Kontrolle verbindlich ab.',
            ],
        ],
        'notes' => [
            'Ein gespeicherter Entwurf ist noch keine abgeschlossene Saison. Verwerfen ist eine gesonderte Aktion.',
            'Die aktuelle Vereinssaison beeinflusst unter anderem die Sicht im Trainer-Webportal.',
        ],
    ],
    'training' => [
        'title' => 'Trainingspläne erstellen und anwenden',
        'intro' => 'Trainingsplanung ist von Kalenderterminen und Platzreservierungen getrennt.',
        'steps' => [
            [
                'title' => 'Planbereich öffnen',
                'body' => 'Öffne Training planen beziehungsweise den angebotenen Trainingsplanbereich und wähle die berechtigte Mannschaft.',
            ],
            [
                'title' => 'Plan vorbereiten',
                'body' => 'Nutze einen bestehenden Plan oder die angebotene Neuanlage. Ergänze die geforderten Trainingsangaben und kontrolliere Mannschaft und Zeitraum.',
            ],
            [
                'title' => 'Inhalte prüfen',
                'body' => 'Lies erzeugte oder bearbeitete Inhalte und passe Übungen an Alter, Fähigkeiten und verfügbare Mittel an. Prüfe Hinweise statt ungeprüft zu übernehmen.',
            ],
            [
                'title' => 'Speichern und anwenden',
                'body' => 'Speichere den Plan und verwende die angebotene Prüf-, Anwendungs- oder PDF-Aktion. Kontrolliere bei der Anwendung die Zielzuordnung.',
            ],
        ],
        'notes' => [
            'KI-Vorschläge ersetzen keine sportfachliche oder gesundheitliche Beurteilung.',
            'Eine Trainingsbeschreibung bucht keinen Platz und erteilt keine Reservierungsgenehmigung.',
        ],
    ],
    'contributions' => [
        'title' => 'Mitgliederbeiträge vor der Rechnung prüfen',
        'intro' => 'Beitragspreise und Regeln bilden die Grundlage für die Beitragsvorschau.',
        'steps' => [
            [
                'title' => 'Stammdaten prüfen',
                'body' => 'Öffne die erlaubten Beitragspreise und Beitragsregeln. Prüfe Saison, Gültigkeit und Zuordnung, bevor du eine Vorschau erstellst.',
            ],
            [
                'title' => 'Einzelvorschau laden',
                'body' => 'Öffne die Beitragsvorschau und wähle Mitglied und Saison. Vergleiche berechnete Positionen, Zuordnungen und Ausnahmen.',
            ],
            [
                'title' => 'Saisonlauf prüfen',
                'body' => 'Nutze bei Bedarf Saisonlauf prüfen und kontrolliere die Vorschau sowie Hinweise je Mitglied. Unklare Zuordnungen zuerst korrigieren.',
            ],
            [
                'title' => 'Ergebnis gezielt übernehmen',
                'body' => 'Verwende erst nach Prüfung die angebotene Aktion zur Entwurfserstellung oder weiteren Verarbeitung. Kontrolliere die entstandenen Rechnungsreferenzen.',
            ],
        ],
        'notes' => [
            'Eine Vorschau ist keine versandte Rechnung und löst keine Bankzahlung aus.',
            'Änderungen an Beitragsregeln können viele Mitglieder betreffen; vor einem Stapellauf die Wirkung prüfen.',
        ],
    ],
    'billing' => [
        'title' => 'Rechnungen, Gutschriften und Zahlungen unterscheiden',
        'intro' => 'Verwende den Finanzbereich mit der für deine Aufgabe freigegebenen Aktion.',
        'steps' => [
            [
                'title' => 'Rechnung finden',
                'body' => 'Öffne Rechnungen und suche nach Mitglied, Status oder Rechnungsreferenz. Kontrolliere Rechnungsempfänger und Saison.',
            ],
            [
                'title' => 'Positionen und Belege prüfen',
                'body' => 'Öffne den Datensatz und prüfe Positionen, Betrag und vorhandene PDF- beziehungsweise Providerreferenzen.',
            ],
            [
                'title' => 'Korrekturen passend bearbeiten',
                'body' => 'Nutze für Korrekturen die angebotenen Gutschrift- oder Guthabenabläufe statt erledigte Zahlungsinformationen ungeprüft zu überschreiben.',
            ],
            [
                'title' => 'Verarbeitungsstatus kontrollieren',
                'body' => 'Prüfe nach jeder erlaubten Verarbeitung den gespeicherten Status und gegebenenfalls den Rücklauf des eingerichteten Buchhaltungsdienstes.',
            ],
        ],
        'notes' => [
            'Rechnungserstellung, Versand, Zahlungseingang und Rückerstattung sind getrennte Vorgänge.',
            'Eine Anleitung ist keine Freigabe für echte Bankzahlungen oder einen produktiven Finanzlauf.',
        ],
    ],
    'announcements' => [
        'title' => 'Ankündigungen und Rundnachrichten vorbereiten',
        'intro' => 'Prüfe Inhalt und Empfängerkreis vor jeder Veröffentlichung oder Zustellung.',
        'steps' => [
            [
                'title' => 'Bereich öffnen',
                'body' => 'Öffne Ankündigungen und Rundnachrichten. Suche vorhandene Einträge oder verwende die angebotene Erfassungsaktion.',
            ],
            [
                'title' => 'Inhalt vorbereiten',
                'body' => 'Ergänze Betreff, Nachricht und die angebotenen zeitlichen Angaben. Verwende verständliche Inhalte ohne unnötige persönliche Daten.',
            ],
            [
                'title' => 'Empfänger prüfen',
                'body' => 'Kontrolliere den ausgewählten Kreis, Mannschaften und Rollen sowie eine angebotene Empfängervorschau. Prüfe die richtige Vereinssicht.',
            ],
            [
                'title' => 'Freigabe und Ergebnis prüfen',
                'body' => 'Führe die angebotene Freigabe oder Zustellung erst nach Kontrolle aus. Prüfe anschliessend gespeicherten Status und vorhandene Rückmeldungen.',
            ],
        ],
        'notes' => [
            'Ein Lesestatus ist von erfolgreicher Push- oder E-Mail-Zustellung zu unterscheiden.',
            'Nachträgliche Änderungen und erneute Zustellung können unterschiedliche Aktionen sein; nicht ungeprüft mehrfach senden.',
        ],
    ],
    'document_series' => [
        'title' => 'Dokumentenserien erstellen und Rückgaben prüfen',
        'intro' => 'Eine Serie verbindet Vorlage, Empfänger und persönliche Dokumente.',
        'steps' => [
            [
                'title' => 'Vorlage und Serie wählen',
                'body' => 'Öffne Dokumentenserien. Wähle die passende Vorlage und prüfe Zweck, Verein und Version.',
            ],
            [
                'title' => 'Empfänger kontrollieren',
                'body' => 'Prüfe die angebotenen Empfänger und persönlichen Zuordnungen. Kontrolliere die Vorschau vor der verbindlichen Erstellung.',
            ],
            [
                'title' => 'Originale bereitstellen',
                'body' => 'Verwende die vorgesehene Ausstellungs- oder Bereitstellungsaktion und prüfe die erzeugten Originale sowie ihren Status.',
            ],
            [
                'title' => 'Rückgaben zuordnen',
                'body' => 'Öffne die richtige Person und ordne eine geprüfte unterschriebene Rückgabe dem zugehörigen Original zu. Kontrolliere den dokumentierten Rückgabestatus.',
            ],
        ],
        'notes' => [
            'Private Originale und Rückgaben sind keine öffentlichen Dateien.',
            'Ein geänderter Vorlagenentwurf ersetzt kein bereits ausgestelltes Original; historische Nachweise bleiben erhalten.',
        ],
    ],
    'social' => [
        'title' => 'Social-Media-Grafiken und Beiträge vorbereiten',
        'intro' => 'Freigabe und externer Versand sind getrennte Schritte.',
        'steps' => [
            [
                'title' => 'Social Media öffnen',
                'body' => 'Öffne unter Anlagen und Kommunikation Social Media. Wähle Spielübersicht, Resultate oder einen freien Beitrag.',
            ],
            [
                'title' => 'Vorlage und Medien prüfen',
                'body' => 'Wähle ein Layout und bearbeite Texte, Felder und Bilder. Verwende eigene Bilder nur mit passender Veröffentlichungsfreigabe.',
            ],
            [
                'title' => 'Vorschau freigeben',
                'body' => 'Kontrolliere Grafik, Datum, Paarung und Ergebnis. Prüfe die JPEG-Vorschau und verwende erst danach die erlaubte Freigabeaktion.',
            ],
            [
                'title' => 'Versandziel prüfen',
                'body' => 'Bei eingerichteter Zustellung prüfe Konto, Kanal und angebotenen Versandstatus. Kontrolliere nach Änderungen erneut, ob der Beitrag wieder ein Entwurf ist.',
            ],
        ],
        'notes' => [
            'Ein freigegebener Entwurf ist noch kein veröffentlichter Beitrag. Testziele und produktive Kanäle dürfen nicht verwechselt werden.',
            'Private Spielerdaten, Aufgebote und interne Bemerkungen gehören nicht automatisch in öffentliche Grafiken.',
        ],
    ],
    'campaigns' => [
        'title' => 'Kampagnenvorschau und Rücklauf verstehen',
        'intro' => 'Der erweiterte Kampagnenversand kann auf freigegebenen Testbetrieb begrenzt sein.',
        'steps' => [
            [
                'title' => 'Entwurf öffnen',
                'body' => 'Öffne Kampagnen und den gewünschten Entwurf. Prüfe Typ, Verein und verfügbare Betriebsfreigabe.',
            ],
            [
                'title' => 'Vorlage und Sprache prüfen',
                'body' => 'Wähle die passende Vorlage und kontrolliere DE- beziehungsweise EN-Texte sowie die angebotene Ausgabesprache je Empfänger.',
            ],
            [
                'title' => 'Empfänger prüfen',
                'body' => 'Kontrolliere Vorschau und Empfängerliste vollständig. Verwende im ausgewiesenen Testbetrieb ausschliesslich die dafür erlaubten synthetischen Adressen.',
            ],
            [
                'title' => 'Rücklauf unterscheiden',
                'body' => 'Prüfe eingereiht, angenommen, Zustellmeldung, Rückläufer und ausdrückliche Bestätigung getrennt. Starte unklare Versuche nur über die begründete Wiederanlaufaktion neu.',
            ],
        ],
        'notes' => [
            'Im eingeschränkten Testbetrieb erfolgt keine echte SMTP-Zustellung; ein Teststatus ist kein Nachweis einer produktiven E-Mail.',
            'Linkaufruf, Druck und explizite Bestätigung sind unterschiedliche Ereignisse.',
        ],
    ],
    'integrations' => [
        'title' => 'Integrationen und API-Zugänge sicher verwalten',
        'intro' => 'Technische Zugänge sind getrennt von persönlichen Benutzerkonten zu pflegen.',
        'steps' => [
            [
                'title' => 'Bereich auswählen',
                'body' => 'Öffne Einstellungen und die erlaubten API-Integrationen beziehungsweise Parameter und Integrationen. Prüfe vor Änderungen Verein und Umgebung.',
            ],
            [
                'title' => 'Zweck und Rechte festlegen',
                'body' => 'Wähle den vorgesehenen Dienst und begrenze den Zugang auf die benötigten Funktionen. Prüfe getrennte Lese-, Schreib- und Exportrechte.',
            ],
            [
                'title' => 'Zugang sicher hinterlegen',
                'body' => 'Verwende nur die dafür vorgesehenen geschützten Eingabefelder. Übertrage Schlüssel nicht in Notizen, Chat, Screenshots oder Supportartikel.',
            ],
            [
                'title' => 'Ergebnis prüfen',
                'body' => 'Nutze die angebotene Verbindungs- oder Auftragsprüfung und kontrolliere Ergebnis und Referenz. Sperre nicht mehr benötigte Zugänge gezielt.',
            ],
        ],
        'notes' => [
            'Eine gespeicherte Konfiguration beweist noch keinen erfolgreichen Provideraufruf.',
            'Produktive Zustellung, Zahlungen und Providerwechsel benötigen die jeweils vorgesehenen fachlichen Freigaben.',
        ],
    ],
    'facilities' => [
        'title' => 'Anlagenstatus und Verfügbarkeit pflegen',
        'intro' => 'Anlagenstatus beschreibt die aktuelle Nutzungslage; Platzanfragen besitzen einen eigenen Genehmigungsablauf.',
        'steps' => [
            [
                'title' => 'Anlage finden',
                'body' => 'Öffne Anlagenstatus und suche die betroffene Anlage. Prüfe, ob dein Verein Spielfelder oder sportneutrale buchbare Anlagen verwendet.',
            ],
            [
                'title' => 'Status bearbeiten',
                'body' => 'Wähle den erlaubten Status und ergänze eine sachliche Bemerkung. Prüfe, ob der gewählte Status Training sperrt.',
            ],
            [
                'title' => 'Speicherung prüfen',
                'body' => 'Speichere und kontrolliere die angezeigte Anlage, den Status und die Aktivierung. Prüfe bei Bedarf die Auswirkungen in der Belegungsansicht.',
            ],
            [
                'title' => 'Planung getrennt prüfen',
                'body' => 'Beurteile zukünftige Anfragen in der Platzbelegung separat. Ein aktueller Sperrstatus allein beschreibt nicht die gesamte zukünftige Planung.',
            ],
        ],
        'notes' => [
            'Statusstammdaten und Status einer konkreten Anlage sind unterschiedliche Einträge.',
            'Nicht berechtigte Benutzer dürfen einen Sperrstatus nicht durch andere Stammdaten umgehen.',
        ],
    ],
    'material_returns' => [
        'title' => 'Materialausgabe und Rückgaben nachführen',
        'intro' => 'Materialquittungen und Rückgabebuchungen dokumentieren die physische Ausgabe und Rückgabe. Nach Umstellung des Vereins verwendest du dafür die gemeinsame Materialverwaltung.',
        'steps' => [
            [
                'title' => 'Quittung öffnen',
                'body' => 'Öffne bei umgestelltem Verein Material und die verknüpfte Ausgabequittung. Andernfalls verwende die angebotenen Materialquittungen oder Materialrückgaben. Wähle das richtige Mitglied und den zugehörigen Nachweis.',
            ],
            [
                'title' => 'Position prüfen',
                'body' => 'Kontrolliere ausgegebene Menge, bereits zurückgebuchte Menge und offene Menge der konkreten Position.',
            ],
            [
                'title' => 'Rückgabe buchen',
                'body' => 'Erfasse nur tatsächlich zurückgegebenes Material mit Menge, Datum und Rückgabezustand. Prüfe vor dem Bestätigen die Position.',
            ],
            [
                'title' => 'Restmenge prüfen',
                'body' => 'Kontrolliere offene Menge und Rückgabeverlauf. Pflege bei Bedarf den angebotenen Solltermin und nutze den Filter für überfällige Rückgaben.',
            ],
        ],
        'notes' => [
            'Teilrückgaben sind möglich. Die Summe darf die ausgegebene Menge nicht überschreiten.',
            'Die ursprüngliche Quittung bleibt erhalten. In der gemeinsamen Materialverwaltung verändert die gebuchte Rücknahme die betroffenen Bestände nachvollziehbar; keine zweite Buchung im alten Ablauf erfassen.',
        ],
    ],
    'sponsor_runs' => [
        'title' => 'Sponsorenlauf organisieren',
        'intro' => 'Anlass, Teilnehmende, Zusagen und Abrechnung sind getrennte Arbeitsschritte.',
        'steps' => [
            [
                'title' => 'Anlass öffnen',
                'body' => 'Öffne Sponsorenlauf und wähle den richtigen Anlass. Kontrolliere Saison, Datum, Ort und Anmeldefrist.',
            ],
            [
                'title' => 'Teilnehmende prüfen',
                'body' => 'Prüfe Mannschafts- und Mitgliederzuordnungen. Öffne die Details der berechtigten Teilnehmenden und kontrolliere vorhandene Zusagen.',
            ],
            [
                'title' => 'Leistung nachführen',
                'body' => 'Erfasse die vorgesehenen Leistungs- oder Rundendaten erst nach fachlicher Kontrolle. Prüfe Beträge und Zusagen in der angebotenen Übersicht.',
            ],
            [
                'title' => 'Abrechnung vorbereiten',
                'body' => 'Nutze die freigegebene Abrechnungsvorschau und kontrolliere Rechnungsempfänger sowie Ergebnisse. Eine externe Rechnung nur über den autorisierten Ablauf weiterverarbeiten.',
            ],
        ],
        'notes' => [
            'Öffentliche Sponsorenlinks und interne Mitgliederdaten sind getrennt. Teile nur die dafür vorgesehenen öffentlichen Links.',
            'Eine Zusage oder Rechnungserstellung ist kein Zahlungseingang.',
        ],
    ],
    'veo' => [
        'title' => 'Veo-Aufnahmeplanung für eine Woche prüfen',
        'intro' => 'Der Plan verwendet SFV-Spiele und bestätigte Platzzuteilungen.',
        'steps' => [
            [
                'title' => 'Woche wählen',
                'body' => 'Öffne Veo-Aufnahmeplanung und wähle das Startdatum oder blättere zur gewünschten Woche.',
            ],
            [
                'title' => 'Kameras prüfen',
                'body' => 'Kontrolliere die Kamerabezeichnung pro Anlage. Pflege eine Änderung nur für die tatsächlich dort verfügbare Kamera.',
            ],
            [
                'title' => 'Mannschaften freigeben',
                'body' => 'Prüfe, welche Saisonmannschaften für die Aufnahmeplanung aktiviert sind. Ändere diese Auswahl nur mit entsprechender Zuständigkeit.',
            ],
            [
                'title' => 'Plan kontrollieren',
                'body' => 'Prüfe die vorgeschlagenen Aufnahmezeiten gegen Spiel und bestätigte Platzbelegung. Kläre fehlende oder widersprüchliche Daten vor der praktischen Aufnahme.',
            ],
        ],
        'notes' => [
            'Ein angezeigter Plan ist kein Nachweis einer tatsächlich gestarteten oder gespeicherten Kameraaufnahme.',
            'Die Planung ersetzt keine Information der betroffenen Personen oder erforderliche Aufnahmefreigaben.',
        ],
    ],
    'challenge' => [
        'title' => 'Vereinschallenge und Penalty-Spiel einordnen',
        'intro' => 'Das Penalty-Spiel ist eine Appfunktion mit vereinsbezogener Rangliste.',
        'steps' => [
            [
                'title' => 'Freigabe prüfen lassen',
                'body' => 'Fehlt die Vereinschallenge in der App, lasse Vereinsfreigabe und App-Modulprofil durch die Administration prüfen.',
            ],
            [
                'title' => 'In der App öffnen',
                'body' => 'Melde dich mit dem berechtigten Konto im richtigen Verein an und öffne die angebotene Vereinschallenge. Es gibt dafür keinen gleichwertigen eigenständigen Web-Spielbereich.',
            ],
            [
                'title' => 'Runde abschliessen',
                'body' => 'Wähle den angebotenen Modus und spiele die Runde in der App zu Ende. Prüfe das bestätigte Ergebnis und die aktuelle Rangliste.',
            ],
            [
                'title' => 'Rangliste bewusst verwalten',
                'body' => 'Ein Zurücksetzen ist eine besondere berechtigte Aktion. Verwende sie nur mit dem vorgesehenen Bestätigungsablauf und nach Klärung der Auswirkungen.',
            ],
        ],
        'notes' => [
            'Challenge-Punkte sind Spielstände und keine Spesen, Zahlungen oder disziplinarischen Strafen.',
            'Eine abgelaufene oder unvollständige Runde kann nicht regulär gewertet werden.',
        ],
    ],
    'staff_functions' => [
        'title' => 'Staff und Vereinsfunktionen zuordnen',
        'intro' => 'Personenstammdaten, Mannschaftsstaff und Vereinsfunktionen erfüllen unterschiedliche Zwecke.',
        'steps' => [
            [
                'title' => 'Aufgabe klären',
                'body' => 'Prüfe, ob eine Person als Mannschaftsstaff, technische Leitung oder mit einer allgemeinen Vereinsfunktion zugeordnet werden soll.',
            ],
            [
                'title' => 'Passenden Bereich öffnen',
                'body' => 'Öffne die Mannschaftszuordnung im Saisonbereich oder den berechtigten Mitgliedereintrag mit seinen Funktionen. Kontrolliere Saison und Person.',
            ],
            [
                'title' => 'Zuordnung erfassen',
                'body' => 'Wähle die vorgesehene Funktion und die angebotenen Gültigkeitsangaben. Vermeide doppelte oder historisch unpassende Zuordnungen.',
            ],
            [
                'title' => 'Wirkung prüfen',
                'body' => 'Kontrolliere die gespeicherte Zuordnung und kläre technische Zugriffsrechte separat im Benutzerbereich. Eine Funktion allein darf nicht mit uneingeschränkten Adminrechten verwechselt werden.',
            ],
        ],
        'notes' => [
            'Ein eigenständiger Helferschichtplan ist kein Bestandteil dieses beschriebenen Ablaufs.',
            'Vereinsfunktion und Benutzerrolle sind unterschiedliche Zuordnungen.',
        ],
    ],
    'website' => [
        'title' => 'Öffentliche Vereinsdaten für eine Website bereitstellen',
        'intro' => 'Der lesende Website-API-Zugang ist von persönlichem Fachzugriff getrennt.',
        'steps' => [
            [
                'title' => 'Veröffentlichungszweck klären',
                'body' => 'Bestimme, welche freigegebenen Vereinsinformationen die Website benötigt. Veröffentliche keine persönlichen Dossiers über allgemeine Website-Zugänge.',
            ],
            [
                'title' => 'API-Zugang prüfen',
                'body' => 'Lasse die zuständige Administration den dafür vorgesehenen lesenden Website-Zugang und den richtigen Verein kontrollieren.',
            ],
            [
                'title' => 'Ausgabe kontrollieren',
                'body' => 'Prüfe die auf der Website sichtbaren Inhalte gegen die Vereinsdaten und die Freigaben. Unterscheide öffentliche Angaben von internen Bemerkungen.',
            ],
            [
                'title' => 'Änderungen nachvollziehen',
                'body' => 'Pflege Daten in ihrem zuständigen ClubUnio-Modul und prüfe die Website nach deren Aktualisierung. Melde veraltete Ausgabe mit Quelle und Zeitpunkt.',
            ],
        ],
        'notes' => [
            'Öffentliche Website-Ausgabe und die Bearbeitung interner Vereinsdaten sind getrennte Abläufe.',
            'API-Schlüssel dürfen nicht in öffentliche Skripte, Bilder oder Supportartikel kopiert werden.',
        ],
    ],
    'reports' => [
        'title' => 'Auswertungen gezielt filtern und exportieren',
        'intro' => 'Berichte verwenden bestehende Fach- und Exportberechtigungen.',
        'steps' => [
            [
                'title' => 'Bericht wählen',
                'body' => 'Öffne Auswertungen und den passenden Bericht, etwa Mitglieder, Spieler, Staff, offene Rechnungen oder Bankkonten.',
            ],
            [
                'title' => 'Filter setzen',
                'body' => 'Stelle den angebotenen Verein, die Saison und fachliche Filter ein. Prüfe, ob die Auswahl dem beabsichtigten Zweck entspricht.',
            ],
            [
                'title' => 'Ergebnis prüfen',
                'body' => 'Kontrolliere Stichproben und Statusangaben. Eine leere Liste kann durch Filter oder fehlende Berechtigungen entstehen.',
            ],
            [
                'title' => 'Export bewusst nutzen',
                'body' => 'Verwende einen angebotenen Export nur bei Bedarf und mit passender Berechtigung. Teile die Datei ausschliesslich mit den vorgesehenen Empfängern.',
            ],
        ],
        'notes' => [
            'Ein Sichtrecht umfasst nicht automatisch ein Download- oder Exportrecht.',
            'Berichte können personenbezogene Daten enthalten. Vermeide öffentliche Ablagen und ungeprüfte Weitergabe.',
        ],
    ],
    'families' => [
        'title' => 'Familienzuordnungen kontrollieren',
        'intro' => 'Familiengruppierung und bestätigter Elternlogin sind getrennte Sachverhalte.',
        'steps' => [
            [
                'title' => 'Familie suchen',
                'body' => 'Öffne den erlaubten Familienbereich und suche die richtige Familiengruppe. Prüfe Name und Adressangaben.',
            ],
            [
                'title' => 'Mitglieder prüfen',
                'body' => 'Kontrolliere die zugeordneten Personen. Vergleiche die Zuordnung mit den tatsächlich gewünschten Familienbeziehungen.',
            ],
            [
                'title' => 'Zuordnung bearbeiten',
                'body' => 'Nutze die angebotenen Bearbeitungsaktionen und prüfe jede Person vor dem Speichern. Ändere persönliche Kontakte im zuständigen Mitgliedereintrag.',
            ],
            [
                'title' => 'Elternlogin separat prüfen',
                'body' => 'Wenn ein Elternkonto ein Kind nicht sieht, prüfe die genehmigte aktuelle Vertretung und den verifizierten persönlichen Zugang. U18-Automatik, Einzelrechte ab 18 und Einwilligung bleiben von der Familiengruppe getrennt.',
            ],
        ],
        'notes' => [
            'Eine Familiengruppe gewährt allein keinen Elternzugriff auf geschützte Mitgliederdaten.',
            'Bei Volljährigen ist die ausdrückliche Freigabe unabhängig von gemeinsamer Adresse erforderlich.',
        ],
    ],
    'competitions' => [
        'title' => 'SFV-Wettkämpfe kontrolliert übernehmen',
        'intro' => 'Externe Spielinformationen und interne Teamtermine sind getrennte Datensätze.',
        'steps' => [
            [
                'title' => 'Zeitraum auswählen',
                'body' => 'Öffne SFV-Wettkämpfe oder den SFV-Bereich der Teamplanung. Wähle Zeitraum und gewünschtes Spiel.',
            ],
            [
                'title' => 'Zuordnung prüfen',
                'body' => 'Kontrolliere Paarung, Datum, Spielort und Zielmannschaft. Prüfe, ob bereits ein interner Termin oder eine Verknüpfung vorhanden ist.',
            ],
            [
                'title' => 'Vorschau kontrollieren',
                'body' => 'Nutze die angebotene Vorschau für einzelne oder mehrere Spiele. Kläre fehlende Mannschaften und Konflikte vor einer Übernahme.',
            ],
            [
                'title' => 'Ergebnis prüfen',
                'body' => 'Führe die erlaubte Übernahme aus und kontrolliere die entstandenen internen Termine. Prüfe spätere externe Änderungen getrennt.',
            ],
        ],
        'notes' => [
            'Externe Spielangaben sind kein Nachweis einer internen Platzgenehmigung.',
            'Vermeide doppelte Übernahmen desselben Spiels.',
        ],
    ],
    'signage' => [
        'title' => 'Anzeigen und Signage-Meldungen vorbereiten',
        'intro' => 'Signage-Inhalte sind für die vorgesehenen Anzeigeflächen bestimmt.',
        'steps' => [
            [
                'title' => 'Meldung erfassen',
                'body' => 'Öffne Signage-Meldungen und lege über die angebotene Aktion einen Eintrag an.',
            ],
            [
                'title' => 'Datum und Inhalt prüfen',
                'body' => 'Erfasse Anzeigen am, Betreff und Meldung. Prüfe Lesbarkeit und verzichte auf vertrauliche Mitgliederdaten.',
            ],
            [
                'title' => 'Aktivierung kontrollieren',
                'body' => 'Speichere den gewünschten Aktivstatus. Nutze Suche und Filter, um die Meldungen für den richtigen Zeitraum zu kontrollieren.',
            ],
            [
                'title' => 'Vorschau prüfen',
                'body' => 'Öffne die angebotene Signage-Vorschau und prüfe die Ausgabe. Die Anzeige auf einem echten Gerät zusätzlich vor Ort kontrollieren.',
            ],
        ],
        'notes' => [
            'Ein gespeicherter Eintrag beweist nicht, dass ein physischer Bildschirm online ist.',
            'Vergangene Meldungen können durch den Filter Ab heute ausgeblendet sein.',
        ],
    ],
    'sponsors' => [
        'title' => 'Sponsoring im Mitgliederdossier pflegen',
        'intro' => 'Sponsoringeinträge dokumentieren Vereinbarung, Betrag und Laufzeit.',
        'steps' => [
            [
                'title' => 'Dossier auswählen',
                'body' => 'Öffne den berechtigten Mitgliedereintrag und den Bereich Sponsoring. Prüfe, ob du die richtige Person oder Organisation bearbeitest.',
            ],
            [
                'title' => 'Eintrag erfassen',
                'body' => 'Nutze die angebotene Erfassungsaktion und ergänze Sponsor, Betrag in CHF, Laufzeit bis und erforderliche Bemerkungen.',
            ],
            [
                'title' => 'Angaben kontrollieren',
                'body' => 'Vergleiche Betrag und Laufzeit mit der freigegebenen Vereinbarung. Speichere nur sachlich notwendige Bemerkungen.',
            ],
            [
                'title' => 'Verlauf nachführen',
                'body' => 'Kontrolliere bestehende Einträge, bevor du einen weiteren erfasst. Pflege Änderungen über die vorhandene Bearbeitungsaktion.',
            ],
        ],
        'notes' => [
            'Ein Dossiereintrag ist keine automatisch versandte Sponsorenrechnung und kein Zahlungseingang.',
            'Sponsoring im Dossier und Zusagen bei einem Sponsorenlauf sind unterschiedliche Bereiche.',
        ],
    ],
    'synchronisation' => [
        'title' => 'Synchronisationsaufträge und Fehler prüfen',
        'intro' => 'Das Protokoll beschreibt einzelne Aufträge und ersetzt keine fachliche Kontrolle des Zielsystems.',
        'steps' => [
            [
                'title' => 'Aufträge filtern',
                'body' => 'Öffne Synchronisation und wähle Status beziehungsweise Provider. Suche den zum Vorfall gehörenden Auftrag.',
            ],
            [
                'title' => 'Details prüfen',
                'body' => 'Kontrolliere Objekt, Vorgang, Zeitpunkt und vorhandenen Verlauf. Unterscheide offen, erfolgreich und Aufmerksamkeit erforderlich.',
            ],
            [
                'title' => 'Ursache beheben',
                'body' => 'Prüfe die angezeigten Hinweise und zuständigen Fachdaten. Lasse fehlende Providerkonfiguration von der berechtigten Administration korrigieren.',
            ],
            [
                'title' => 'Wiederanlauf bewusst starten',
                'body' => 'Nutze nur die angebotene Wiederanlaufaktion mit erforderlicher Begründung. Prüfe danach Ergebnis und Zielobjekt statt mehrfach dieselbe Verarbeitung anzustossen.',
            ],
        ],
        'notes' => [
            'Bei unklarem externem Ergebnis vor einem Wiederanlauf prüfen, ob die Aktion im Zielsystem bereits erfolgt ist.',
            'Protokollinhalte können vertrauliche Referenzen enthalten; keine Zugangsdaten an Supporttexte anhängen.',
        ],
    ],
    'work_inbox' => [
        'title' => 'Pendenzen im Arbeitsvorrat bearbeiten',
        'intro' => 'Übersichtszähler verweisen auf Fachbereiche mit eigener Berechtigungsprüfung.',
        'steps' => [
            [
                'title' => 'Übersicht öffnen',
                'body' => 'Öffne Dashboard oder den angebotenen Arbeitsvorrat im richtigen Verein. Prüfe die sichtbaren Kategorien und Zähler.',
            ],
            [
                'title' => 'Fachobjekt öffnen',
                'body' => 'Wähle beispielsweise eine Spese zur Freigabe oder einen Auftrag mit Aufmerksamkeit. Öffne den zugrunde liegenden Datensatz.',
            ],
            [
                'title' => 'Inhalt prüfen',
                'body' => 'Kontrolliere Antrag, Belege, Status und Zuständigkeit im Fachmodul. Der Zähler allein ist keine Entscheidungsgrundlage.',
            ],
            [
                'title' => 'Ergebnis verfolgen',
                'body' => 'Führe die zulässige Aktion im Fachmodul aus und prüfe anschliessend gespeicherten Status und Übersicht.',
            ],
        ],
        'notes' => [
            'Eine Kategorie erscheint nur, wenn die erforderlichen Berechtigungen und Modulfreigaben vorhanden sind.',
            'Pendenzen, Posteingangsmitteilungen und technische Synchronisationsfehler sind unterschiedliche Aufgabenarten.',
        ],
    ],
    'catalogs' => [
        'title' => 'Stammdaten und Sprachvarianten pflegen',
        'intro' => 'Stammdaten definieren auswählbare Werte; Änderungen können mehrere Abläufe beeinflussen.',
        'steps' => [
            [
                'title' => 'Katalog wählen',
                'body' => 'Öffne Einstellungen und den zuständigen Bereich, etwa Mitglieder und Verein, Sport und Anlagen oder Finanzen.',
            ],
            [
                'title' => 'Eintrag prüfen',
                'body' => 'Suche den vorhandenen Wert. Prüfe Code, Bezeichnung, Sortierung und Aktivierung, bevor du einen ähnlichen Eintrag neu erstellst.',
            ],
            [
                'title' => 'Sprachvarianten pflegen',
                'body' => 'Verwende die angebotenen Lookup-Übersetzungen für freigegebene Sprachen. Interne Codes und bestehende Benutzereingaben bleiben unverändert.',
            ],
            [
                'title' => 'Wirkung prüfen',
                'body' => 'Kontrolliere die betroffenen Formulare nach dem Speichern. Deaktiviere alte Werte nur nach Prüfung bestehender Verwendungen.',
            ],
        ],
        'notes' => [
            'Eine Bezeichnung zu übersetzen ist keine Freigabe einer neuen Oberflächensprache. Sprachfreigaben werden zentral verwaltet.',
            'Ändere nicht Statuscodes, um einen fachlichen Workflow zu umgehen.',
        ],
    ],
    'message_templates' => [
        'title' => 'Nachrichtenvorlagen mit Platzhaltern pflegen',
        'intro' => 'Vorlagen werden je Ereignis, Kanal und Sprache verwaltet.',
        'steps' => [
            [
                'title' => 'Vorlage wählen',
                'body' => 'Öffne Nachrichtenvorlagen und prüfe Ereignis, E-Mail- oder Push-Kanal und Sprache. Wähle die vorhandene Vorlage oder eine erlaubte Neuanlage.',
            ],
            [
                'title' => 'Texte bearbeiten',
                'body' => 'Ergänze Betreff beziehungsweise Titel und Nachricht. Verwende nur die für dieses Ereignis angebotenen Platzhalter.',
            ],
            [
                'title' => 'Vorschau kontrollieren',
                'body' => 'Prüfe die Vorschau mit Beispieldaten und behebe ungültige Platzhalter oder unzulässige Formatierung. Pflege jede benötigte Sprachvariante separat.',
            ],
            [
                'title' => 'Aktivierung prüfen',
                'body' => 'Speichere die autorisierte Variante mit dem gewünschten Aktivstatus. Nutze eine angebotene Testfunktion nur mit dem dafür freigegebenen Empfänger.',
            ],
        ],
        'notes' => [
            'Eine gespeicherte Vorlage löst noch keine Rundnachricht aus.',
            'Beispieldaten in einer Vorschau ersetzen keine Kontrolle des tatsächlichen Empfängerkreises.',
        ],
    ],

    // Feature guidance updated 2026-12-03; availability remains permission- and release-dependent.
    'material_inventory' => [
        'title' => 'Material übernehmen, bestätigen und zurückgeben',
        'intro' => 'Die gemeinsame Materialverwaltung verbindet persönliche Ausgaben, Mannschaftsbestand und Übergabequittungen.',
        'steps' => [
            [
                'title' => 'Bestand auswählen',
                'body' => 'Öffne Material und wähle deinen persönlichen Bestand oder eine berechtigte Mannschaft. Prüfe Artikel, Grösse, Menge und gegebenenfalls Rückennummer sowie Dresssatz.',
            ],
            [
                'title' => 'Übergabe prüfen',
                'body' => 'Öffne die zugehörige Quittung und kontrolliere die tatsächlich erhaltenen Artikel und Aufdrucke. Bestätige den Empfang erst nach Prüfung; melde Abweichungen der Materialverantwortung.',
            ],
            [
                'title' => 'Rückgabe abstimmen',
                'body' => 'Kläre Teilrückgaben, Zustand und fehlende Artikel mit der zuständigen Stelle. Berechtigte Verantwortliche buchen die Rücknahme; kontrolliere danach den offenen Bestand und den Nachweis.',
            ],
        ],
        'notes' => [
            'Die Empfangsbestätigung ist keine gezeichnete Unterschrift. Trainer dürfen nicht automatisch für Spieler bestätigen.',
            'Die neue Materialverwaltung benötigt Vereinsfreigabe und einen passenden App-Build. Historische Dokumente bleiben erhalten; eine neue Saison erledigt offene Ausgaben nicht automatisch.',
        ],
    ],
    'clubhouse_requests' => [
        'title' => 'Clubhaus: Speisekarten, Anfragen und Reservationen',
        'intro' => 'Das Clubhaus verbindet veröffentlichte Informationen mit eigenen Anfragen und freigegebenen Reservationsmöglichkeiten.',
        'steps' => [
            [
                'title' => 'Angebot prüfen',
                'body' => 'Öffne Clubhaus und prüfe die veröffentlichte Speisekarte und deren Gültigkeit. Fehlende Allergen- oder Preisangaben klärst du beim Clubhausteam.',
            ],
            [
                'title' => 'Anfrage erfassen',
                'body' => 'Öffne den angebotenen Anfragebereich. Beschreibe dein Anliegen. Für eine Reservation wähle Ressource, Start, Ende und die verlangten Angaben; prüfe Datum und Zeitzone vor dem Absenden.',
            ],
            [
                'title' => 'Antwort verfolgen',
                'body' => 'Öffne deine Anfrage erneut und prüfe Status und Rückfragen. Ergänze verlangte Informationen im bestehenden Vorgang. Erst eine bestätigte Reservation belegt die Ressource.',
            ],
        ],
        'notes' => [
            'Eine eingegangene Anfrage ist keine Reservationsbestätigung. Allgemeine Anfragen reservieren auch bei bestätigtem Status keine Kapazität.',
            'Sichtbarkeit und Aktionen hängen von Vereinsfreigabe, Berechtigung und App-Version ab. Bei unklarem Versandstatus zuerst bestehende Anfragen prüfen.',
        ],
    ],
    'training_changes' => [
        'title' => 'Einzelne Trainings absagen und wiederherstellen',
        'intro' => 'Datierte Trainingsänderungen betreffen den ausgewählten Termin. Prüfe vor jeder Aktion Mannschaft, Datum und den aktuellen Stand.',
        'steps' => [
            [
                'title' => 'Termin öffnen',
                'body' => 'Öffne die Mannschaftsplanung und den betroffenen Trainingstermin. Unterscheide den einzelnen Termin vom regelmässigen Wochenplan und kontrolliere die belegte Fläche.',
            ],
            [
                'title' => 'Absage bestätigen',
                'body' => 'Nutze die angebotene Absageaktion mit den verlangten Angaben. Prüfe anschliessend den Terminstatus. Bei verknüpften Trainings wird die zugehörige datierte Platzbelegung freigegeben.',
            ],
            [
                'title' => 'Wiederherstellung prüfen',
                'body' => 'Wähle beim abgesagten Termin die Wiederherstellung, sofern angeboten. Das System prüft neue Belegungen und Sperren erneut. Bei einem Konflikt kläre eine andere Zeit oder Fläche mit der Planung.',
            ],
        ],
        'notes' => [
            'Der Wochenplan bleibt bei einer Einzelabsage erhalten. Nicht verknüpfte Fremdbelegungen werden dadurch nicht aufgehoben.',
            'Wiederherstellen benötigt eigene Rechte und einen verfügbaren Funktionsstand; der App-Einstieg kann einen neuen Build erfordern. Nach einem Konflikt oder veralteten Stand neu laden.',
        ],
    ],
    'representatives_billing' => [
        'title' => 'Gesetzliche Vertretung und Rechnungsempfänger unterscheiden',
        'intro' => 'Kontaktdaten, Rechnungsempfang und Zugang zum Kinderprofil werden getrennt geprüft.',
        'steps' => [
            [
                'title' => 'Person auswählen',
                'body' => 'Öffne das richtige Mitglied oder die betreffende Anmeldung. Prüfe bei Familien jedes Kind einzeln und kontrolliere die vorhandenen gesetzlichen Vertretungen.',
            ],
            [
                'title' => 'Empfänger kontrollieren',
                'body' => 'Wähle im angebotenen Formular ausdrücklich das Mitglied oder den passenden Vertretungskontakt als Rechnungsempfänger. Prüfe Namen und nutzbare Kontaktdaten; fehlende Angaben zuerst sachlich klären.',
            ],
            [
                'title' => 'Speichern und nachprüfen',
                'body' => 'Speichere nur bestätigte Angaben. Prüfe danach die gespeicherte Auswahl. Bei fehlender Bearbeitungsberechtigung bitte die Geschäftsstelle um die konkrete Korrektur.',
            ],
        ],
        'notes' => [
            'Die Empfängerauswahl allein erteilt kein Login. Gesetzliche U18-Vertretungen mit genehmigter gültiger Beziehung und aktiviertem, verifiziertem persönlichem Zugang erhalten die fünf Kinderdossierrechte; ab 18 gelten Einzelrechte und Einwilligung.',
            'Bestehende Rechnungen werden durch die Kontaktwahl nicht automatisch korrigiert oder neu versandt. Keine unbekannten Geburtsdaten oder Kontakte schätzen.',
        ],
    ],
    'event_checkin' => [
        'title' => 'Event-QR und eigene Anwesenheit bestätigen',
        'intro' => 'Die Anmeldung zu einem Anlass und die bestätigte Anwesenheit sind getrennte Vorgänge.',
        'steps' => [
            [
                'title' => 'Anlass prüfen',
                'body' => 'Öffne den passenden Anlass und kontrolliere Datum sowie deine Anmeldung. Berechtigte Organisatoren prüfen das Check-in-Zeitfenster und verwenden den zugehörigen QR-Aushang.',
            ],
            [
                'title' => 'QR öffnen',
                'body' => 'Scanne den Event-QR mit deinem Gerät und öffne den angebotenen App-Einstieg. Prüfe Verein und Anlass. Melde dich bei Bedarf mit deinem eigenen Konto an.',
            ],
            [
                'title' => 'Anwesenheit bestätigen',
                'body' => 'Bestätige die eigene Anwesenheit ausdrücklich innerhalb des freigegebenen Zeitfensters. Prüfe nach der Rückmeldung den gespeicherten Status; bei Zeitüberschreitung zuerst neu laden.',
            ],
        ],
        'notes' => [
            'Das blosse Scannen ist noch keine Anwesenheitsbestätigung und ersetzt keine Anmeldung. Nutze keine fremden Konten zum Check-in.',
            'Der App-Einstieg benötigt einen passenden nativen Build und eingerichtete App-Links. Bei fehlendem Einstieg die verantwortliche Person vor Ort kontaktieren.',
        ],
    ],
    'module_availability' => [
        'title' => 'Fehlende Module und Testfreigaben verstehen',
        'intro' => 'Ein Menüeintrag richtet sich nach Verein, Modulfreigabe, App-Profil und deiner fachlichen Berechtigung.',
        'steps' => [
            [
                'title' => 'Vereinskontext prüfen',
                'body' => 'Prüfe den ausgewählten Verein und das verwendete Konto. Öffne die App erneut, damit aktuelle Freigaben geladen werden. Vergleiche keine Ansichten verschiedener Vereine.',
            ],
            [
                'title' => 'Freigabe klären',
                'body' => 'Frage beim Vereinsadministrator nach, ob das Modul aus, im Testbetrieb oder allgemein eingeschaltet ist. Im Testbetrieb können nur ausgewählte Rollen, Profile oder Testkonten teilnehmen.',
            ],
            [
                'title' => 'Konkreten Zugriff melden',
                'body' => 'Nenne dem Support Modul, Verein, App-Version und die ausgeführte Aktion. Wenn ein alter App-Build noch ein gesperrtes Symbol zeigt, begründet dies keinen Zugriff auf die Daten.',
            ],
        ],
        'notes' => [
            'Eine Modulfreigabe ersetzt keine Daten- oder Verwaltungsberechtigung. App-Freigaben schalten die allgemeinen Web-Fachmodule nicht pauschal ab.',
            'Chatübersetzung sowie Anlagenstatus und Platzreservationen können separat freigegeben sein. Eine sichtbare Hilfeanleitung beweist keine Freigabe.',
        ],
    ],
    'account_security' => [
        'title' => 'Anmeldung, zusätzliche Bestätigung und Sitzungsende',
        'intro' => 'Web und App nutzen die Vereinsanmeldung; je Rolle und aktivierter Sicherheitsregel kann eine zusätzliche Bestätigung erforderlich sein.',
        'steps' => [
            [
                'title' => 'Richtigen Einstieg verwenden',
                'body' => 'Öffne den offiziellen Einstieg des gewünschten Vereins beziehungsweise der Instanz. Nutze das bestehende Konto. Eine deaktivierte Einladung für neue Konten ist kein Auftrag, ein zweites Konto anzulegen.',
            ],
            [
                'title' => 'Sicherheitsabfrage abschliessen',
                'body' => 'Folge der angezeigten Anmeldung und gegebenenfalls der zusätzlichen Bestätigung. Gib Passwörter, Einmalcodes und Wiederherstellungscodes niemals in ein Supportticket oder einen Chat ein.',
            ],
            [
                'title' => 'Nach Sitzungsende neu anmelden',
                'body' => 'Melde dich nach einer abgelaufenen Sitzung erneut an und lade die betroffene Ansicht. Kontrolliere den gespeicherten Stand, bevor du eine zuvor unklare Aktion wiederholst.',
            ],
        ],
        'notes' => [
            'Im Web endet die Sitzung nach einer Stunde Inaktivität; die separate SSO-Gesamtgrenze bleibt bestehen. Diese Web-Regel ist keine Zusage einer identischen nativen App-Sitzungsdauer.',
            'Zusätzliche Sicherheitsabfragen hängen von Rolle und aktivierter Policy ab. Bei verlorenem zweiten Faktor die zuständige Administration über den vorgesehenen Wiederherstellungsweg kontaktieren.',
        ],
    ],
    'module_management' => [
        'title' => 'App-Modulfreigaben als Vereinsadministrator verwalten',
        'intro' => 'Unter App → App-Modulfreigaben steuerst du die Verfügbarkeit je Verein, ohne Fachrechte zu ersetzen.',
        'steps' => [
            [
                'title' => 'Verein und Modul wählen',
                'body' => 'Wechsle in den gewünschten Verein und öffne App → App-Modulfreigaben. Prüfe die aktive Moduloption und die vorgesehenen App-Profile.',
            ],
            [
                'title' => 'Zielgruppe festlegen',
                'body' => 'Wähle Aus, Testbetrieb oder Ein. Im Testbetrieb wähle Rollen, aktive Profile oder ausdrückliche Testkonten; diese Auswahlarten werden mit ODER verknüpft. Prüfe die Benutzervorschau.',
            ],
            [
                'title' => 'Begründet speichern',
                'body' => 'Erfasse die Begründung und speichere. Bei einem Versionskonflikt lade den aktuellen Stand und prüfe die Auswahl erneut. Teste mit einem vorgesehenen Konto und einem ausgeschlossenen Konto.',
            ],
        ],
        'notes' => [
            'Sportanlage benötigt die gemeinsame Freigabe und die passende Teilfreigabe. Chatübersetzung kann unabhängig vom Chat ausgeschaltet werden.',
            'Nur Vereinsadministratoren ändern diese Freigaben. Ein erteilter Pilotzugang gibt keine neuen Datenrechte; Aus löscht keine historischen Chats.',
        ],
    ],
    'material_stocktaking' => [
        'title' => 'Materialbestand, Inventur und Saisonabschluss bearbeiten',
        'intro' => 'Die gemeinsame Materialverwaltung führt Lager, Mannschaften, persönliche Ausgaben und Reparaturen als nachvollziehbare Bestände.',
        'steps' => [
            [
                'title' => 'Artikel und Herkunft prüfen',
                'body' => 'Öffne Material und kontrolliere Artikel, Mengen- oder Einzelführung, Grössen und Dresssätze. Prüfe historische Nachweise, bevor du Eröffnungsbestände übernimmst.',
            ],
            [
                'title' => 'Bewegung oder Inventur buchen',
                'body' => 'Wähle Quelle und Ziel einer Übergabe und kontrolliere Menge und verantwortliche Person. Bei einer Inventur erfasse die gezählte Istmenge mit Begründung; Differenzen werden als Bewegung dokumentiert.',
            ],
            [
                'title' => 'Saison bewusst abschliessen',
                'body' => 'Prüfe verbleibende saisonbezogene Ausgaben. Buche tatsächliche Rückgaben oder bestätige eine angebotene Übertragung. Kontrolliere danach offene persönliche Bestände und die Bewegungsnachweise.',
            ],
        ],
        'notes' => [
            'Dresssätze sind Zusammenfassungen und kein zusätzlicher Bestand. Aufdruckänderungen im Katalog verändern alte Quittungen nicht.',
            'Aussonderung, Inventur und Saisonabschluss benötigen eigene Rechte. Die neue Verwaltung muss für den Verein freigegeben sein; alte parallele Schreibwege nicht wieder benutzen.',
        ],
    ],
    'clubhouse_menu_import' => [
        'title' => 'Clubhaus-Speisekarten importieren, prüfen und veröffentlichen',
        'intro' => 'Ein Dokumentimport erzeugt eine prüfbare Arbeitskopie. Erst die eigene Veröffentlichungsaktion macht Inhalte sichtbar.',
        'steps' => [
            [
                'title' => 'Dokument vorbereiten',
                'body' => 'Öffne Clubhaus → Menükarten. Wähle PDF, DOCX, JPEG oder PNG bis 10 MiB. Speichere alte DOC-Dateien zuerst als DOCX oder PDF und prüfe, ob die KI-Verarbeitung freigegeben ist.',
            ],
            [
                'title' => 'Ergebnis fachlich prüfen',
                'body' => 'Starte den Import ausdrücklich und öffne das Ergebnis zur Prüfung. Kontrolliere Abschnitte, Gerichte, Preise und deklarierte Allergene. Ergänze unklare Werte manuell; ein fehlender Preis oder Allergenhinweis ist keine verlässliche Nullangabe.',
            ],
            [
                'title' => 'Übernehmen und publizieren',
                'body' => 'Übernimm den geprüften Inhalt in die Arbeitskopie. Prüfe Sprachfassung, Kanal und Gültigkeit und veröffentliche separat mit dem erforderlichen Recht. Kontrolliere anschliessend die öffentliche Ansicht.',
            ],
        ],
        'notes' => [
            'Dokumentinhalte werden nicht automatisch übersetzt. Pflege benötigte Sprachfassungen ausdrücklich und prüfe den angebotenen Inhaltsfallback.',
            'KI-Verarbeitung kann Kosten verursachen. Bei unklarem Auftragsstatus vorhandenen Import prüfen, bevor du erneut startest. Import oder Übernehmen veröffentlicht nichts.',
        ],
    ],
    'contribution_decisions' => [
        'title' => 'Saisonbeiträge vergleichen und bewusst entscheiden',
        'intro' => 'Der Entscheidungsdialog stellt berechnete Beiträge bestehenden Positionen gegenüber, sofern dieser Funktionsstand verfügbar ist.',
        'steps' => [
            [
                'title' => 'Berechnung öffnen',
                'body' => 'Öffne die Einzelberechnung oder eine Zeile des Saisonlaufs. Prüfe Mitglied, Saison und Berechnungsmodus. Bei mehreren Mannschaften ohne gültige Vorgabe wähle die richtige Mannschaft ausdrücklich.',
            ],
            [
                'title' => 'Vergleich prüfen',
                'body' => 'Vergleiche Tarif, Brutto, Rabatt, Netto, vorhandenen Betrag und Differenz. Lies den angezeigten Bearbeitbarkeitsgrund. Fehlende Tarife oder mehrdeutige Rechnungen zuerst klären.',
            ],
            [
                'title' => 'Entscheidung bestätigen',
                'body' => 'Wähle je nach Angebot neuen Entwurf, bestehenden Beitrag behalten oder zulässige Anpassung. Bei geänderten Grundlagen lade eine neue Vorschau und kontrolliere danach die gespeicherte Rechnung.',
            ],
        ],
        'notes' => [
            'Behalten ist bei vorhandenem Beitrag die Standardauswahl. Die Mannschaftsauswahl ändert keine Spielerzuordnung oder vereinsweite Saisonstrategie.',
            'Eine bestehende Bexio-Rechnung ist nicht allein aufgrund ihres lokalen Status änderbar. Gesperrte externe Anpassungen nicht durch Stornierung umgehen; dieser Entscheid versendet und bezahlt nichts.',
        ],
    ],
    'migration_reviews' => [
        'title' => 'Migrationsfälle bei Mitgliedern und Anmeldungen klären',
        'intro' => 'Die Arbeitsliste zeigt offene fachliche Nacharbeiten und führt zu den bestehenden Bearbeitungsformularen.',
        'steps' => [
            [
                'title' => 'Prüffall suchen',
                'body' => 'Öffne die angebotene Migrationsfallliste für Mitglieder oder Anmeldungen. Nutze Suche und Bearbeitungsstand und lies den konkreten Prüfgrund.',
            ],
            [
                'title' => 'Belegte Angaben ergänzen',
                'body' => 'Öffne den zugehörigen Datensatz. Kläre fehlendes Geburtsdatum, Vertretung oder Rechnungsempfänger anhand verlässlicher Angaben. Prüfe bei Anmeldungen Land, Nationalität und Geschlecht aus den angebotenen Auswahllisten.',
            ],
            [
                'title' => 'Ergebnis nachprüfen',
                'body' => 'Speichere die fachliche Korrektur und lade die Arbeitsliste erneut. Prüfe den aktuellen Grund und Bearbeitungsstand. Nicht klärbare Angaben bleiben offen und werden an die zuständige Stelle gegeben.',
            ],
        ],
        'notes' => [
            'Unbekannte historische Auswahlwerte erfordern eine bewusste neue Auswahl. Keine Personendaten raten oder vorhandene Freitexte automatisch ersetzen.',
            'Die Liste ist keine neue Importfreigabe. Bestehende manuelle Korrekturen und historische Nachweise bleiben erhalten.',
        ],
    ],
    'approval_context' => [
        'title' => 'Freigabezentrale mit fachlichem Kontext prüfen',
        'intro' => 'Listen und Vorschau zeigen passende Angaben wie Person, Mannschaft, Saison, Betrag, Ersteller und Termine.',
        'steps' => [
            [
                'title' => 'Vorgang auswählen',
                'body' => 'Öffne die Freigabezentrale und die passende Warteschlange. Prüfe den fachlichen Kontext statt nur die technische Nummer.',
            ],
            [
                'title' => 'Vorschau vergleichen',
                'body' => 'Öffne den Vorgang und vergleiche Betrag, Positionen und betroffene Personen mit den Belegen. Beachte ausdrücklich markierte Lücken bei Historie, Positionen oder Ersteller.',
            ],
            [
                'title' => 'Begründet entscheiden',
                'body' => 'Nutze erst nach Prüfung die angebotene Entscheidung mit den nötigen Angaben. Bei einem zwischenzeitlich geänderten Vorgang lade den aktuellen Stand und prüfe ihn erneut.',
            ],
        ],
        'notes' => [
            'Ein fehlender historischer Ersteller wird nicht geraten. Kläre unvollständige Belege fachlich, bevor du sie freigibst.',
            'Mehr Kontext erteilt keine zusätzlichen Entscheidungsrechte und löst keine automatische Zahlung aus.',
        ],
    ],
    'team_automation' => [
        'title' => 'Automatische Mannschaftstermine kontrollieren',
        'intro' => 'Die automatische Planung ergänzt Termine nur nach aktivierter Vereins- und Mannschaftskonfiguration.',
        'steps' => [
            [
                'title' => 'Grundlagen prüfen',
                'body' => 'Öffne Saison- und Mannschaftsplanung. Prüfe den aktiven Plan, die Mannschaftszuordnung und reguläre beziehungsweise Hallenzeiten.',
            ],
            [
                'title' => 'Automatik gezielt einstellen',
                'body' => 'Prüfe die angebotene automatische Terminplanung pro Mannschaft. Aktiviere sie nur für den gewünschten Umfang und kontrolliere anschliessend die datierten Termine.',
            ],
            [
                'title' => 'Konflikte bearbeiten',
                'body' => 'Prüfe Kalender, bestehende manuelle Termine und Platzkonflikte. Kläre Abweichungen über die vorgesehenen Bearbeitungsaktionen; starte keine zweite Planung, um einen unklaren Stand zu übergehen.',
            ],
        ],
        'notes' => [
            'Eine hinterlegte Automatik bedeutet nicht, dass auf jeder Instanz ein geplanter Hintergrundlauf aktiv ist. Den Betriebsstand bei der Administration klären.',
            'Verbandsdatenabgleich und Terminplanung sind getrennte Abläufe. Ein Abgleich ist keine Freigabe, bestehende manuelle Daten zu überschreiben.',
        ],
    ],
    'provider_settings' => [
        'title' => 'Schnittstellen, Versand und Sprachvarianten einrichten',
        'intro' => 'Gespeicherte Zugangsdaten, eine erfolgreiche Verbindung und die fachliche Freigabe einer Funktion sind getrennte Schritte.',
        'steps' => [
            [
                'title' => 'Verein und Verbindung prüfen',
                'body' => 'Öffne die berechtigten Vereins- oder Integrationseinstellungen und wähle den richtigen Anbieter. Prüfe den ausgewiesenen Verbindungsstand und gegebenenfalls die verbundene Firma.',
            ],
            [
                'title' => 'Funktion gezielt freigeben',
                'body' => 'Prüfe für SMTP den Versandstatus, für KI Budget und Funktionsfreigabe und für Social Media die konkrete Kontoverbindung. Verwende nur ausdrücklich angebotene Prüfaktionen und beachte deren mögliche Wirkung.',
            ],
            [
                'title' => 'Sprache und Ergebnis kontrollieren',
                'body' => 'Pflege für dynamische Vorlagen und Lookups die benötigten deutschen und englischen Fassungen und prüfe den dokumentierten Fallback. Kontrolliere nach dem Speichern den angezeigten Status.',
            ],
        ],
        'notes' => [
            'Ein hinterlegter Schlüssel aktiviert weder Versand noch Publikation oder automatische Folgeimporte. OAuth-Freigaben können zusätzlich erforderlich sein.',
            'Freitexte und importierte Originale werden nicht automatisch übersetzt. Schlüssel und Zugangsdaten niemals in Hilfetexte oder Supporttickets kopieren.',
        ],
    ],
    'owner_workspace' => [
        'title' => 'Plattformbereich und vereinsbezogenen Support nutzen',
        'intro' => 'Der Plattformbereich bündelt berechtigte Vereinsverwaltung, Einrichtung, Migration und Betriebsübersichten.',
        'steps' => [
            [
                'title' => 'Verein bewusst auswählen',
                'body' => 'Öffne den Plattformbereich mit dem berechtigten Konto. Wähle die Vereinskarte und prüfe den Zielverein vor Einrichtung, Diagnose oder Supportzugriff.',
            ],
            [
                'title' => 'Arbeitsbereich prüfen',
                'body' => 'Öffne den passenden Bereich für Einrichtung, Migration, Abrechnung oder SMTP. Prüfe Zusammenfassungen und Details; Importvorschauen und Rechnungsvorschauen sind noch keine verbindliche Ausführung.',
            ],
            [
                'title' => 'Supportkontext kontrollieren',
                'body' => 'Starte bei Bedarf den vorgesehenen vereinsbezogenen Supportmodus. Beachte die sichtbare Kontextanzeige und beende den Modus nach der Bearbeitung. Die lesende Benutzerdiagnose erteilt keine Schreibrechte.',
            ],
        ],
        'notes' => [
            'Plattformfunktionen benötigen eigene Berechtigungen. Der Supportzugriff wird persönlich protokolliert und ist keine allgemeine Vereinsrolle.',
            'Abrechnungsvorschauen sind keine automatische Fakturierung oder echte Bankzahlung. Anbieterzugänge, Domainaktivierung und Veröffentlichung jeweils separat fachlich prüfen.',
        ],
    ],
    'registration_access' => [
        'title' => 'Ein persönliches Konto registrieren und zur App zurückkehren',
        'intro' => 'Kontoregistrierung, Vereinszuordnung und ein Antrag auf Mitgliedschaft sind getrennte Abläufe.',
        'steps' => [
            [
                'title' => 'Registrierung öffnen',
                'body' => 'Nutze den angebotenen Registrierungseinstieg der App und prüfe den Verein. Verwende deine eigene E-Mail und korrekte Personendaten. Ein bestehendes Konto meldest du regulär an.',
            ],
            [
                'title' => 'E-Mail bestätigen',
                'body' => 'Öffne den Verifikationslink aus der erhaltenen Nachricht. Nutze auf der Fortsetzungsseite App öffnen. Falls der Browser den Wechsel verhindert, öffne die App selbst und starte die Anmeldung.',
            ],
            [
                'title' => 'Zugang kontrollieren',
                'body' => 'Prüfe nach der Anmeldung Konto, Verein und verfügbare Module. Automatische Zuordnungen erfolgen nur bei eindeutiger bestätigter Identität und freigegebenem Vereinsabgleich; unklare Fälle klärt die Geschäftsstelle.',
            ],
        ],
        'notes' => [
            'Ein registriertes oder lokal aktiviertes Konto ist noch keine Mitgliedschaft, Einladung oder allgemeine Verwaltungsberechtigung. Trainer- und Leitungsfunktionen werden aus aktuellen Zuordnungen geprüft.',
            'Der automatische App-Rückweg benötigt einen passenden nativen Build. Nutze keine fremde Elternadresse und lege bei unklarer Zuordnung nicht wiederholt Konten an.',
        ],
    ],
    'representative_access' => [
        'title' => 'Wirksame Eltern- und Vertretungsrechte prüfen',
        'intro' => 'Kontaktdaten, verifizierter persönlicher Zugang und Rechte auf das Kind werden getrennt verwaltet.',
        'steps' => [
            [
                'title' => 'Kind und Beziehung prüfen',
                'body' => 'Öffne das berechtigt angebotene Kind beziehungsweise die Vertreteransicht. Prüfe die bestätigte aktuelle Beziehung. Ein zusätzlicher Mutter- oder Vaterkontakt allein ist noch kein persönlicher Zugang.',
            ],
            [
                'title' => 'Wirksame Rechte kontrollieren',
                'body' => 'Genehmigte gültige gesetzliche Vertretungen mit aktiviertem, verifiziertem Zugang erhalten bis zum 18. Geburtstag Ansehen, Termine, Dokumente, Rechnungen und Änderungsanträge. Prüfe die tatsächlich angezeigten Rechte im Profil.',
            ],
            [
                'title' => 'Abweichung gezielt klären',
                'body' => 'Ab 18 gelten die gespeicherten Einzelrechte und die erforderliche Einwilligung. Bei fehlenden Daten oder Aktionen nenne der Geschäftsstelle das betroffene Kind und Modul. Verfügbare Vertreteraktionen können auch mit einem einzelnen Fachrecht angeboten werden.',
            ],
        ],
        'notes' => [
            'App-Einstieg und Web-Portal-Einstieg haben getrennte Voraussetzungen. Ein Einstieg erteilt keine weiteren Modulrechte; Sperre, Ablauf und Widerruf werden frisch geprüft.',
            'Rechnungsempfang und Chatfreigabe für ein eigenes Kinderkonto unter 13 sind separate Entscheidungen. Bestehende Kontaktangaben nicht als Loginfreigabe interpretieren.',
        ],
    ],
    'privacy_requests' => [
        'title' => 'Kontolöschung beantragen und Bearbeitung verfolgen',
        'intro' => 'Ein Kontolöschantrag startet eine persönliche Datenschutzklärung und beendet nicht automatisch die Mitgliedschaft.',
        'steps' => [
            [
                'title' => 'Datenschutz öffnen',
                'body' => 'Öffne im Profil Datenschutz und Chatfreigaben und kontrolliere Konto und Verein. Wähle Kontolöschung beantragen, wenn die Aktion verfügbar ist.',
            ],
            [
                'title' => 'Antrag bewusst bestätigen',
                'body' => 'Lies den Bestätigungsdialog und bestätige den gewünschten Antrag ausdrücklich. Der bestehende Supportbereich muss aktiviert sein. Prüfe bei unklarem Ergebnis zuerst den angezeigten Antragsstatus.',
            ],
            [
                'title' => 'Rückfragen beantworten',
                'body' => 'Verfolge den persönlichen Vorgang unter Hilfe und Support. Kläre mit der Geschäftsstelle Identität, Umfang, weitere Vereinszugriffe und notwendige Aufbewahrung. Ein abgeschlossener Vorgang bedeutet allein keine technisch ausgeführte Löschung.',
            ],
        ],
        'notes' => [
            'Es werden nicht automatisch Mitgliedschaft, Rechnungen, Dokumente oder das gemeinsame Anmeldekonto gelöscht. Ein Vereinsaustritt ist separat zu klären.',
            'Die Profilfunktion benötigt einen passenden App-Build. Eine tatsächliche Daten- oder Zugangslöschung wird gesondert geprüft und dokumentiert.',
        ],
    ],
    'child_chat_consent' => [
        'title' => 'Chat für ein eigenes Kinderkonto unter 13 freigeben',
        'intro' => 'Die Chat-Zustimmung ist von den Elternrechten auf das Kinderdossier und von der Vereins-Modulfreigabe getrennt.',
        'steps' => [
            [
                'title' => 'Berechtigten Elternzugang wählen',
                'body' => 'Öffne Datenschutz und Chatfreigaben im Profil mit deinem eigenen berechtigten Elternkonto. Wähle das richtige Kind. Eine reine Kontaktangabe oder unbestätigte Beziehung berechtigt nicht zur Entscheidung.',
            ],
            [
                'title' => 'Entscheidung prüfen',
                'body' => 'Lies den Sicherheitshinweis und bestätige im Dialog die gesetzliche Vertretungsbefugnis. Schließe die verlangte erneute Authentifizierung ab und erteile oder widerrufe die Zustimmung bewusst.',
            ],
            [
                'title' => 'Aktuellen Status kontrollieren',
                'body' => 'Prüfe die gespeicherte Entscheidung. Bei einer zwischenzeitlichen Änderung lade den aktuellen Stand erneut. Nach Änderungen an Beziehung oder Legitimierung kann eine neue Zustimmung erforderlich sein.',
            ],
        ],
        'notes' => [
            'Ab dem 13. Geburtstag ist diese Kinderzustimmung nicht mehr erforderlich. Vereinsfreigabe, Modul-, Team- und Kontaktrechte gelten weiterhin; eine Zustimmung öffnet keinen gesperrten Chat-Pilot.',
            'Unbekanntes Geburtsdatum zuerst mit der Geschäftsstelle klären. Bereits gelesene Inhalte werden durch Widerruf nicht sofort von allen Geräten gelöscht.',
        ],
    ],
    'expense_match_rules' => [
        'title' => 'Schiedsrichter- und Dresswäschespesen einem SFV-Spiel zuordnen',
        'intro' => 'Je regulärem SFV-Spiel darf im Verein nur eine aktive Position pro Kategorie Schiedsrichter beziehungsweise Dresswäsche bestehen.',
        'steps' => [
            [
                'title' => 'Spiel aus dem Vereinskontext wählen',
                'body' => 'Öffne die Spesenposition und wähle das angebotene Spiel aus Mannschaft und Saison. Prüfe Spielnummer und Kategorie. Name oder Datum allein ersetzen keine bestätigte SFV-Spielzuordnung.',
            ],
            [
                'title' => 'Doppelmeldung klären',
                'body' => 'Ist die Kategorie bereits belegt, kläre den vorhandenen Vorgang mit der zuständigen Stelle. Ein offener, eingereichter, freigegebener oder bezahlter Beleg belegt den Schlüssel weiterhin; ein zweites Konto umgeht dies nicht.',
            ],
            [
                'title' => 'Ausnahme dokumentieren',
                'body' => 'Nutze für ein Turnier oder einen anderen Anlass nur die ausdrückliche Ausnahme. Erfasse Anlassbezeichnung und eine nachvollziehbare Begründung mit mindestens zehn Zeichen. Prüfe die Position vor dem Einreichen erneut.',
            ],
        ],
        'notes' => [
            'Die beiden Kategorien sind unabhängig. Bestehende Positionen werden nicht nachträglich einem Spiel zugeordnet; wesentliche Änderungen und Einreichung verlangen die passende Zuordnung.',
            'Ein endgültig abgelehnter oder deaktivierter Vorgang kann den Anspruch freigeben. Wiederöffnen prüft ihn erneut; Belege nicht zur Umgehung der Prüfung duplizieren.',
        ],
    ],
    'invoice_history' => [
        'title' => 'Rechnungshistorie, Original-PDF und Zahlungssaldo prüfen',
        'intro' => 'Importierte Originalrechnungen und neu erstellte Vereinsrechnungen können unterschiedliche Nachweise und Bearbeitungsmöglichkeiten besitzen.',
        'steps' => [
            [
                'title' => 'Rechnung berechtigt öffnen',
                'body' => 'Öffne die Rechnungsansicht für die richtige Person und prüfe Saison beziehungsweise Zeitraum und Filter. Bei Vertretungen gelten das wirksame Rechnungsrecht und die App-Modulfreigabe zusätzlich.',
            ],
            [
                'title' => 'Original und Anzeige vergleichen',
                'body' => 'Öffne das angebotene Original-PDF und vergleiche Empfänger, Positionen, Betrag und aktuellen Zahlungssaldo. Historische Mischleistungen oder fehlende Perioden werden nicht durch eine erfundene Saison ersetzt.',
            ],
            [
                'title' => 'Abweichung melden',
                'body' => 'Melde eine konkrete Differenz mit Rechnungsreferenz und betroffenem Feld an die Geschäftsstelle. Bei einem vorübergehend nicht erreichbaren Original zuerst erneut laden, statt eine neue Rechnung anzulegen.',
            ],
        ],
        'notes' => [
            'Ein importierter historischer Beleg ist keine neue Forderung und keine Aufforderung, erneut zu bezahlen. Der angezeigte Saldo bleibt gesondert zu prüfen.',
            'Eine Buchhaltungsanbindung erteilt keine pauschalen Änderungs-, Versand- oder Zahlungsrechte. Historische Originale nicht zur Korrektur überschreiben.',
        ],
    ],
    'ai_features' => [
        'title' => 'KI-Vorschläge bewusst verwenden und Grenzen prüfen',
        'intro' => 'KI-Funktionen benötigen die passende Plattformfreigabe, Vereinsrichtlinie, Fachberechtigung und eingerichtete Verbindung.',
        'steps' => [
            [
                'title' => 'Funktion und Kontext prüfen',
                'body' => 'Prüfe den richtigen Verein und die konkret angebotene Aktion, etwa Beleganalyse, Trainingsplanung oder Chatbearbeitung. App-Sprache und Chatübersetzung bleiben getrennt.',
            ],
            [
                'title' => 'Auftrag bewusst starten',
                'body' => 'Lies Datenverarbeitungs- und Kostenhinweis. Starte nur den gewünschten Auftrag und kontrolliere bei längerer Laufzeit dessen bestehenden Status, bevor du ihn erneut anforderst.',
            ],
            [
                'title' => 'Ergebnis fachlich kontrollieren',
                'body' => 'Vergleiche Vorschläge mit dem Original. Korrigiere Namen, Beträge, Allergene und Termine anhand verlässlicher Angaben. Übernehmen, Speichern, Einreichen und Veröffentlichen bleiben die jeweils angebotenen eigenen Schritte.',
            ],
        ],
        'notes' => [
            'Eine KI-Freigabe erteilt keine neuen Fachrechte. Budget, Datenschutzfreigabe, Rollenrichtlinie und Notstopp können eine angebotene Funktion zusätzlich begrenzen.',
            'Unklare Aufträge können reservierte Kosten behalten. Keine automatische Wiederholung annehmen und keine Schlüssel in Supportanfragen eingeben.',
        ],
    ],
    'admission_process' => [
        'title' => 'Aufnahme, Probetraining und Lizenz getrennt bearbeiten',
        'intro' => 'Der geführte Prozess trennt sportliche Empfehlung, endgültige Vereinsaufnahme, Lizenz und Beitragsfreigabe.',
        'steps' => [
            [
                'title' => 'Aufnahme vorbereiten',
                'body' => 'Öffne Mitgliederanmeldungen und Aufnahme ansehen/bearbeiten. Prüfe Mannschaft, Saison und technische Leitung. Nutze bei Bedarf die Warteliste mit Wiedervorlage.',
            ],
            [
                'title' => 'Probetraining und Feedback dokumentieren',
                'body' => 'Die technische Leitung erfasst Training und tatsächliche Teilnahme. Zugeordnete Trainer geben ihr eigenes Feedback ab. Für eine positive Empfehlung müssen absolviertes Training und aktuelles positives Feedback genau zur Mannschaft passen.',
            ],
            [
                'title' => 'Einverständnis und Eintritt prüfen',
                'body' => 'Dokumentiere Einverständnis und Nachweis sowie den vereinbarten Eintritt innerhalb der Saison. Bei Minderjährigen muss die zustimmende gesetzliche Vertretung im Antrag vorhanden sein.',
            ],
            [
                'title' => 'Endgültig aufnehmen',
                'body' => 'Nur die berechtigte Aufnahmeaktion legt die Mitgliedschaft an. Prüfe Dubletten, Vertretungen und Rechnungsempfänger. Eine sportliche Zusage allein erstellt kein Mitglied.',
            ],
            [
                'title' => 'Lizenz und Beitrag abschliessen',
                'body' => 'Bearbeite Verband/Lizenz separat mit erforderlichem Nachweis oder bestätigtem Nichtbedarf. Danach gib den Beitragsentscheid frei und nutze die bestehende Einzel- oder Saisonberechnung.',
            ],
        ],
        'notes' => [
            'Die Verbandsanmeldung erfolgt manuell; eine lokale Lizenzbestätigung sendet keine Anmeldung an den SFV. Datenschutz-Zustimmung im Formular ersetzt nicht das Aufnahme-Einverständnis.',
            'Technische Leitung erhält keine pauschalen Aufnahme- oder Rechnungsrechte. Änderungen an Identität oder Vertretung können bisherige Empfehlungen und Einverständnisse entwerten.',
        ],
    ],
    'admission_contributions' => [
        'title' => 'Eintrittsbeitrag und saisonbezogene Reduktionen festlegen',
        'intro' => 'Eintrittsregeln und genehmigte Einzelentscheide bestimmen neue Beitragsberechnungen; bestehende Rechnungen werden nicht still angepasst.',
        'steps' => [
            [
                'title' => 'Saisonregel prüfen',
                'body' => 'Öffne die Einstellungen zu Eintrittsbeiträgen unter Beiträge oder Mitgliederanmeldungen. Prüfe Stichtag, Prozentsatz und die Behandlung des Familienrabatts. Ohne gepflegten Stichtag gilt keine erfundene Halbjahresreduktion.',
            ],
            [
                'title' => 'Einzelentscheid dokumentieren',
                'body' => 'Prüfe Mitglied, Saison und vereinbarten Eintritt. Nutze Standardregel, ausdrücklichen Prozentsatz, Fixbetrag oder begründete Kooperation mit benanntem Partner. Kontrolliere den erforderlichen Lizenzstand und deine Freigaberechte.',
            ],
            [
                'title' => 'Berechnung vergleichen',
                'body' => 'Prüfe die genehmigte Vorschau und nutze den bestehenden Beitragsdialog. Bei null Franken wird der Entscheid dokumentiert und keine Nullrechnung erzeugt. Spätere Regeländerungen schreiben einen bestehenden Entwurf nicht um.',
            ],
        ],
        'notes' => [
            'Der vereinbarte Eintritt bestimmt die Reduktion, nicht der spätere Lizenzbearbeitungstag. Eine Kooperationsbefreiung ist keine dauerhafte Freimitgliedschaft.',
            'Beitragsfreigabe, Rechnungserstellung und Buchhaltungsübertragung bleiben getrennt. Bestehende Beträge oder Rechnungsmerkmale nicht zur Umgehung der Prüfung ändern.',
        ],
    ],
    'registration_list' => [
        'title' => 'Kompakte Anmeldungsaktionen und Prozessfilter nutzen',
        'intro' => 'Anmeldestatus, Aufnahmeschritt und Lizenzstatus sind getrennte Filter und Entscheidungen.',
        'steps' => [
            [
                'title' => 'Antrag öffnen',
                'body' => 'Öffne Mitgliederanmeldungen. Ein Klick auf Vor- oder Nachname zeigt Details; Aufnahme ansehen/bearbeiten öffnet den geführten Prozess. Neue Anträge erfasst du über Anmeldung erfassen.',
            ],
            [
                'title' => 'Weitere Aktionen wählen',
                'body' => 'Nutze das Drei-Punkte-Menü für berechtigte Stammdaten-, Aufnahme-, Zugangs-, Kommunikations- und Dokumentenaktionen. Aufnahmeprozess und Eintrittsbeiträge findest du unter Einstellungen.',
            ],
            [
                'title' => 'Filter bewusst kombinieren',
                'body' => 'Kombiniere Anmeldestatus-Reiter, Aufnahmeschritt, Lizenzstatus, Mannschaft/Saison und Suche. Die Zahlen an den Prozesswerten sind Vereinstotale, keine Trefferzahl deiner aktuellen Suche. Bei unerwarteten Ergebnissen prüfe gespeicherte Filter.',
            ],
        ],
        'notes' => [
            'In der App sind abgeschlossene Anmeldungen standardmässig ausgeblendet; die angebotene Suchoption schliesst sie ausdrücklich ein. Das ist keine Löschung oder Änderung der Detailrechte.',
            'Ein umgruppierter Menüeintrag erteilt keine neuen Rechte. Aufnahme und Lizenz nicht über einen allgemeinen Statuswechsel umgehen.',
        ],
    ],
    'ai_management' => [
        'title' => 'KI-Funktionsrechte, Vereinsprojekte und Wissensspeicher verwalten',
        'intro' => 'Plattformfreigabe und Vereinsrichtlinie wirken zusätzlich zu den bestehenden Fachrechten.',
        'steps' => [
            [
                'title' => 'Plattformvorgaben prüfen',
                'body' => 'Öffne als Plattformberechtigter die KI-Verwaltung. Prüfe Freigabe und Datenschutz je Funktion sowie das konkrete Vereinsprojekt. Ein anderer Verein oder ein globaler Schlüssel ist kein stiller Ersatz.',
            ],
            [
                'title' => 'Vereinsrichtlinie festlegen',
                'body' => 'Öffne als berechtigter Vereinsadmin die KI-Einstellungen. Wähle je Funktion gesperrt, bisherige Rechte, alle fachlich Berechtigten oder ausgewählte Rollen. Prüfe die Auswahl und speichere gegen den aktuellen Stand.',
            ],
            [
                'title' => 'Verbindung und Speicher kontrollieren',
                'body' => 'Prüfe Projektverifikation, Budget und passende Wissensspeicherbindung. Bestehende Speicher werden nicht durch blosses Anzeigen neu hochgeladen oder indexiert. Dokumentverwaltung benötigt ihr eigenes KI-Recht und die fachliche Berechtigung.',
            ],
        ],
        'notes' => [
            'Die 13 Bereiche umfassen Beleganalyse, Trainingsplan, Assistent, Übersetzung und vier Chat-Textaktionen, Menüimport/-bild, Supporthilfe, Importzuordnung und Wissensverwaltung. Importzuordnung bleibt Plattformrecht.',
            'Bestehende fehlende Richtlinien verwenden den dokumentierten bisherigen Betrieb. Notstopp und frische Rollenprüfung bleiben wirksam; eine neue Richtlinie umgeht keine Fachrechte.',
        ],
    ],
    'ai_costs' => [
        'title' => 'KI-Istkosten, Tarif und Rechnungsvorschau unterscheiden',
        'intro' => 'Token-Schätzungen, tatsächliche Anbieter-Monatskosten und eine freigegebene Weiterverrechnung sind unterschiedliche Nachweise.',
        'steps' => [
            [
                'title' => 'Kostenquelle einrichten',
                'body' => 'Prüfe in der Plattform-KI-Verwaltung den separaten Organisations-Adminzugang und die Projektzuordnung. Hinterlege Zugangsdaten nur im geschützten Formular. Ein Inferenzschlüssel ersetzt keinen Kosten-Adminzugang.',
            ],
            [
                'title' => 'Monatsstand prüfen',
                'body' => 'Prüfe Monat, Projekt und Anbieterbeleg. Laufende Monate sind vorläufig. Funktionsaufteilungen anhand Tokens bleiben Schätzungen; gemeinsame Projekte dürfen nicht je Umgebung vollständig verrechnet werden.',
            ],
            [
                'title' => 'Tarif und Vorschau kontrollieren',
                'body' => 'Prüfe die Vereins-Tarifversion, Aufschlag, Inklusivbetrag sowie expliziten Wechselkurs mit Quelle. 200 Prozent Aufschlag bedeutet Kosten mal drei. Monatsabschluss und Vorschau benötigen die verlangten vollständigen Nachweise.',
            ],
        ],
        'notes' => [
            'Ohne Adminzugang werden keine tatsächlichen Organisationskosten abgerufen. Unklare Reservierungen und Altnutzung bleiben gesondert ausgewiesen; keine Schätzwerte als bestätigte Rechnung ausgeben.',
            'Eine ERPNext-Übergabe benötigt eigene Konfiguration und Freigabe und erzeugt nur einen Entwurf. Vorschau ist keine finale Rechnung, kein Versand und keine Zahlung.',
        ],
    ],
    'accounting_integrations' => [
        'title' => 'Zentrale Bexio- und ERPNext-Referenzen prüfen',
        'intro' => 'Die Integrationsplattform zeigt vereinsgebundene Referenzen auf bestehende Buchhaltungsanbindungen, ohne deren Zugangsdaten zu kopieren.',
        'steps' => [
            [
                'title' => 'Vereinsbindung kontrollieren',
                'body' => 'Öffne als berechtigter Plattformbenutzer die Buchhaltungsintegrationen und wähle den Zielverein. Prüfe Anbieter und angezeigte Firmenbindung. ClubUnios eigenes ERPNext gehört zum separaten Plattformkontext.',
            ],
            [
                'title' => 'Konfigurationsstatus lesen',
                'body' => 'Unterscheide lokal gültige Konfiguration von einer echten Anbieter-Verbindungsprüfung. Eine übernommene Referenz ist keine neue OAuth-Anmeldung und kein zusätzlicher Synchronisationsweg.',
            ],
            [
                'title' => 'Transfer gezielt prüfen',
                'body' => 'Nutze vor einer ausdrücklich freigegebenen Rechnungsübertragung die vorhandene Vorschau und Empfänger-/Positionsprüfung. Bei geänderter Firmenbindung oder neuer OAuth-Verbindung kläre die Referenz mit der Administration.',
            ],
        ],
        'notes' => [
            'Die Referenz aktiviert keine automatische Rechnungserzeugung, Übertragung oder Onlinezahlung. Bestehende Firmenpins und Schreibfreigaben bleiben massgeblich.',
            'Tokens nicht in neue Vereine kopieren oder aus alten Sicherungen zurücksetzen. Eine Konfigurationsanzeige ist kein Nachweis einer aktuellen Liveverbindung.',
        ],
    ],
    'invoice_assistant' => [
        'title' => 'Rechnungsassistent und einzelne Bexio-Entwürfe verwenden',
        'intro' => 'Der Assistent unterstützt die Beitrags- und Rechnungsprüfung; jede neue Rechnung beziehungsweise Übertragung bleibt ein bewusster Einzelentscheid.',
        'steps' => [
            [
                'title' => 'Prüfumfang auswählen',
                'body' => 'Öffne den vorhandenen Assistenten im berechtigten Vereinskontext und prüfe Saison, Beitragslücken und Ausnahmen. Lies bestehende Rechnungen und offene Prüfgründe vor einer neuen Anlage.',
            ],
            [
                'title' => 'Entwurf kontrollieren',
                'body' => 'Prüfe Mitglied, Empfänger, Beitragsfreigabe, Positionen, Rabatt und Endbetrag. Bestätige nur den angebotenen Einzelentwurf. Unklare Zuordnung nicht durch eine zusätzliche Rechnung umgehen.',
            ],
            [
                'title' => 'Übertragung abgleichen',
                'body' => 'Nutze eine Bexio-Übertragung nur bei ausdrücklich freigegebenem Verein und passender Firma. Prüfe den vollständigen Empfänger-, Positions- und Betragsabgleich. Bei unklarem Ergebnis zuerst den vorhandenen Transfer nachlesen, statt nochmals anzulegen.',
            ],
        ],
        'notes' => [
            'Eine freigegebene Einzelanlage in Bexio erstellt einen Entwurf, keine ausgegebene Rechnung, Nachricht oder Zahlung. Lokale Freigabe ist kein allgemeiner Provider-Schreibzugang.',
            'Vorhandene Buchhaltungs-/Rechnungsbindungen, Transferjournal und Versandsperren bleiben wirksam. Eine technische Wiederholung ist kein Auftrag für einen zweiten Provider-POST.',
        ],
    ],
    'payment_setup' => [
        'title' => 'Zahlungsverbindungen und Sandbox-Routing prüfen',
        'intro' => 'Zahlungsanbieter, konkretes Konto, Verwendungszweck und Freigabe werden getrennt konfiguriert.',
        'steps' => [
            [
                'title' => 'Verbindung auswählen',
                'body' => 'Öffne die berechtigte Integrationsverwaltung und prüfe Zielverein, Anbieter, Konto sowie Sandbox-Kennzeichnung. Nutze nur die vorgesehenen verschlüsselten Formulare für Zugangsdaten.',
            ],
            [
                'title' => 'Verwendungszweck prüfen',
                'body' => 'Kontrolliere das angebotene Routing für Standard, Mitgliederbeiträge, allgemeine Rechnungen und Sponsorenlauf. Unterscheide aus, eigene Verbindung und ausdrücklich geerbten Standard. Ein gespeicherter Anbietername allein genügt nicht.',
            ],
            [
                'title' => 'Test und Ergebnis vergleichen',
                'body' => 'Starte nur einen ausdrücklich freigegebenen Sandbox- oder Simulationsablauf. Prüfe gespeicherten Versuch und den bestätigten Anbieterstatus; Browserrückkehr allein bestätigt keinen Zahlungseingang.',
            ],
        ],
        'notes' => [
            'Sandbox-Transporte für Stripe, SumUp und Saferpay sind keine PROD-Zahlungsfreigabe. Zurückgestellte Anbieter und Sponsorenlauf-Abläufe werden durch eine Routingeinstellung nicht automatisch ausführbar.',
            'Deaktivierte Konten sperren neue Versuche. Bestehende Versuche wechseln ihren Anbieter nicht still; echte Zahlungen bleiben ohne gesonderte Freigabe ausgeschlossen.',
        ],
    ],
    'clubhouse_menu_images' => [
        'title' => 'KI-Menübild erzeugen, prüfen und bewusst übernehmen',
        'intro' => 'Die Bildaktion erzeugt eine private Vorschau für eine gespeicherte strukturierte Menükarte.',
        'steps' => [
            [
                'title' => 'Gericht und Auftrag wählen',
                'body' => 'Öffne die berechtigte Menükarte und Menübild mit KI erstellen. Wähle das Gericht, ergänze bei Bedarf Darstellungswünsche und lies den Kostenhinweis vor der ausdrücklichen Bestätigung.',
            ],
            [
                'title' => 'Vorschau prüfen',
                'body' => 'Prüfe das erzeugte Bild fachlich und entscheide Übernehmen oder Verwerfen. Ein KI-Bild ist eine Illustration, kein Nachweis der tatsächlich servierten Speise oder ihrer Allergene.',
            ],
            [
                'title' => 'Entwurf und Kanal kontrollieren',
                'body' => 'Übernehmen aktualisiert nur den Entwurf. Prüfe Tagesangebot und Bild im Clubhaus-Bildschirm und veröffentliche die passende gültige Kanalversion ausdrücklich, bevor sie öffentlich erscheinen soll.',
            ],
        ],
        'notes' => [
            'Vereins-KI, Datenschutzfreigabe, Budget, Rollenrichtlinie und Menürechte sind Voraussetzung. Ein unklarer Bildauftrag wird nicht automatisch kostenpflichtig wiederholt.',
            'Spätere Entwurfsänderungen ersetzen bestehende Publikationssnapshots nicht. Keine privaten Bildpfade oder Vorschauzugänge weitergeben.',
        ],
    ],
    'clubhouse_screen' => [
        'title' => 'Clubhaus-Bildschirm und Menükanäle veröffentlichen',
        'intro' => 'Der Clubhaus-Bildschirm zeigt freigegebene Angebote und Menüs im eigenen Signage-Kanal.',
        'steps' => [
            [
                'title' => 'Vorschau öffnen',
                'body' => 'Öffne Clubhaus → Clubhaus-Bildschirm und prüfe Datum sowie Sprache. Eine angebotene Entwurfsvorschau ist nur für berechtigte Redakteure sichtbar und noch keine öffentliche Freigabe.',
            ],
            [
                'title' => 'Inhalte kontrollieren',
                'body' => 'Prüfe Tagesangebot, Preis, Foto und geordnete Sponsoren mit ihrer Gültigkeit. Pflege benötigte Sprachvarianten. Kontrolliere ausverkaufte Artikel und fehlende Angaben vor der Publikation.',
            ],
            [
                'title' => 'Signage gezielt freigeben',
                'body' => 'Veröffentliche die gültige Menüversion für signage und prüfe den angebotenen öffentlichen Player. Die öffentliche Signage-Freigabe des Vereins muss aktiv sein. Web- und App-Veröffentlichungen werden getrennt gepflegt.',
            ],
        ],
        'notes' => [
            'Ein gespeicherter Entwurf oder eine App-Menüfreigabe veröffentlicht keine Signage-Karte. Nach Änderungen ist eine erneute Kanalpublikation erforderlich.',
            'Fotos und KI-Illustrationen werden bewusst gewählt; beim Anzeigen entsteht kein automatischer KI-Auftrag. Prüfe die öffentliche Ansicht auch an spielfreien Tagen.',
        ],
    ],
    'expense_review_accounting' => [
        'title' => 'Spesenfreigabe und Buchhaltungsübergabe prüfen',
        'intro' => 'Belegprüfung, Zahlungsfreigabe und bestätigte Bezahlung sind getrennte Schritte.',
        'steps' => [
            [
                'title' => 'Beleg und Spiel prüfen',
                'body' => 'Vergleiche erkannte SFV-Spielnummer, Datum, Mannschaft und Betrag mit dem Original. Kontrolliere die ergänzte Dressreinigung. Ein offener eigener Schiedsrichterupload kann diesen Schritt im selben Beleg erlauben; offene Uploads müssen vor der Freigabe abgeschlossen sein.',
            ],
            [
                'title' => 'Status bestätigen',
                'body' => 'Prüfe Positionen, Empfänger und aktives Mitgliedskonto. Bei Ablehnung ist eine Begründung von 10 bis 500 Zeichen erforderlich. Unverändert importierte Altpositionen können eine eng begrenzte Bestandsausnahme besitzen; neue oder geänderte Positionen benötigen die reguläre Spielprüfung.',
            ],
            [
                'title' => 'Übergabe nachlesen',
                'body' => 'Bei aktivierter Anbindung erzeugt die Zahlungsfreigabe einen Buchhaltungsauftrag. Bexio erhält einen Lieferantenrechnungsentwurf mit geprüften Anhängen und gegebenenfalls IBAN/Empfängeradresse. ERPNext überträgt Positionen, unterstützt aber noch keinen Datei-Upload. Prüfe Übergabehinweise und den später abgeglichenen Zahlstatus.',
            ],
        ],
        'notes' => [
            'ClubUnio erzeugt keine Zahlungsaufträge. Vollzahlung wird nur bei passendem Betrag und passender Währung übernommen. Bei unklarem Ausgang den bestehenden Auftrag prüfen lassen. Früher freigegebene Belege werden durch Aktivierung nicht automatisch nachübertragen; ältere Apps können noch Prüfvermerke abfragen.',
        ],
    ],
    'team_push_delivery' => [
        'title' => 'Team-Pushnachrichten und Einladungen nachvollziehen',
        'intro' => 'Teamänderungen, Absagen und bestehende Erinnerungen können zusätzliche mobile Nachrichten erzeugen.',
        'steps' => [
            [
                'title' => 'Termin prüfen',
                'body' => 'Öffne den betroffenen Termin und kontrolliere Verein, eigenes Konto oder vertretenes Kind sowie den aktuellen Status.',
            ],
            [
                'title' => 'Gerät prüfen',
                'body' => 'Kontrolliere App-Anmeldung, aktive Gerätesitzung und Benachrichtigungsfreigabe im Betriebssystem. Ohne aktive App-/Gerätebindung entsteht kein Geräteauftrag.',
            ],
            [
                'title' => 'Einladung zuordnen',
                'body' => 'Ein ausgewähltes Vereinsdossier kann eine Einladung für sein Konto und terminberechtigte Vertretungen erhalten. Frei eingetragene Gästennamen haben keine automatische Kontozuordnung.',
            ],
        ],
        'notes' => [
            'Ein Providerauftrag beweist keine Anzeige auf dem Gerät. Abgesagte Termine erhalten keine Erinnerung; stille Hintergrundübernahmen erzeugen keine Erstellungs- oder Änderungsnachrichten.',
        ],
    ],
    'web_social_signin' => [
        'title' => 'Social-Anmeldung im Web verwenden',
        'intro' => 'Die freigegebene Web-Policy unterscheidet Social- und Passwortanmeldungen.',
        'steps' => [
            [
                'title' => 'Einstieg wählen',
                'body' => 'Öffne den offiziellen Plattform- oder Vereinswebzugang und wähle einen angebotenen Anbieter wie Microsoft, Google oder Facebook.',
            ],
            [
                'title' => 'Anmeldung abschliessen',
                'body' => 'Schliesse die tatsächliche Provideranmeldung ab. Auf ausdrücklich freigegebenen Instanzen ist keine zusätzliche ClubUnio-MFA erforderlich. Passwortanmeldungen behalten ihre bisherige MFA-Pflicht.',
            ],
            [
                'title' => 'Zugang prüfen',
                'body' => 'Prüfe Konto, Verein und verfügbare Funktionen. Bei fehlendem Zugang die aktuelle Mitgliedschaft und persönliche Kontozuordnung prüfen lassen. Offene persönliche Erstaktivierungen bleiben erforderlich.',
            ],
        ],
        'notes' => [
            'Die Web-Policy gilt nicht automatisch für native App-Anmeldungen. Ein verknüpftes Social-Konto allein ersetzt keinen aktuellen Providerlogin und erteilt keine neue Rolle.',
        ],
    ],
    'help_and_calendar' => [
        'title' => 'Webhilfe und Kalender-Verschiebevorschau nutzen',
        'intro' => 'Die Hilfe sitzt am rechten Seitenrand; eine verschobene Belegung wird im Zielraster vorgeschaut.',
        'steps' => [
            [
                'title' => 'Hilfe öffnen',
                'body' => 'Öffne das Fragezeichen am rechten Seitenrand und suche nach der benötigten Funktion. Schliesse das Hilfefenster, um zur Arbeit zurückzukehren.',
            ],
            [
                'title' => 'Dialog abschliessen',
                'body' => 'Während eines Verwaltungsdialogs wird das Hilfesymbol ausgeblendet. Schliesse oder bestätige den Dialog bewusst, bevor du die Hilfe wieder öffnest.',
            ],
            [
                'title' => 'Verschiebung prüfen',
                'body' => 'Ziehe eine berechtigte Belegung zum Ziel und kontrolliere Tag, Beginn und Dauer. Beim Randscrollen wird das Ziel neu berechnet. Erst die ausdrückliche Bestätigung übernimmt die Änderung; Escape oder Abbruch verwirft die Vorschau.',
            ],
        ],
        'notes' => [
            'Eine Vorschau ist keine bestätigte Reservation. Bei Konflikten oder inzwischen geänderten Daten den aktuellen Stand neu laden.',
        ],
    ],
    'accounting_contact_changes' => [
        'title' => 'Kontaktänderungen an die Buchhaltung nachvollziehen',
        'intro' => 'Bei eingerichteter Anbindung ist ClubUnio die Quelle für Kontaktänderungen; Rechnungen bleiben im zuständigen Buchhaltungssystem.',
        'steps' => [
            [
                'title' => 'Dossier prüfen',
                'body' => 'Kontrolliere Stammdaten, vollständige Postanschrift, Buchhaltungsreferenz und Rechnungsempfänger. Ein persönlicher Empfänger benötigt eine gültige eigene E-Mail-Adresse.',
            ],
            [
                'title' => 'Änderung speichern',
                'body' => 'Speichere bestätigte Angaben im richtigen Vereinsdossier. Nur eine ausdrücklich eingerichtete Vereinsanbindung verarbeitet daraus Kontaktaufträge; historische Dossiers sind vom automatischen Versand ausgenommen.',
            ],
            [
                'title' => 'Auftrag prüfen',
                'body' => 'Prüfe offene Zuordnungen und Synchronisationshinweise. Bei ungewissem Anbieterergebnis zuerst den bestehenden Auftrag klären, statt einen neuen Kontakt anzulegen.',
            ],
        ],
        'notes' => [
            'Ein Kontaktabgleich ist kein Rechnungsversand oder Zahlung. Bestehende Firmenbindung und Berechtigungen gelten weiterhin. Geplante vollständige ERPNext-Vereinssites sind dadurch nicht als verfügbar freigegeben.',
        ],
    ],
];
