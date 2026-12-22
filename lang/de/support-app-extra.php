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
        'title' => 'Anmeldungen suchen und Aufnahmestand prüfen',
        'intro' => 'Das App-Modul zeigt berechtigte Mitgliedschafts- und Probetrainingsanträge; Aufnahme, Lizenz und Beitrag bleiben getrennt.',
        'steps' => [
            [
                'title' => 'Anmeldungen öffnen',
                'body' => 'Öffne Anmeldungen im richtigen Verein und prüfe Mannschaft sowie Filter. Abgeschlossene Anmeldungen sind standardmässig ausgeblendet; schliesse sie bei Bedarf über die angebotene Suchoption ein.',
            ],
            [
                'title' => 'Details kontrollieren',
                'body' => 'Öffne den Antrag und prüfe die freigegebenen Angaben, Nachweise und den Aufnahmestand. Ein gespeicherter Antrag oder positives Trainerfeedback ist noch keine endgültige Vereinsaufnahme.',
            ],
            [
                'title' => 'Berechtigte Aktion verwenden',
                'body' => 'Nutze nur angebotene Bearbeitungs-, Zuordnungs- und Prozessaktionen. Für die vollständige geführte Aufnahme verwende bei Bedarf die Webverwaltung. Lade nach Konflikten den aktuellen Stand.',
            ],
        ],
        'notes' => [
            'Trainer sehen nur die erlaubten teambezogenen Angaben. Private Vertretungs-, Ausweis- oder Finanzdaten werden dadurch nicht freigegeben.',
            'Der Suchschalter löscht keine abgeschlossenen Anträge und benötigt einen passenden App-Build. Der allgemeine Statuswechsel umgeht keine Aufnahme-/Lizenzrechte.',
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
    'shared_expense_receipts' => [
        'title' => 'E-Mail-Inhalte, PDF und Bilder als Spesenbelege teilen',
        'intro' => 'Ein passender App-Build bietet einen Teilen-Assistenten für ausdrücklich übergebene Inhalte; es wird kein Postfach gelesen.',
        'steps' => [
            [
                'title' => 'Inhalt an ClubUnio teilen',
                'body' => 'Teile PDF, Bild oder verfügbaren Mailtext an die App. Auf iOS merkt die Erweiterung den Eingang vor; öffne danach die Haupt-App selbst. Falls Apple Mail keinen Text teilt, nutze Textkopie oder Drucken → PDF-Vorschau → Teilen.',
            ],
            [
                'title' => 'Verein und Beleg wählen',
                'body' => 'Prüfe Konto und Verein, bevor du hochlädst. Wähle einen vorhandenen offenen oder einen neuen Spesenbeleg. Bei einem Kontextwechsel übernimm keine Quellen aus einem anderen Konto oder Verein.',
            ],
            [
                'title' => 'Vorschläge und Dateien prüfen',
                'body' => 'Kontrolliere Betrag, Datum, Spiel und jede Datei. Ordne jede Quelle ausdrücklich einer Position zu; Schiedsrichter- und Dresswäschepositionen benötigen Spielzuordnung oder begründete Ausnahme. Prüfe nach dem Speichern den bestehenden Beleg vor einer Wiederholung.',
            ],
        ],
        'notes' => [
            'Geteilte Absenderangaben und Analysewerte sind unbestätigte Vorschläge. Eine E-Mail ohne Anhang kann aus sichtbarem Text als PDF übernommen werden; geteilte URLs werden nicht abgerufen.',
            'KI-Analyse benötigt gesonderte Freigabe und Budget. Teilen speichert beziehungsweise bereitet Belege vor, erteilt aber keine Freigabe oder Auszahlung. iOS-Signierung und Geräteabnahme sind separate Voraussetzungen.',
        ],
    ],
    'invoice_payment_tests' => [
        'title' => 'Zahlungshinweise und freigegebene Test-Checkouts verstehen',
        'intro' => 'Eine angebotene Zahlungsaktion hängt von Rechnung, offenem Betrag, Vereinsfreigabe und konkreter Anbieterbindung ab.',
        'steps' => [
            [
                'title' => 'Rechnung kontrollieren',
                'body' => 'Öffne die richtige Rechnung und prüfe Empfänger und offenen Betrag. Fehlt eine Zahlungsaktion, nutze keine fremden Links oder Zahlungswege als Ersatz.',
            ],
            [
                'title' => 'Testkennzeichnung lesen',
                'body' => 'Lies vor einem freigegebenen Test die Kennzeichnung als Simulation oder Sandbox. Verwende ausschliesslich die ausdrücklich vorgesehenen Testdaten. Eine Simulation führt keine echte Zahlung oder Rechnungsbuchung aus.',
            ],
            [
                'title' => 'Rückkehr und Status prüfen',
                'body' => 'Kehre nach dem Test zur App zurück und lade den aktuellen Status. Ein Rücksprung aus dem Browser allein ist kein Zahlungsnachweis. Bei unklarem Ergebnis zuerst den vorhandenen Versuch prüfen, statt einen zweiten zu starten.',
            ],
        ],
        'notes' => [
            'Sandbox- und Simulationsabläufe sind keine Freigabe für echte Zahlungen. PROD-Onlinezahlungen werden durch die vorhandene Testimplementierung nicht automatisch aktiviert.',
            'Ein laufender Versuch wechselt nicht still den Anbieter. App-Build, Modulrechte und Kontofreigabe sind zusätzliche Voraussetzungen.',
        ],
    ],
    'federation_status' => [
        'title' => 'SFV-Status und automatische Spielübernahme prüfen',
        'intro' => 'Bekannte Verbandsspiele können bei freigegebener Mannschaftsautomatik bis zum Ende der aktiven Saison übernommen werden.',
        'steps' => [
            [
                'title' => 'Mannschaft und SFV-Status öffnen',
                'body' => 'Öffne Teamplanung und den angebotenen Reiter SFV-Status. Prüfe Mannschaft und Saison und starte bei Bedarf mit Alle.',
            ],
            [
                'title' => 'Übernahmestand lesen',
                'body' => 'Unterscheide übernommen, entfernten Termin, wartende Automatik, manuellen Ablauf und Prüfhinweis. Wartend ist noch kein erfolgreich angelegter Termin. Fehlende definitive Anspielzeiten müssen geklärt werden.',
            ],
            [
                'title' => 'Manuelle Aktion gezielt verwenden',
                'body' => 'Bei Teams ohne Automatik nutze nur den angebotenen manuellen Übernahmeschritt. Bei aktiver Automatik starte keine parallele Handanlage für wartende Zeilen. Kontrolliere den tatsächlich angelegten Kalendereintrag.',
            ],
        ],
        'notes' => [
            'Bekannte Spiele bis Saisonende bedeuten keine Garantie für noch nicht gelieferte Verbandsspiele. Trainingstermine behalten ihren gesonderten Planungshorizont.',
            'Der neue Statusreiter benötigt einen passenden App-Build. Manuelle Änderungen und entfernte Termine bleiben geschützt; ein Prüfhinweis ist keine Platzreservation.',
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
];
