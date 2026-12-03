# Vollstaendige AHV im berechtigten Mitgliederdossier (03.12.2026)

Betreiberregel: eigene und berechtigt zugeordnete Dossiers. Keine Freigabe fuer
beliebige Vereinsmitglieder. Die gespeicherten AHV bleiben verschluesselt;
keine Daten-/Schemamigration und kein neuer Verbandsexport.

## Zugriff und Darstellung

- Mitglied: eigenes bestaetigt verknuepftes Dossier.
- Eltern/Vertretung: kanonisch freigegebenes Kind mit aktuellem Leserecht;
  bestehende Alters-, Zustimmungs-, Login- und E-Mail-Nachweise gelten weiter.
- Trainer/Assistenztrainer und technische Leitung: aktive Zuordnung zur
  aktuellen Saison/Mannschaft; reine Helferfunktionen erhalten keine Freigabe.
- Geschaeftsstelle/Admin: bestehender Vereinsbereich. Delegierte Profile
  brauchen weiterhin das aktive Recht members.view.
- Fremde Dossiers/Vereine, deaktivierte oder technische Konten und
  Support-Impersonation erhalten keine AHV. Archivierte Dossiers ausgeschlossen.

Der Dienst MemberAhvAccess prueft Konto, Rolle, Verknuepfung und aktuelle
Mannschaftszuordnung bei jeder Abfrage erneut. Kein Klartext-Accessor am Model,
keine automatische Aufnahme in Exporte oder Mitgliederlisten. Das Portal zeigt
nur einen Link zum geschuetzten J&S-Dossier; dessen Antwort ist private/no-store
und noindex/nofollow. Das Backoffice zeigt die volle Nummer kopierbar.
DE/EN behandeln fehlende und nicht entschluesselbare Werte getrennt.

Die mobile Vollansicht liefert AHVNummer innerhalb desselben Zugriffsbereichs.
Kontaktansichten bleiben ohne AHV. Die bestehende Flutter-App zeigt dieses Feld
bereits; keine App-/Store-Veroeffentlichung erforderlich.

## Abnahme und Release

Codecommit e3508aa642dd5bb853c3547e4f16bd8f1144fdec. Additive native Pakete
bewahren bereits installierte Erweiterungen; exakte Vorher-/Nachherhashes,
ACL-Erhaltung, private Rueckwegsicherungen und unveraenderte Konfiguration.
Stage hatte einen fehlenden ModulePermissionService-Import in MobileAccess;
dieser wurde im Paket gezielt ergaenzt. DEV enthielt den Import bereits.

Lokal: vier Tests/elf Assertions, Uebersetzungspruefung DE/EN mit3079 Schluesseln.
Native Abnahme DEV, Stage und PROD jeweils25 synthetische Pruefungen: Eigenzugriff,
Eltern mit reinem Leserecht, Trainer, Assistenztrainer, Saisonwechsel,
sofortiger Rechteentzug, Fremdteam/-verein, technische/deaktivierte Konten,
Impersonation, Model-Serialisierung, mobile Voll-/Kontaktansicht und tatsaechliche
Backoffice-/DE/EN-Portalansicht. Fixtures vollstaendig zurueckgerollt,
keine Provideraufrufe oder Nachrichten. Keine echten Personendaten im Testbeleg.

PROD: Release-Gate e421dc51777c46bdb6d815f28aa638d1. Inspect auf frischer Kopie:
188 Migrationen unveraendert, gepruefter Schemahash
cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc.
Apply erfolgreich aktiviert:268 Erhaltungspruefungen, konfliktfreier
Kopiemerge3 Inserts/98 Updates, Wiederholung0Writes, vollstaendige erwartete
Importer-Runtime ohne Ausgangsabweichungen. Diese Merge-Schreibvorgaenge fanden
nur auf der isolierten Kopie statt; kein Live-Import im Release.
Alle12 ausgelieferten Quelldateien exakt gegen das versiegelte Paket geprueft;
native Abnahme als jeweiliger Runtime-Benutzer. HTTPS /up auf DEV/Stage/PROD200.
[Sanitisierter Nachweis](evidence/member-ahv-20261203.json).

Rueckweg: ausschliesslich die exakten Vorherdateien aus der privaten
Owner-Sicherung wiederherstellen, ACLs erhalten, Route-/Viewcache neu erstellen
und FPM neu laden. PROD-Rueckweg ebenfalls als eigenes geprueftes Gate-Release;
keine Datenruecksetzung und keine Lockerung des Importvertrags.

Die manuellen Vertretungs-/Verbandszuordnungsfaelle in der Pruef-XLS bleiben
eigenstaendige Pendenzen und werden durch diese reine Anzeigeaenderung nicht
veraendert.
