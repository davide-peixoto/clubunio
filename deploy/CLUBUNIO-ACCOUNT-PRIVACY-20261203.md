# Kontoloeschantrag und Elternfreigabe fuer Chat — 03.12.2026

## Nachtrag: Backendrelease abgeschlossen (03.12.2026)

Nach erneuter ausdruecklicher Benutzerfreigabe auf DEV/Stage/PROD ausgeliefert.
Je26 Aufnahme-/19 Datenschutzchecks und DE/EN-HTTPS erfolgreich; PROD ueber
verbindlichen Releasegate mit268 Erhaltungschecks. Fruehere Nicht-ausgeliefert-
Angaben unten beschreiben den damaligen Stand. Visuelle BO/TL-Endabnahme,
nativer App-Build und Altantragsuebernahme bleiben separat offen.
[Exakter Releasebeleg und Rueckweg](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

## Auftrag und Auslieferungsstand

Kontoloeschung als Antrag an die Geschaeftsstelle, KEIN automatischer
Vereinsaustritt. Separate Chatfreigabe durch berechtigte Eltern fuer eigene
Kinderkonten unter13. Lokal implementiert und gezielt getestet, Commit&Sync.
Keine echte Anfrage versendet, keine produktive Identitaet/Daten geloescht,
keine neue Storeeinreichung, kein Build/Updatekatalog und kein Instanzdeploy.
Die neue PostgreSQL-Migration ist vorbereitet, noch nicht auf DEV/Stage/PROD
angewandt. Fuer Aktivierung Backend samt Migration und neuen App-Build ausliefern.

## Antrag und Bearbeitung

- Profil → Datenschutz und Chatfreigaben → Kontoloeschung beantragen. Expliziter
  Bestaetigungsdialog beschreibt die unveraenderte Mitgliedschaft.
- Persoenliches, vereinsgebundenes Supportticket mit requester_id des aktuell
  authentifizierten Kontos. Account-ID/Tenant werden nicht aus Nutzdaten gelesen.
- Account-Zeilensperre und UNIQUE(tenant_id,account_id) erzeugen bei parallelen
  Anfragen/Timeoutwiederholung genau einen Antrag samt Ticket, Post und Audit.
- Admin/Geschaeftsstelle erhalten einen lokalisierten Posteingangshinweis mit
  dem bestehenden Supportziel. Kein KI-Triagejob fuer diesen Datenschutzantrag.
- Geschaeftsstelle bearbeitet unter Hilfe und Support: Identitaet pruefen,
  Umfang/Rueckfragen dokumentieren, weitere Vereinszugriffe und ClubUnio-IT
  einbeziehen, tatsaechliche Aufbewahrungspflichten und Fristen klaeren.
- Es werden KEINE accounts-, Keycloak-, Session-, member-, Elternlink-, Status-
  oder exit_date-Werte geaendert. Auch Ticket schliessen ist keine technische
  Kontoloeschung. Die fachliche Mitgliedschaft bleibt unabhaengig bestehen.
- Ein gemeinsames IdP-Konto kann weitere Vereine und andere freigegebene Dienste
  haben. Kein globales Keycloak-Konto allein auf einen Vereinsantrag hin loeschen.
  Eine spaetere tatsaechliche Daten-/Zugangsloeschung separat pruefen, ausfuehren
  und dokumentieren; gesetzliche Vereinsbelege nicht pauschal entfernen.
- Ein bereits geschlossenes Ticket wird bei Wiederholung nicht neu erzeugt;
  Klaerung/Folgebearbeitung erfolgt mit der Geschaeftsstelle. UI nennt diesen
  Zustand abgeschlossen, behauptet aber keine ausgefuehrte Datenloeschung.
- App verliert nach Konto-/Mandantenwechsel alte Anzeige/Bestaetigung; nach
  ungewissem Schreibausgang Status neu laden, keine automatische Wiederholung.

Der bestehende Supportbereich muss aktiviert sein, sonst kein neuer Antrag
ueber die App. Bestehender Antrag bleibt im Profil lesbar. Kein unsichtbarer
Ticketauftrag bei deaktiviertem Support. Kontrollierte Office-/Adminrollen
und bestehende Ticketrechte fuer Lesen/Antworten/Schliessen bleiben wirksam.

## Elternfreigabe: unabhaengig vom Mitgliederdossier

- Altersgrenze13 nach Kalenderdatum Europe/Zurich, einschliesslich Schalttag-
  Behandlung. Geburtstag13 braucht keine Kinderfreigabe mehr; Team-/Modulrechte
  bleiben Voraussetzung. Unbekanntes/ungueltiges/zukuenftiges eigenes Geburtsdatum
  bleibt gesperrt und muss mit der Geschaeftsstelle geklaert werden.
- Die kanonische selbst-Zuordnung bestimmt das Kinderkonto, niemals eine
  behauptete Rolle, Name oder ein Geburtsdatum aus der App-Anfrage. Auch eine
  administrative Rolle umgeht die Alterskontrolle eines zugeordneten Kindes nicht.
- Bestehende, frische Elternvertretung mit rechtlicher Vertretungsbefugnis
  (ParentAccessPolicy/effectiveDocumentSigning) erforderlich. Reine Kontakte oder
  bloss pending/revoked-Verknuepfungen duerfen nichts freigeben. Kanonische
  Vertreterpruefung bleibt wirksam. Ein selbst als minderjaehrig/Alter unbekannt
  zugeordnetes Konto kann keine Elternentscheidung treffen.
- Ausdruecklicher Dialog mit Name des Kindes und Erziehungsberechtigten-
  Bestaetigung. Aktuelle Sitzung vor Entscheidung erneut authentifizieren.
  Simulation/Impersonation ausgeschlossen; kein pauschales Admin-Override.
- Entscheidung pro tenant/member mit Revision, Elternlink und dessen Revision,
  Entscheider, Zeitpunkt und Audit. Jede berechtigte Vertretung kann widerrufen.
  Veraltete Revision409; kein blindes Ueberschreiben einer anderen Entscheidung.
- ChatAccess prueft dies fuer Lesen/Schreiben/Anhaenge/Reaktionen/Umfragen auf
  App UND Web. Direkte Kommunikation mit gesperrtem Kinderkonto wird abgewiesen.
  Keine neue Team-/Kontakt-/Modulberechtigung durch die Freigabe.
- Beziehung, gepruefte Elternadresse, Legitimierung oder Freigaberevision geaendert:
  gespeicherte Zustimmung gilt nicht mehr. Naechste Serveranfrage/Pushautorisierung
  prueft frisch. Bestehende Chatfehlerbehandlung entfernt bei403 lokale Anzeige
  und Cache. Keine geraeteuebergreifende Sofortloeschung bereits gelesener Inhalte.
- Vor dem Chat ist ein lokalisierter Sicherheitshinweis sichtbar. Parent-login
  allein oder Installation der App durch Eltern erzeugt KEINE Chatfreigabe.
- Elternfreigabe ist keine pauschale Zusage aller Families-/Datenschutz-/KI-
  Anforderungen. Einreichungspruefung bleibt nach echter Geraeteabnahme noetig.

## Vertrag, Migration und Aktivierung

Neue Tabellen `account_deletion_requests` und `chat_parental_consents`,
Migration `database/clubunio/2026_12_03_030000_account_privacy.php`.
Neue, sitzungsgebundene Endpunkte innerhalb des bestehenden Tenant-Middleware:

- GET /mobile/v1/clubs/{tenant}/profile/privacy
- POST .../profile/privacy/deletion mit confirmed=true
- POST .../profile/privacy/chat-consent mit member_id,revision,allowed,
  guardian_confirmed=true

Keine technischen Integrationstokens. Custom-Origin-/Tenantbindung und aktuelle
Sitzung gelten. GET ohne Cache; POST streng in der App-Allowlist validiert.
Profil liefert privacy_controls_available nur bei vorbereiteter Chat-Tabelle;
App zeigt neuen Einstieg erst bei diesem Serversignal. Keine Rechtefreigabe
allein durch dieses Anzeigeflag. Elternkontrolle unter13 bei fehlender Consent-
Tabelle fail-closed; produktiv wird ein kaputtes kanonisches Schema nicht als
Zugriffsfreigabe behandelt. Die minimale SQLite-Testumgebung ist keine Livepolicy.

Oeffentliche Anleitungsseite vorbereitet: /account-deletion/{de|en}, ohne Login,
Mailalternative info@clubunio.com, keine Passwoerter/Ausweiskopien per E-Mail.
Nur zentral aktivierte Sprachen. Erst nach Deploy HTTP200/DE/EN pruefen und
konkrete oeffentliche URL im Google-Datenschutzfragebogen hinterlegen. Keine
jetzt bereits erreichbare URL oder allgemeine Apple/Google-Freigabe behaupten.

Fuer DEV/Stage: Migration nativ auf freigegebener Kopie pruefen, Backend/Schema
zusammen ausliefern, Supportzugang der Geschaeftsstelle pruefen; Testkind/Eltern
und Office im echten App-Build abnehmen. Bestehende Konten unter13 erhalten
KEINE importierte automatische Zustimmung. Eltern muessen bewusst entscheiden.
PROD erst nach separater Freigabe mit vollstaendigem verbindlichem Releasegate,
frischer Kopie und exaktem Schema-/Runtime-Vertrag; kein RunCloud-Push als Deploy.
Rollback nicht durch Droppen von Antraegen/Zustimmungen. Daten erhalten und
fachlich pruefen; kein Rollback, der gesperrte Kinderchats ungeprueft freigibt.

## Abnahme und Grenzen

-19 PHP-Tests/185 Assertions (Privacy, ChatAccess, ParentAccessPolicy/Service).
  Sechs neue Tests: Idempotenz/Erhaltung, Cross-Tenant/Selbstfreigabe,
  Widerruf/Revision, Geburtstag/Unbekanntes Alter, Elternadresse/Kind als
  Entscheider, deaktivierte/simulierte Konten und oeffentliche DE/EN-Anleitung.
- Bestehende ChatAccess-SQLite-Fixture hatte schon vor der Aenderung einen
  reproduzierten Fehler nach Rollenentzug (fehlende Mitglieder-/Zuordnungstabellen).
  Fixture vervollstaendigt, keine Produktivberechtigung abgeschwaecht.
-25 Fluttertests gruen (neuer Vertrag/Dialoge/Timeout/Contextwechsel und bestehende
  Elternfreigaben). Vier neue Tests inklusive DE/EN und optionalem Abbruch.
- Gezielte Analyse der vier betroffenen Appdateien ohne Befund;2560 lokale Texte
  in fuenf Katalogen, AST-UI-Pruefung ohne unuebersetzte Labels. Backend3078
  Katalogschluessel DE/EN geprueft, PHP-Syntax und oeffentliche Route geprueft.
- Zusaetzlich 13 Chat-Widgettests erfolgreich (Layout, Composer, Antworten).
  Der Sicherheitshinweis erscheint gezielt bei Kinderkonten; Conversation- und
  Delta-Metadaten steuern ihn in App und Web. Web-JavaScript syntaktisch geprueft.
- Kein nativer iOS-/Androidlauf, keine PostgreSQL-Migration auf einer Instanz,
  keine behauptete produktive Kontoloeschung oder Storekonformitaetsfreigabe.
