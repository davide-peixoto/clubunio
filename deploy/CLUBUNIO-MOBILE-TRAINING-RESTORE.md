# App: Trainingswiederherstellung und Pushwarnung

DEV-Paket 01.12.2026. Stage und PROD bleiben unveraendert.

Explizites POST planning/events/{event}/restore mit Revision und scope=single.
Nur ABGESAGT wird AKTIV; weitere uebermittelte Terminfelder werden ignoriert.
Frische Sitzung, Mandant, Restore- und Update-Rechte sowie gemeinsamer saveEvent-
Vertrag pruefen Revision, Herkunft und Platzkonflikte atomar. Keine Serien-
Wiederherstellung und keine Aenderung des Wochenplans. CanRestore ist ein
Darstellungshinweis, keine Schreibberechtigung.

App zeigt Wiederherstellen nur bei expliziter Capability und abgesagtem Termin;
Bestaetigung fuer den Einzeltermin, kein automatischer Schreibretry. DE/EN und
alle fuenf lokalen App-Kataloge gepflegt. Alte Backends ohne Capability bleiben
geschlossen. Pushwarnung nutzt MobilePushReady statt des alten Pushflags;
fehlende Warnung bedeutet verfuegbare Anbindung, keine garantierte Zustellung.

Keine DDL, keine Rechte-/Konfigurationsmigration, keine echten Nachrichten.
Gezielter DEV-Rollout mit Hashpins, Sicherung und nativen Rollbackchecks folgt;
physische App- und Browserabnahme bleiben getrennt pendent.
