# Freigegebener Stage-/PROD-Nachzug

02.12.2026: Benutzer hat nach dem eigenstaendigen DEV-Abschluss ausdruecklich
alle offenen ClubUnio-Builds/Migrationen fuer Stage und anschliessend PROD
freigegeben. Aeltere DEV-only-Abschnitte bleiben historische Nachweise, keine
neue Rueckfrage. Keine Storefreigabe, Bankzahlungen oder erfundenen Fachdaten.

Zielinventur: Stage297 Tabellen,17 fehlende Migrationen; PROD278 Tabellen,
21 fehlende Migrationen gegen DEV. Beide Ziele individuell verschluesselt
vollgesichert, entschluesselt/Archiv gelesen, real in isolierte Datenbank
wiederhergestellt und neue DDL dort angewandt. Anschliessend jede Ziel-DDL
auf der echten Instanz mit ROLLBACK geprobt. Eine erste PROD-Probe traf auf
laufende Mandantensperre und rollte komplett zurueck; Wiederholung erfolgreich.

Kanonische Quellen werden ueber die gemeinsame Git-Basis mit den nativen
Varianten zusammengefuehrt, Konflikte explizit geprueft. Bestehende instanz-
spezifische Konfigurationsquellen und Kampagnen-Mailtransport bleiben erhalten.
Neue Standardwerte werden mit bestehendem Cache vereinigt; Datenbank, Auth,
Sitzung, Integrationen, Push, SMTP und Credentials bleiben erhalten. Neue
Vereinsfunktionen erhalten nur die lokal ermittelten Mandanten-IDs. Keine
DEV-ID, kein DEV-Env und keine DEV-Datenbankkopie auf einem Liveziel.

Monitoring-Defaults jetzt an die eigene Umgebung gebunden, statt nach spaeterem
Cacheaufbau versehentlich DEV-Quelle/Datenbank zu verwenden. Ein eigener
18-Assertions-Test deckt DEV/Stage/PROD ab. Role-MFA-Code faellt bei fehlender
separater Providerabnahme weiter auf den bestehenden starken Loginvertrag
zurueck; das neue Rollenflag wird nicht aus DEV uebernommen. Remote-Bexio-
Anpassungen bleiben gesperrt. Provider-/SMTP-/DNS-Schreibtests und physische
Geraete-/Browserendabnahme bleiben getrennt.

Werkzeuge: promote-pending-db-20261202.py, promote-pending-code-20261202.py
und merge-promotion-config-20261202.php. Owner-DDL und Codephase sind getrennt,
mit Hashpins, Schema-/Rollen-/URL-Guards, privaten Sicherungen und Dateirollback.
Code-Ruecknahme belaesst additive Tabellen/Journal und vorhandene Fachdaten.
Keine globale DB-Ruecknahme und kein down(). Auslieferungsbelege folgen erst
nach erfolgreichem Lauf; dieser Abschnitt ist noch keine Gesamtfreigabe.
