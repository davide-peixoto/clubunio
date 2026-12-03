<?php

// Public instructions for additional app modules.
return [
    'training' => [
        'title' => 'Ein Training planen und mit dem Trainerteam teilen',
        'intro' => 'Training planen unterstützt die berechtigte Trainingsvorbereitung, gespeicherte Pläne und ausdrücklich übernommene Vorschläge.',
        'steps' => [
            [
                'title' => 'Planer öffnen',
                'body' => 'Öffne Training planen im Modulmenü und wähle eine angebotene Mannschaft. Prüfe vorhandene gespeicherte Trainings, bevor du einen neuen Plan erzeugst.',
            ],
            [
                'title' => 'Vorgaben festlegen',
                'body' => 'Erfasse die angezeigten Trainingsparameter, insbesondere Spielerzahl, Ziel und Rahmenbedingungen. Kontrolliere die Angaben und starte die verfügbare Erstellungsaktion bewusst.',
            ],
            [
                'title' => 'Plan prüfen und bearbeiten',
                'body' => 'Warte auf den geladenen Plan und prüfe Aufbau und Ablauf fachlich. Nutze angebotene Bearbeitung oder Vergleich. Einen Vorschlag übernimmst du nur mit der ausdrücklichen Übernahmeaktion.',
            ],
            [
                'title' => 'Freigabe und PDF verwenden',
                'body' => 'Öffne die angebotene Zusammenarbeit für berechtigte Trainer oder die PDF-Vorschau. Prüfe den aktuellen Planstand vor dem Teilen oder Exportieren.',
            ],
        ],
        'notes' => [
            'KI-Funktionen benötigen eine Vereinsfreigabe und eingerichtete Provider. Ein Vorschlag ist keine automatisch verlässliche Trainingsanweisung.',
            'Nach unklarem Erstellungsstatus zuerst den bestehenden Auftrag prüfen; nicht mehrfach neue kostenpflichtige Anfragen starten.',
        ],
    ],
    'facilities' => [
        'title' => 'Anlagenstatus und Sperren prüfen',
        'intro' => 'Status Anlagen zeigt die im Verein eingerichteten Plätze und ihren aktuellen Status.',
        'steps' => [
            [
                'title' => 'Anlagenstatus öffnen',
                'body' => 'Öffne Status Anlagen aus dem Modulmenü oder die angebotene Statusansicht der Platzbelegung. Prüfe den ausgewählten Verein.',
            ],
            [
                'title' => 'Platzkarte lesen',
                'body' => 'Lies die Karte der betroffenen Anlage und ihre aktuellen Statusangaben und Hinweise. Eine andere Anlage kann einen anderen Status besitzen.',
            ],
            [
                'title' => 'Status berechtigt ändern',
                'body' => 'Wenn dir eine Statusaktion angeboten wird, wähle den passenden eingerichteten Status und prüfe weitere Angaben. Bestätige die Änderung bewusst und kontrolliere den neu geladenen Zustand.',
            ],
            [
                'title' => 'Bei Widersprüchen nachfragen',
                'body' => 'Bei abweichenden Angaben lade die Ansicht erneut. Kläre eine unverständliche Sperre mit der zuständigen Vereinsstelle, statt sie durch eine andere Buchung zu umgehen.',
            ],
        ],
        'notes' => [
            'Statusänderungen benötigen eigene Rechte. Ein sichtbarer Platz ist keine Berechtigung, ihn freizugeben.',
            'Anlagenstatus und eine bestätigte Reservierung sind getrennte Informationen. Prüfe die Vorgaben des Vereins für die tatsächliche Nutzung.',
        ],
    ],
    'challenge' => [
        'title' => 'Vereinschallenge spielen und Rangliste ansehen',
        'intro' => 'Die Vereinschallenge bietet Schießen und Halten. Die Verfügbarkeit richtet sich nach der Freigabe des Vereins.',
        'steps' => [
            [
                'title' => 'Challenge öffnen',
                'body' => 'Öffne Vereinschallenge im Modulmenü, wenn der Einstieg freigegeben ist. Prüfe den angezeigten Verein und die Spieloptionen.',
            ],
            [
                'title' => 'Disziplin und Runde wählen',
                'body' => 'Wähle Penalty schiessen oder Penalty halten. Starte eine Vereinsrunde für eine mögliche Wertung oder Training ohne Wertung.',
            ],
            [
                'title' => 'Zehn Versuche spielen',
                'body' => 'Beim Schießen wählst du die Ecke passend zum Kraftbalken. Beim Halten beobachtest du die Flugrichtung und reagierst rechtzeitig. Folge den eingeblendeten Hinweisen bis zum Rundenende.',
            ],
            [
                'title' => 'Ergebnis prüfen',
                'body' => 'Lies das Rundenergebnis und die Bestätigung einer Ranglistenübertragung. Öffne die Rangliste und wähle die angebotene Disziplin. Bei fehlgeschlagener Übertragung nutze nur die angebotene Ergebnis-Wiederholung.',
            ],
        ],
        'notes' => [
            'Eine lokale Trainingsrunde ist kein automatisch gespeicherter Vereinsranglistenbeitrag. Der angezeigte Speicherstatus bleibt maßgebend.',
            'Eine neue Challenge beziehungsweise ein Ranglisten-Reset ist eine gesonderte Verwaltungsaktion mit weitreichenden Folgen.',
        ],
    ],
    'sponsor_run' => [
        'title' => 'Am Sponsorenlauf teilnehmen und Zusagen verfolgen',
        'intro' => 'Der Sponsorenlauf bündelt freigegebene Anlässe, Teilnehmende und Sponsorzusagen.',
        'steps' => [
            [
                'title' => 'Anlass auswählen',
                'body' => 'Öffne Sponsorenlauf und wähle den freigegebenen Anlass. Prüfe Saison, Datum und die angebotene Ansicht für dich, Mannschaft oder Helfer.',
            ],
            [
                'title' => 'Teilnehmende prüfen',
                'body' => 'Öffne die eigene oder berechtigt vertretene Person. Prüfe Aufgaben und vorhandene Sponsorzusagen. Eltern wählen das richtige Kind bewusst.',
            ],
            [
                'title' => 'Sponsorlink bewusst erzeugen',
                'body' => 'Öffne die angebotene QR-/Teilenansicht. Lies die Namenseinwilligung und erzeuge den Link nur nach ausdrücklicher Bestätigung. Prüfe den Link vor dem Weitergeben.',
            ],
            [
                'title' => 'Runden und Ergebnis kontrollieren',
                'body' => 'Berechtigte Helfer erfassen über die angebotenen Aktionen Runden oder Check-in. Prüfe Entwurf und Vorschau vor einer verbindlichen Freigabe. Rechnungsstatus kann nach Berechtigung eingesehen werden.',
            ],
        ],
        'notes' => [
            'Die Sichtbarkeit eines Anlasses gewährt keine Helfer-, Freigabe- oder Verwaltungsrechte.',
            'Ein öffentlicher Sponsorlink gibt freigegebene Angaben weiter. Private Rechnungs- und Zahlungsaktionen werden dadurch nicht freigeschaltet.',
        ],
    ],
    'registrations' => [
        'title' => 'Mitgliederanmeldungen als berechtigte Stelle prüfen',
        'intro' => 'Anmeldungen ist die berechtigte Bearbeitungsansicht für eingegangene Mitgliedschafts- oder Probetrainingsanfragen.',
        'steps' => [
            [
                'title' => 'Anmeldungen öffnen',
                'body' => 'Öffne Anmeldungen im Modulmenü, wenn verfügbar. Suche den Antrag und prüfe Person, Status und Mannschaft.',
            ],
            [
                'title' => 'Angaben und Anhänge prüfen',
                'body' => 'Öffne die Detailansicht und kontrolliere die freigegebenen Angaben und vorhandenen Anhänge. Lade nur Dokumente, die du für deine Aufgabe benötigst.',
            ],
            [
                'title' => 'Zuweisung oder Statusaktion wählen',
                'body' => 'Nutze die angebotene Bearbeitung, Mannschaftszuweisung oder Statusaktion. Prüfe den angezeigten Umfang und vervollständige die verlangten Angaben vor der Bestätigung.',
            ],
            [
                'title' => 'Neuen Stand kontrollieren',
                'body' => 'Lade den bestätigten Antrag erneut und kontrolliere Status und Zuordnung. Bei einem Konflikt oder unklarem Netzwerkfehler zuerst den aktuellen Stand prüfen.',
            ],
        ],
        'notes' => [
            'Trainer bearbeiten nur freigegebene teambezogene Anmeldungen; allgemeine Aufnahme- und Finanzrechte entstehen daraus nicht.',
            'Akzeptierte Anmeldungen können im Modul Anmeldungen weiter nachvollziehbar bleiben, auch wenn sie unter My Teams nicht mehr erscheinen.',
        ],
    ],
    'approvals' => [
        'title' => 'Pendenzen und Freigaben in der App bearbeiten',
        'intro' => 'Berechtigte Verwaltungsrollen sehen auf Heute die vom Server freigegebenen Pendenzenkacheln.',
        'steps' => [
            [
                'title' => 'Pendenzen auf Heute prüfen',
                'body' => 'Öffne Heute und prüfe die angebotenen Kacheln und Zähler für Änderungsanträge, Anmeldungen, Platzanfragen, Spesen, Bus und Dokumente.',
            ],
            [
                'title' => 'Kategorie öffnen',
                'body' => 'Tippe auf die benötigte Kategorie. Prüfe Liste und Filter, da der Zähler eine Übersicht ist und keinen einzelnen Antrag ersetzt.',
            ],
            [
                'title' => 'Antrag und Nachweise prüfen',
                'body' => 'Öffne den Vorgang, kontrolliere Person oder Ressource, Zeitraum und verfügbare Nachweise. Bei Spesen prüfe Positionen und Übertragungsstatus.',
            ],
            [
                'title' => 'Entscheidung bewusst bestätigen',
                'body' => 'Wähle die angebotene Freigabe-, Ablehnungs- oder Änderungsaktion und ergänze verlangte Angaben. Prüfe anschließend den aktuellen Vorgangsstatus. Nach unklarem Ergebnis zuerst erneut laden.',
            ],
        ],
        'notes' => [
            'Kacheln und Aktionen hängen von konkreten Rechten ab, nicht allein von einer Rollenbezeichnung. Fehlende Kacheln geben keine indirekten Verwaltungsrechte.',
            'Eine Freigabe führt keine echte Bankzahlung aus. Prüfe Auswirkungen vor jeder verbindlichen Entscheidung.',
        ],
    ],
    'getting_started' => [
        'title' => 'Auf Heute und im Menü orientieren',
        'intro' => 'Die Startansicht zeigt relevante Module, nächste Termine und berechtigte Aufgaben, ohne alle Funktionen doppelt anzuzeigen.',
        'steps' => [
            [
                'title' => 'Konto und Verein prüfen',
                'body' => 'Lies den Vereinsnamen im Kopf und kontrolliere bei Bedarf das Profil. Wechsle vor der Bearbeitung zum beabsichtigten Verein.',
            ],
            [
                'title' => 'Wichtige Module öffnen',
                'body' => 'Nutze unten Spesen, Mitglieder, den mittleren Chatbutton und Termine, soweit freigegeben. Weitere Module erreichst du über das Menü.',
            ],
            [
                'title' => 'Nächste Termine ansehen',
                'body' => 'Öffne auf Heute einen nächsten Termin und prüfe die eigene oder vertretene Person. Rückmeldungen erfolgen im jeweiligen Termin.',
            ],
            [
                'title' => 'Erste Schritte und Hilfe nutzen',
                'body' => 'Nutze angebotene Erste-Schritte-Aufgaben für deine Rolle. Wenn eine Bedienung unklar bleibt, öffne Hilfe & Support und suche die passende Anleitung.',
            ],
        ],
        'notes' => [
            'Nicht jedes Konto sieht dieselben Module oder Aufgaben. Der Server entscheidet anhand der Vereinsfreigabe und persönlichen Rechte.',
            'Eine Einführung vergibt keine Berechtigungen und führt fachliche Änderungen nicht ohne deine ausdrückliche Aktion aus.',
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
            'Ein Rechnungsempfänger erhält dadurch kein Login und kein Zugriffsrecht auf das Kinderprofil. Elternzugriff hängt zusätzlich von geprüfter Zuordnung und der geltenden Altersregel ab.',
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
    'sports_facility_sections' => [
        'title' => 'Sportanlage: Status und Platzreservationen getrennt nutzen',
        'intro' => 'Sportanlage bündelt zwei unabhängig freigegebene Bereiche.',
        'steps' => [
            [
                'title' => 'Sportanlage öffnen',
                'body' => 'Öffne Sportanlage im Modulmenü. Prüfe, ob Anlagenstatus, Platzreservationen oder beide Bereiche für dich angeboten werden.',
            ],
            [
                'title' => 'Status lesen',
                'body' => 'Wähle Anlagenstatus für aktuelle Sperren und Hinweise. Ein freier Status ersetzt keine Reservation; prüfe für eine Buchung zusätzlich den Kalender.',
            ],
            [
                'title' => 'Reservation prüfen',
                'body' => 'Öffne Platzreservationen und prüfe Kalender beziehungsweise Liste. Unterscheide ausstehende Anfragen von genehmigten Buchungen. Der Pendenzeneinstieg führt direkt zu den offenen Anfragen.',
            ],
        ],
        'notes' => [
            'Ein Fehler im Statusbereich bedeutet nicht automatisch einen Fehler im Reservationsbereich. Prüfe den anderen Bereich separat.',
            'Fehlen beide Bereiche, kläre Profil und Freigabe mit der Vereinsadministration. Die neue gemeinsame Navigation benötigt einen passenden App-Build.',
        ],
    ],
    'support_updates' => [
        'title' => 'Supportdiagnose und App-Updatehinweis verwenden',
        'intro' => 'Neue App-Versionen können einem Ticket technische Diagnose beilegen und einen verfügbaren Updatehinweis anzeigen.',
        'steps' => [
            [
                'title' => 'Hilfe durchsuchen',
                'body' => 'Öffne Hilfe und Support und suche zuerst nach Funktion oder Fehlermeldung. Wähle App oder Webverwaltung passend zum betroffenen Ablauf.',
            ],
            [
                'title' => 'Ticket mit Diagnose prüfen',
                'body' => 'Beschreibe Verein, Zeitpunkt, Schritte und erwartetes Ergebnis. Prüfe vor dem Absenden die angebotene Diagnoseoption; sie ist standardmässig aktiv und kann abgewählt werden.',
            ],
            [
                'title' => 'Update bewusst öffnen',
                'body' => 'Wenn ein Updatebanner erscheint, öffne den angebotenen Store- oder TestFlight-Link bewusst und prüfe die passende App. Nach der Installation wiederhole die betroffene Bedienung.',
            ],
        ],
        'notes' => [
            'Diagnose enthält bereinigte technische Ereignisse und Geräte-/Versionsangaben, keine Passwörter oder Nachrichteninhalte. Ergänze auch im Ticket keine Zugangsdaten.',
            'Ohne tatsächlich hinterlegte Veröffentlichung erscheint kein Updatebanner. Der Hinweis ist kein Zwangsupdate; Formular und Banner benötigen einen passenden nativen Build.',
        ],
    ],
];
