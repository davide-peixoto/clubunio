# Betreiber-CRM: Release und Migrationsplan, 01.01.2027

Der Vertriebsablauf ist ausschliesslich auf `erp.clubunio.com` für die
Gesellschaft `Clubunio` eingerichtet. Öffnen: [ClubUnio Vertrieb](https://erp.clubunio.com/desk/crm/private/clubunio-sales).
Die Bedienung, Zustellfreigaben, Preise und der Rückweg stehen im
[Betriebshandbuch](README.md). [Maschinenlesbarer Kern-Releasebeleg](release-proof.json).

## Ausgelieferter Kern

Release `b4bac6f3437c4b23ab90611c567b1603`, Quellcommit
`10d59406fbdb12ef96a8215123b07c1d4e7d2d6f`.
Versiegelte PROD-Prüfung `inspect`, `check`, `apply` bestanden. ClubUnio-PG-Schema
und alle 16 geschützten Runtime-Dateien unverändert; keine Vereinsdatenmigration.
Zusätzliche Abnahme auf einer frischen, isolierten Kopie der tatsächlichen
ERPNext-PROD-Datenbank und des verwendeten Container-Images bestanden.

Neue eigene DocTypes für Vertriebsvorgänge, Mailentwürfe und Einstellungen;
Zusatzverknüpfung an Verkaufschance, Angebot und Kundenauftrag. Neue
Serverregeln, Client-Skripte, privates Workspace, Pipeline, 18 getrennte
DE/EN-Mailvorlagen, Angebotsdruckformat und interne Jahrespreisliste.
Keine vorhandenen Standardvorlagen, Briefköpfe oder Druckvorgaben ersetzt.

Live wurden zwei Vertriebsvorgänge, zwei persönliche Aufgaben und zwei
Demo-Einladungsentwürfe angelegt. Wiederholung ohne Dubletten. Alle 15
geschützten Geschäfts-/Mailtabellen erhalten, darunter die ursprünglichen
drei Leads und fünf CRM-Notizen. Kontaktsperre des vorhandenen Test-Leads
beachtet. Keine E-Mail freigegeben oder gesendet; keine realen Angebote,
Kundenaufträge, Rechnungen oder Zahlungen erzeugt.

Eigener Minutendienst; Website- und beide Meta-Formularimporte unverändert
aktiv. Der native Scheduler bleibt pausiert, die allgemeine Mailqueue stumm.
Sicherung von ERP-Daten sowie privatem Vertriebs-Code und Zustelljournal über
die bestehenden verschlüsselten Sicherungswege geprüft.

## Abnahmen

Fünf Linux-Tests für Regeln und gemeinsame Sicherung. Native Abnahme:
idempotente Einrichtung, Gesellschaftsgrenze und unveränderte bestehende
Berechtigungen, Entwürfe/Freigaben, veraltete Freigabe, privater Demo-Termin,
DE/EN-Vorlagen, natives Angebots-PDF, zwei Nachfassschritte, Antwort und
Kontaktsperre, unklarer SMTP-Ausgang ohne Wiederholung, Kunde/Kundenauftrag
und positive Auftragsbestätigung. Ausschliesslich synthetische Testdaten und
aufzeichnender SMTP-Testadapter; null echte SMTP-Aufrufe.

Öffentliches Logo bytegenau über HTTPS geprüft. ERP-Workspace, Lead-Aktion,
Pipeline, Vorgangsformular, Entwurfsstatus und CI-Mailvorschau im angemeldeten
Browser geprüft. Synthetisches Angebots-PDF als A4-Einzelseite gerendert und
visuell geprüft. Keine vorhandenen Kontakt- oder Beleginhalte im Test ersetzt.

## Mehrsprachige Pipeline

Die nachgelagerte Kanban-Anzeigekorrektur ist als eigener Gate-Release
`1a25596f8d014d838ba52e6881824c85` versiegelt (Quellcommit
`ecb19e248259dd5e42d3188e955c1f1c0d43ca76`). Native Erweiterung nur für
„ClubUnio Sales Case“; Spaltenlabels verwenden die bestehenden DE/EN-
Übersetzungsschlüssel, interne IDs bleiben gleich. Zusätzlicher Node-Test
für beide Sprachen und die unveränderte Aktionskennung bestanden. Die
vollständige native ERP-Abnahme wurde erneut auf einer frischen Kopie
einschliesslich gesicherter Dateien durchlaufen.
[Separater UI-Releasebeleg](ui-release-proof.json).

## Buchungsseite und verbleibende Grenze

Der tatsächliche Microsoft-Bookings-Link ist in allen neuen Einladungen
hinterlegt. Öffentliche Seite: erste Zeit am **04.01.2027 um 17:00 Uhr**,
01.–03.01. deaktiviert. Bestehende Verfügbarkeitszeiten und Teams erhalten.
Beschreibung mit Claim, Firmenname, Website, Kontakt und Datenschutzlink
gespeichert und öffentlich geprüft.

Vollständige grafische CI bleibt offen: Persönliches Bookings unterstützt
nur Standardbanner; Microsoft verweigerte die Bereitstellung einer geteilten
Seite mit `UpdateBookingService / System.NotImplementedException`.
Kein funktionierender neuer Link und keine fertige Logo-/Farbanpassung behauptet.
Bestätigten Termin und Teams-Link vorerst persönlich im ERP erfassen;
keine automatische Bookings-/Posteingangssynchronisation eingerichtet.

## Rückweg

Zustellung in den Vertriebseinstellungen pausieren, neuen Vertriebs-Timer
anhalten. Bestehende Website-/Meta-Importe weiterbetreiben. Neue Vorgänge,
Belege, Serverregeln und Zustelljournal erhalten; keine ältere Datenbank über
Live-Daten zurückspielen. Ein neueres Zustelljournal niemals durch ein altes
überschreiben. Jede Code-/Konfigurationsrücknahme benötigt einen neuen
versiegelten Gate-Plan. Einzelheiten im Betriebshandbuch.
