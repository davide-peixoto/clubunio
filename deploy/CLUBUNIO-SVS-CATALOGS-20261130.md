# SV Sissach: Serienvorlagen und Teilflaechen auf Stage/PROD, 30.11.2026

Betreiberfreigabe: fehlende Konfiguration wie auf DEV auf Stage und PROD ergaenzen. Betroffen: PROD sv-sissach sowie Stage sv-sissach und sv-sissach-refresh. Synthetischer Stage-Pilot bleibt unveraendert.

## Ursache und Ergebnis

Funktionen und bestehende Konto-Berechtigungen waren vorhanden. Die vier nativen Standardvorlagen und alle Teilflaechen fehlten. PROD hatte acht historische, schreibgeschuetzte importierte Polo-Vorlagen; diese werden bewusst nicht als neue Serienvorlagen angeboten und bleiben unveraendert im Altbestand.

DEV-Abgleich: vier aktuelle Standardfamilien stimmen exakt mit DocumentSeriesDefaults ueberein. 27 native Teilflaechen: je zwei Haelften, drei Drittel, vier Viertel fuer Platzcodes H/K/T. Zielzuordnung anhand eindeutiger aktiver Codes statt fremder DEV-IDs. Halle L bleibt ohne erfundene Aufteilung. Bestehende Trainings-/Spiel-/Buchungszuordnungen, einschliesslich explizitem ganzen Platz, werden nicht umgedeutet.

Ergebnis je SV-Sissach-Verein: vier verwendbare Standardvorlagen und27 Teilflaechen. PROD insgesamt12 Vorlagen einschliesslich acht historischer Vorlagen; Stage beide Vereine jeweils4. Die App-API liefert27 Teilflaechen. Serienvorlagen werden wie auf DEV im Web unter Dokumentenserien verwaltet; eine eigenstaendige native Serienvorlagenverwaltung ist auch auf DEV nicht vorhanden.

## Umsetzung und Abnahme

Werkzeug deploy/promote-svs-catalogs.php: root/CLI, feste Umgebungs-/Mandantenliste, gepruefter privater DEV-Snapshot, Source-/Defaults-Hash, Previewhash und Mandantenlock. Verwendet die vorhandenen DocumentSeriesService::installDefaults und PitchPlanningService::saveArea einschliesslich Audit/Revision und normalen Berechtigungen des bestehenden Kontos. Keine direkte Rechtefreischaltung und kein Anwendungscode-Deployment.

Zwei frische vollstaendige private DB-Sicherungen auf isolierte Kopien restauriert. Auf beiden Kopien erfolgreich: additive Anlage, Wiederholung0 Writes/keine weiteren Auditzeilen, vorhandene Kataloge exakt erhalten, Geschaeftsdaten/Delta-Basis unveraendert. Anschliessend beide Instanzen mit aktueller Runtime und deren eingeschraenkter DB-Rolle angewendet. Keine neuen DB-Rechte, keine Schemaaenderung. Veralteter Previewhash wird vor Writes abgelehnt.

Je DB transaktional: native Vorlagen/Geometrien, DE/EN-Labels, App-Platzprojektion sowie Schutzfingerprints fuer Trainingsslots, Termine, Wettkaempfe, Anfragen, Sperren, Ausnahmen, Serien/Empfaenger und Konten/Zuordnungen. PROD-Delta-Ledger ausserhalb der Runtime mit PostgreSQL-Operatorrolle vor/nach verglichen, damit die App keinen Zugriff auf migration_control erhalten muss. Schema sowie svs_state/svs_runs unveraendert. Keine PHPMaker-Aktion, Zustellung, PDF-Erzeugung oder Provideroperation.

Nachkontrolle: Dokumentenserienservice fuer bestehendes Konto liefert vier aktive Standardfamilien je Zielverein; App-Pitch-Controller HTTP200 mit27 Teilflaechen, DE/EN geprueft. Vorlagenfreitext/Preise/Platzhalter unveraendert aus freigegebenem DEV-Standard, kein automatisches Uebersetzen juristischer Bedingungen. Vorlagentext bleibt der vorhandene deutsche Originaltext auch bei englischer UI; separate englische Inhaltsvarianten koennen regulaer als eigene Vorlagen gepflegt werden. Keine neuen UI-Texte oder API-Vertraege.

## Betrieb, Migrationsplan und Rueckweg

Kein DB-Refresh und keine Aenderung des12-Stunden-Imports. Native Ergaenzungen werden nicht in dessen Quellbaseline aufgenommen; vorhandene Importzeilen und IDs bleiben unveraendert. Keine DDL, keine Vertrags-/Runtimehash-Aktualisierung erforderlich. Anwendung und Sicherheitsrelease bleiben erhalten. Kein prod-/stage-Ref-Push, der einen RunCloud-Checkout ausloesen koennte; Werkzeug/Dokumentation im eigenen codex-Branch versioniert.

Private Akte: /root/clubunio-catalog-promotion-20261130. Vollstaendige Vorher-Dumps sowie je Umgebung verschluesselte Katalog-Vorherbilder mit fsync und erfolgreichem Decrypt-Readback; Preview-/Apply-Berichte und DEV-Geometriesnapshot. Keine Secrets oder Bestandsdaten im Git. Nach Abschluss nur die zwei eigenen Lab-Datenbanken und die temporaere private Lab-Verbindung entfernen.

Rueckweg nur gezielt nach ID-/Revisionsvergleich und Pruefung inzwischen angelegter Referenzen. Neue Vorlagen oder Teilflaechen niemals pauschal loeschen, wenn bereits Serien, Trainings oder Buchungen darauf verweisen. Vorherige acht PROD-Altvorlagen bleiben unveraendert. Ein kompletter DB-Restore wuerde spaetere Fachdaten ueberschreiben und ist kein normaler Rueckweg fuer diese additive Ergaenzung.
Der versionierte Operatorhelfer verlangt das bestehende Konto explizit ueber CLUBUNIO_CATALOG_ACTOR; keine persoenliche Kontoidentitaet oder Zugangsdaten im Quellcode. Ausgefuehrte Fassung und Nachkontrolle bleiben in der privaten Akte. [Bereinigter Nachweis](evidence/svs-catalog-promotion-20261130.json).
