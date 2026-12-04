# Isolierte Browserabnahme: Aufnahme, Datenschutz und MFA

Die danach selbstaendig moegliche native Restabnahme von U18, Lizenz/Beitraegen
und Datenschutz ist separat abgeschlossen: [Stage-Resttests und Sichtblocker](CLUBUNIO-REMAINING-QA-20261204.md).
Sie ersetzt die unten nicht behauptete Browser-/Geraeteabnahme nicht.

Technische Laufkennung: `browser-acceptance-20261204`. Fortsetzung der
[vorherigen Teilabnahme](CLUBUNIO-BROWSER-ACCEPTANCE-STAGE-PROD-20261203.md)
nach ausdruecklicher Freigabe synthetischer Mandanten auf Stage und PROD.

## Tatsaechlich bestandene Webablaeufe

Echter lokaler Chrome, eigenes Inkognitofenster, keine uebernommenen echten
Benutzersitzungen und keine per Skript injizierten Tokens/Cookies.

| Pruefung | Stage | PROD |
| --- | --- | --- |
| Passwortlogin mit eigenem QA-Geschaeftsstellenkonto | bestanden | bestanden |
| Rollen-Step-up verlangt echten Keycloak-Einmalcode | bestanden | bestanden |
| Falscher Einmalcode abgewiesen, gueltiger akzeptiert | bestanden | bestanden |
| Folgezugriff auf geschuetzte Anmeldungen | bestanden | bestanden |
| Nur zwei eigene synthetische Antraege sichtbar | bestanden | bestanden |
| Mannschafts-/TL-Lookups nur aus QA-Mandant | bestanden | bestanden |
| Zuweisung, Status sportliche Pruefung | gespeichert | gespeichert |
| Warteliste fuer zweiten Testfall | gespeichert | gespeichert |
| Vergangenes Probetraining mit Teilnahme | gespeichert | gespeichert |
| Eigener Trainer: nur zugewiesener Antrag, positives Feedback | gespeichert | gespeichert |
| Eigene technische Leitung mit MFA: sportliche Zusage | gespeichert | gespeichert |
| TL-Portal bietet keine finale Aufnahme an | bestanden | bestanden |
| Synthetischer Erwachsenen-Einverstaendnisnachweis | gespeichert | gespeichert |
| Vereinbarter Eintritt durch Geschaeftsstelle | gespeichert | gespeichert |
| Finale Aufnahme durch Geschaeftsstelle | bestaetigt | bestaetigt |
| Elternkonto ohne eigene Mitgliedschaft sieht nur Testkind | bestanden | bestanden |
| Elternaufruf des echten Vereins: HTTP403, keine Daten | bestanden | bestanden |

Ergebnisse mit sichtbarer UI bestaetigt, nicht nur auf Klick/HTTP200 geschlossen.
Antrags-IDs Stage185/186, PROD206/207. Je ein synthetisches neues Mitglied und
ein Wartelistenfall. Keine echten Dossiers geoeffnet, keine echte SFV-Meldung,
kein Bexio-Versand, keine Zahlung. Alle Testkennwoerter und OTP-Secrets bleiben
in privaten, eingeschraenkt lesbaren Dateien und wurden nicht gespeichert
oder committet. Das isolierte Inkognitofenster wurde geschlossen.

## Bewusst nicht als bestanden ausgewiesen

**Keine vollstaendige Gesamtfreigabe aller Abnahmepunkte.**

- Datenschutzinformationen DE/EN auf Stage/PROD wurden im vorherigen Lauf
  visuell geprueft. Die erneute angemeldete Pruefung bestaetigt Elternrechte
  und Fremdmandantensperre, nicht einen neuen Kontoloeschantrag.
- Kontoloeschantrag sowie Chat-Elternfreigabe/Widerruf haben derzeit mobile
  API-/App-Bedienung, aber kein entsprechendes Webformular. Deren native
  Servicepruefungen sind im Datenschutzrelease dokumentiert; sie sind keine
  Browser-Schreibabnahme. Kein echter Antrag/Loeschauftrag ausgeloest.
- U18-Aufnahme, Lizenzreferenz und Beitragsentscheidung wurden in diesem
  Browserlauf nicht durchgebucht. Lizenzstatus bleibt nicht beantragt.
- Desktop wurde visuell geprueft. Schmaleres Desktopfenster ist kein echter
  Mobilgeraetenachweis; der Versuch der zusaetzlichen DevTools-Geraeteansicht
  brachte keinen belastbaren mobilen Abnahmebeleg.
- Kein Passwortwechsel, keine Wiederherstellung und keine neue OTP-Einrichtung
  durch die Browsersteuerung. Die Testfaktoren wurden vorher ueber die
  administrative API ausschliesslich fuer eigene QA-Identitaeten vorbereitet.

## Isolation, Versandsperren und Rueckweg

Stage-Mandant `99412041`, `qa-browser-stage-20261204`;
PROD-Mandant `99412042`, `qa-browser-prod-20261204`.
Je fuenf eigene Konten: Geschaeftsstelle, technische Leitung, Trainer, Eltern,
Kind. Keine Plattformadmins und keine Zuordnung zu echten Vereinen.

Vor dem ersten Antrag alle QA-Nachrichtenvorlagen deaktiviert. Keine echten
Empfaenger, Geraete oder Providerzugaenge kopiert. Eigene Adressen enden auf
`example.invalid`. Die Live-Nachkontrolle beider Ziele ergab jeweils:

- aktive Vorlagen0, versandbereite Aufnahmeereignisse0;
- Push-Outbox0 und Push-Kommandos0;
- Testmailversuche0, Benachrichtigungen0, Kampagnenempfaenger0.

Stage-Login anfangs in Weiterleitungsschleife: Links bestanden, aber Einladungen
sind abgeschaltet und die temporaeren Konten fehlten in der expliziten
Web-Subject-Zuordnung. Nur die fuenf eigenen Subjects zugeordnet; keine globale
Einladungsfreigabe und keine Rollen-/MFA-Abschwaechung. PROD wurde bereits mit
dieser eng begrenzten Zuordnung vorbereitet. Bei Stilllegung werden diese
Zuordnungen und das eigene Vertreter-Flag wieder entfernt.

Vor Vorbereitung und Stilllegung verschluesselte Vollsicherung, Entschluesselung
und Restore auf privater Kopie. Kopierollen sind kurzlebig, nur fuer die Kopie,
ohne Superuser/CREATEDB/CREATEROLE/BYPASSRLS; HBA und TLS-Pruefung unveraendert.
Kopie-DB und Rolle werden im finally entfernt. Bestehende Zeilen per
Primaerschluessel-/Zeilenhash erhalten, nicht pauschal ueberschrieben:

| Kopie | Tabellen | Geschuetzte bestehende Zeilen |
| --- | --- | --- |
| Stage Vorbereitung | 347 | 93517 |
| PROD Vorbereitung | 348 | 62304 |
| Stage Stilllegung, QA aus Erhaltung ausgenommen | 347 | 93522 |
| PROD Stilllegung, QA aus Erhaltung ausgenommen | 348 | 62308 |

PROD-Vorbereitung durch versiegelten Releasegate:
`f9c7240dbbc841d9b5be15a8b78d587f`.
Stilllegungsplan: `fe54fd0e05934baf8f5032f5c3b59bff`.
Schema unveraendert:
`cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc`.
16 bestehende History-Runtimepins beibehalten. Andere laufende Releases durften
die gemeinsame Sperre fertig nutzen; keine Sperre entfernt oder umgangen.

Stage und PROD sind lokal und im IdP stillgelegt. Keycloak-Nachkontrolle beider
Ziele: je fuenf deaktivierte Identitaeten, null offene Sitzungen. Lesende lokale
Endkontrolle: je fuenf deaktivierte Konten, portal_enabled0, Plattformadmins0,
Fremdvereinszuordnungen0, verbleibende QA-Subjects0 und QA-Vertreter-Flags0.
Beide Konfigurationen sind per strengem PHP-Arrayvergleich inhaltlich exakt
zum privaten Vorherbild wiederhergestellt. Beide PROD-apply-Belege bestanden
je268 Erhaltungspruefungen,0Konflikte,0Wiederholungsschreibvorgaenge und keine
Runtimeabweichung. Kopiemerge3Insert/98Update, kein Live-Import.
[Sanitisierter Endnachweis](evidence/browser-qa-20261204.json).
Testhistorie bleibt nachvollziehbar bestehen; kein pauschaler Restore und
keine irreversible Loeschung. Keine Fach- oder Runtimeaenderung auf DEV.

Werkzeuge: `tools/browser-acceptance-fixture.php`,
`deploy/browser-acceptance-owner.py`, `deploy/browser-acceptance-identities.py`,
`deploy/plan-browser-acceptance-prod.py`,
`tools/browser-acceptance-audit.php` (rein lesende Endkontrolle).
Private Sicherungen, Identitaeten und Belege liegen ausschliesslich unter
`/root/clubunio-releases/browser-acceptance-20261204/` und im privaten lokalen
Operatorordner. Zur spaeteren Wiederholung neue Laufkennung und neue isolierte
Konten verwenden; vorhandene QA-Historie nicht zuruecksetzen.

English summary: real browser tests passed the adult admission workflow,
waitlist, role MFA, restricted coach/lead actions, parent visibility and foreign
tenant denial on Stage and PROD. No real messages or payments. App-only privacy
mutations, U18/licensing/contribution decisions and true mobile visual acceptance
remain separately identified; this report is not full acceptance of those flows.
