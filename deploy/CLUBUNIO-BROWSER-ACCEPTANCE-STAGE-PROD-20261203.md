# Browserabnahme Aufnahme, Datenschutz und MFA: 03.12.2026

Fortgesetzt nach Betreiberfreigabe mit isolierten QA-Mandanten auf beiden
Instanzen: [neuer Abnahmebeleg und genaue Restpunkte](CLUBUNIO-BROWSER-QA-20261204.md).
Der folgende Text bleibt der historische Stand vor dieser Freigabe.

## Tatsaechlich gepruefter Stand

**Teilabnahme, keine vollstaendige Freigabe der angemeldeten Fachablaeufe.**
Benutzerauftrag: Stage und PROD im Browser, ausschliesslich Testdaten und
keine echten Benachrichtigungen. Keine Runtime-, Rollen-, Provider-, Schema-
oder Fachdatenaenderung in diesem Lauf. Keine realen Dossiers geoeffnet.

### Datenschutz

Auf beiden Instanzen im echten lokalen Chrome sichtbar geprueft:

| Ziel | Seite | Ergebnis |
| --- | --- | --- |
| Stage | `/account-deletion/de` | Deutscher Inhalt und Kontaktlink vorhanden |
| Stage | `/account-deletion/en` | Englischer Inhalt und Kontaktlink vorhanden |
| PROD | `/account-deletion/de` | Deutscher Inhalt und Kontaktlink vorhanden |
| PROD | `/account-deletion/en` | Englischer Inhalt und Kontaktlink vorhanden |

Inhalt: Antrag statt sofortiger Loeschung, kein automatischer Vereinsaustritt,
persoenliches Supportticket, Identitaetspruefung und moegliche gesetzliche
Aufbewahrung klar genannt. Sichtbare Umlaute und englische Texte korrekt.
Kein Mailto-Link betaetigt, kein Antrag abgeschickt. Maximierte Desktopansicht
und schmaleres Desktopfenster gesehen; letzteres ist KEIN Mobilgeraetenachweis.

### Aufnahme und Loginweiterleitung

Eigene Inkognito-Sitzung ohne bestehende persoenliche Anmeldung verwendet.
`/registrations` auf Stage und PROD fuehrt jeweils zum echten Keycloak-
Passwortformular, ohne Antraege oder Mitgliederdaten anonym offenzulegen.
Jeweils passender Client `clubunio-verein-stage` / `clubunio-verein-prod`,
richtiger HTTPS-Callback und PKCE-S256 im sichtbaren Anmeldeeinstieg bestaetigt.
Keine Kennwoerter eingegeben, keine fremde bestehende SSO-Sitzung benutzt.

Das ist kein positiver MFA-Nachweis: Rolle kann erst nach Identitaetspruefung
ausgewertet werden. OTP-Aufnahme, falscher/richtiger Faktor, geschuetzter
Callback und Folgezugriff mit Testkonto sind in diesem Browserlauf noch offen.
Die vier echten Providerproben und je29 nativen Rollenchecks des vorherigen
Releases bleiben separate technische Nachweise, keine neuen Browsertests.
[Technisches MFA-Release](CLUBUNIO-ROLE-MFA-STAGE-PROD-20261203.md).

## Testzugangs-Inventur und Sperrgrund

Rein lesende Inventur per direktem Windows-SSH:

- PROD besitzt nur den echten Mandanten `sv-sissach` und keine synthetischen
  Testkonten. Keine Anmeldung mit einem echten Konto fuer Schreibtests benutzt.
- Stage besitzt den Mobile-Pilotverein2 und Store-Review-Verein184. Die zwei
  aktiven synthetischen Mobile-Konten haben keine Keycloak-Verknuepfung;
  die Store-Review-Konten sind inaktiv und ebenfalls nicht verknuepft.
- Historische deaktivierte Stage-Konten nicht reaktiviert. Sie sind keine
  freigegebenen Testidentitaeten fuer diese Browserabnahme.
- Bestehende DEV-Demokonten bewusst nicht nach Stage/PROD verknuepft oder
  erweitert; deren bisherige Freigabe war ausdruecklich DEV-begrenzt.

Dem Benutzer wurde die konkrete Freigabe eines isolierten QA-Mandanten auf
PROD mit synthetischen Konten/Faellen und spaeterer Deaktivierung vorgelegt.
**Antwort steht bei diesem Zwischenstand aus.** Keine neuen Konten, Rollen,
Identitaetslinks oder Testmandanten vor dieser Freigabe angelegt.

Browsersteuerung: In-App-Browser konnte nicht starten; native Chrome-Steuerung
erlaubte die oben dokumentierten Lesetests. Die spaeter verfuegbare direkte
Chrome-Verbindung unterbrach den Tabzugriff. Keine Auth-/TLS-Sperre umgangen,
keine Session oder Cookies per Skript injiziert. Browser-Verbindungsfehler
sind kein nachgewiesener Anwendungsfehler.

## Fortsetzung nach Freigabe

1. Isolierten Testverein und genau begrenzte synthetische Office-/TL-/Trainer-
   sowie Eltern-/Kinderkonten auf den freigegebenen Zielen vorbereiten.
   Keine Verknuepfung zu echten Vereinen, keine Plattformrechte, kein
   Wiederverwenden echter Adressen, Faktoren oder Kennwoerter.
2. Vor jedem echten Klick mit Schreibwirkung tenantbezogene Mail-/Push-/
   Provider-Versandsperren einschliesslich Outbox und Supportempfaengern
   nachweisen. Keine globalen PROD-Worker oder echten Vereinsprofile abschalten.
3. PROD-Datenvorbereitung auf frischer Kopie testen und ausschliesslich durch
   den verbindlichen SVS-Releasegate anwenden; keine direkt eingefuegten
   Fixturezeilen als Umgehung. Stage zuerst und je Ziel eigene IDs verwenden.
4. Aufnahme mit neuer synthetischer Erwachsenen-/U18-Anmeldung: Zuweisung,
   Probetraining, Trainerfeedback, sportlicher Entscheid, Einwilligung,
   Lizenzsperre, abschliessende Aufnahme und Beitragsentscheidung pruefen.
   Keine reale Verbandmeldung, kein Bexio-Versand oder Bankauftrag.
5. Kontodatenschutz: Testantrag, berechtigter Officezugriff, Statuswechsel;
   keine echte Kontoloeschung. Elternfreigabe/Widerruf am eigenen Testkind,
   Fremdmandant und veraltete Revision testen. Keine pauschale Adminumgehung.
6. MFA: normaler Testmitgliedslogin, Office/TL mit Faktor, falscher Code,
   Subject-/Rollenwechsel und erneuter geschuetzter Seitenzugriff; Desktop,
   mobile Ansicht und DE/EN mit sichtbaren Ergebnissen protokollieren.
7. Testidentitaeten/Sitzungen anschliessend deaktivieren/widerrufen und
   Rest-Outbox verhindern. Testhistorie nachvollziehbar erhalten statt
   fremde Daten zu loeschen oder einen Gesamt-Datenbankrestore auszufuehren.

Migrationsstand aus dem vorherigen Release unveraendert; keine Migration in
diesem Leselauf notwendig. Dieser Beleg darf bis zur tatsaechlichen Fortsetzung
nicht als abgeschlossene BO/TL-, Datenschutz-Schreib- oder MFA-Browserabnahme
markiert werden. DEV unveraendert, keine echten Benachrichtigungen ausgeloest.

English summary: public privacy pages passed visual DE/EN checks on Stage and
PROD, and anonymous registration access reaches the correct identity login.
Authenticated admissions, privacy mutations and MFA browser acceptance remain
pending isolated QA identities/tenant approval. No real records, permissions,
provider configuration or notifications were changed.
