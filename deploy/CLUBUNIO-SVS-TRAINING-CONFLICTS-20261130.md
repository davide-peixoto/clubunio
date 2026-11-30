# SV Sissach: konfliktfreie Aussenplatz-Winterplanung, 30.11.2026

Auftrag: Trainingskonflikte auf Stage und PROD beheben. Betreiber erlaubt Drittel/Viertel, verlangt Hallentermine unveraendert. Deshalb nur aktive Winter-Wocheneinheiten der aktuellen Saison2026/2027 und aktuell sichtbaren Anlagenvariante auf Platzcodes H/K/T. Keine Zeit-/Tag-/Team-/Platzwechsel, Hallenstatusfreigabe oder Hallenaufteilung.

## Ergebnis

PROD sv-sissach und Stage sv-sissach-refresh: jeweils37 neue Teilflaechenzuordnungen, davon14 Haelften,15 Drittel und8 Viertel. Zwei alleinige Kunstrasen-Einheiten bleiben ganzer Platz. Stage sv-sissach war mit seiner bestehenden sichtbaren Winterbelegung bereits konfliktfrei und bleibt unveraendert.

Je PROD/Stage-Refresh wurden1192 Aussenplatz-Trainingsvorkommen vom30.11.2026 bis30.06.2027 gegen alle aktuell gespeicherten Spiele, Ausnahmen, Anfragen und Sperren geprueft:0 Konflikte. Stage sv-sissach:61 Vorkommen,0 Konflikte. Gilt fuer den geprueften Datenstand und aktuellen Winterplan; neue Spiele, Sperren, Zeiten oder ein Periodenwechsel benoetigen neue Pruefung.

Hallen bewusst ausgenommen: aktuelle Woche je10 Hallentrainings mit14 bestehenden Konfliktreferenzen. Es fehlen Verfuegbarkeitsdaten; dienstags gibt es ausserdem Doppelbelegungen. Diese wurden auf ausdruecklichen Wunsch weder ausgeblendet noch durch fingierte Freigaben/Teilflaechen beseitigt. Ganzheitlich konfliktfreie Hallenplanung ist damit keine behauptete Abnahme.

## Verfahren und Schutz

Operatorwerkzeug deploy/allocate-svs-training-areas.php. Feste Stage-/PROD-Ziele und SV-Sissach-Mandanten, expliziter bestehender Akteur per CLUBUNIO_TRAINING_ACTOR. Gleiche Feld-/Wochentagsgruppen, halb offene Zeitintervalle und zusammenhaengende Ueberschneidungskomponenten. Maximale Gleichzeitigkeit bestimmt die groesstmoegliche gleichmaessige Partition:2 Haelften,3 Drittel oder4 Viertel. Deterministische Intervallfaerbung anhand vorhandener Geometrien; weder neue Flaechen noch versteckte Ueberbuchung. Mehr als vier Einheiten oder abweichende vorhandene Zuordnungen stoppen zur ausdruecklichen Pruefung.

Speicherung ueber ContributionTrainingService::save mit normalen Rechten, Mandanten-/Zeilenlock, Revisionskontrolle und object_changes. Nur area_id, revision und updated_at duerfen sich aendern. Gesamter Bestand an Trainingszeilen vor/nach verglichen: alle Zeiten, Tage, Teams, Perioden, Anlagen, Garderoben, Varianten, Aktivstatus und Hallen unveraendert. Spiele, konkrete Teamtermine, Buchungen/Sperren/Ausnahmen, Teilflaechen, Konten und Dokumentvorlagen per Fingerprint erhalten.

Zwei frische Vollsicherungen auf isolierte Kopien restauriert; positive Anlage und Wiederholung dort erfolgreich. Wiederholung0 Aenderungen. Beide Kalender wurden anschliessend unter Runtime-Bedingungen erneut geprueft. Veralteter Previewhash wird vor Writes zurueckgewiesen. Live pro Umgebung atomar nach Previewhash mit privater verschluesselter Vorhersicherung, fsync und erfolgreichem Decrypt-Readback. Normale eingeschraenkte Runtime-DB-Rolle beibehalten, keine Rechtevergabe. HTTP/Mail/Queues gegen ausgehende Aktionen gesperrt; keine Benachrichtigungen oder Providerjobs.

PROD-Schema sowie migration_control.svs_state/svs_runs vor/nach identisch. Lokale area_id-Zuordnungen werden nicht als PHPMaker-Quellwerte in die Baseline geschrieben. Einseitiger Delta-Abgleich behaelt lokale Felder bei unveraendertem Quellfeld; spaetere Quell-Zeitaenderungen muessen erneut auf Raumkonflikte geprueft werden. Kein neuer Automatismus, der Zeiten still umplant.

## API, Betrieb und Rueckweg

App-Pitch-Kalender aktuelle Woche: je PROD/Stage-Refresh HTTP200,39 Aussenplatztrainings und0 Aussenplatzkonflikte;10 Hallentermine/14 Konfliktreferenzen unveraendert. Stage sv-sissach HTTP200,2 sichtbare Aussenplatztrainings,0 Konflikte. Vorhandene DE/EN-Teilflaechenlabels/Vertraege werden weiterverwendet; keine neuen UI-Texte und kein nativer Neubau erforderlich.

Private Akte: /root/clubunio-training-conflicts-20261130, mit Vollsicherungen, verschluesselten Vorherbildern, Preview-/Labor-/Wiederholungs-/Liveberichten und Fingerprints. Nachweissicherung vor Entfernung nur der zwei eigenen Pruefdatenbanken und temporaeren Lab-Verbindung. Keine Dumps, Laufzeitdateien oder Zugangsdaten im Repository. Kein Stage-/PROD-Code-/Ref-Push oder Sicherheitsrollback.

Migrationsplan: reine lokale Datenkorrektur, keine DDL, Vertrags- oder Baselineaenderung. Rueckweg ausschliesslich gezielt nach Vergleich aktueller IDs/Revisionen und spaeterer Aenderungen anhand des verschluesselten Vorherbilds. Nicht pauschal ganze Datenbanken zurueckspielen oder inzwischen genutzte Teilflaechen loeschen.