# Browser- und Provider-Nachabnahme 03.12.2026

## Provider: vier Pruefungen erfolgreich

- Echter Azure-Upload/Rueckabruf mit rein synthetischem PDF:42 Assertions.
  Private unsignierte Abfrage gesperrt; Mitglied/Elternteil nur nach Freigabe,
  fremde Person und widerrufene Verknuepfung gesperrt. Testblob nach SHA/ETag
  entfernt und HEAD404 bestaetigt. DB-Fixtures zurueckgerollt.
- Historische synthetische Dokumentserie direkt auf aktuellem DEV: Original-PDF
  ueber authentifizierten HTTP-Testkernel inkl. SHA und no-store,8 Assertions.
- Vorhandenes Bexio-Sandbox-PDF ueber geschuetzte Workspace-Route,8 Assertions.
- Gefuellte Dokument-/Sponsorenlauf-/Abrechnungsseiten per Livewire,15 Assertions.

Kein neuer Kontakt/Rechnungs-/Versand-/Zahlungsaufruf. Keine Runtime-/Schema-
oder Konfigurationspromotion; Stage/PROD unveraendert. Normale Authentifizierungs-
Token-Erneuerung ist Teil des bestehenden Provider-Lesewegs.

## Testumgebung und gefundene Testprobleme

Der historische lokale Datenbankstand besitzt nicht das aktuelle Accounting-
Schema. Deshalb dort kein Produktfehler behauptet, keine Migration/Import oder
Datenbankauffrischung vorgenommen. Der Sponsor-Nachweis wurde auf der wirklich
installierten DEV-Runtime mit festem DB-/Rollen-/Host-Fence wiederholt.

PHPUnit-Testabhaengigkeiten aus dem vorhandenen Composer-Lock separat ausserhalb
Webroot bereitgestellt; keine Installation in das Runtime-vendor. Die drei
Originaltests wurden privat nur auf natives Schema/DB und die vorhandene
synthetische Journaldatei angepasst. Der HTTP-Kernel erhaelt eine modellierte,
zum bestehenden Konto passende OIDC-/MFA-Testsession. Keine Auth-Middleware
abgeschaltet, keine Identitaet oder MFA neu konfiguriert. Dieser Testnachweis
ersetzt ausdruecklich keine echte Keycloak-Browseranmeldung.

Die alte exakte CSS-Attr-Assertion class=cu-sr betraf entferntes Layoutmarkup.
Der Test prueft nun die weiterhin vorhandene sichtbare Zusagefrist sowie die
bisherigen synthetischen Werte/CHF-Betraege. Kein Produktcode geaendert.

Azuretest mit unveraenderter Testmethode und lokal vorhandener privater Azure-
Konfiguration; Datenbank ausschliesslich der separat gepruefte synthetische
Clusterlocalhost16483. Keine Mitgliederkopie. Cluster und eigener Tunnel danach
wieder gestoppt. Private native Testbelege liegen rootgeschuetzt unter
`/var/lib/clubunio-provider-qa-20261203`; keine Providerkeys oder Testantworten in Git.

## Browser: Teilnachweis, Anmeldung ausstehend

Chrome erreicht DEV wieder. Datenschutzseiten /account-deletion/de und /en
sichtbar mit korrekter Sprache und Kontaktlink. DEV-Einstieg leitet regulaer
auf den Keycloak-Login. Angemeldete interaktive Rollen-/Aufnahmeabnahme bleibt
offen, bis Login/MFA abgeschlossen ist. Keine echte Kontoloeschung ausgeloest.
Native Android-/iOS-Geraeteabnahme ist ebenfalls separat offen.

DE/EN-Kataloge:3079 Schluessel erfolgreich geprueft.
[Aggregierter Beleg](evidence/provider-browser-acceptance-20261203.json).

## Fortsetzung nach echter DEV-Anmeldung mit MFA

03.12.: Bestehende Chrome-Sitzung als SV-Sissach-Verwaltung erfolgreich erreicht.
Nur das vorhandene synthetische Mitglied45823 bearbeitet. Nachname temporaer
mit Browser-QA-Suffix gespeichert: Dossierueberschrift und sichtbarer
Nachname in derselben Seiteninstanz korrekt aktualisiert, ohne Reload.
Anschliessend Originalname ueber denselben Dialog wieder gespeichert; native
lesende Kontrolle bestaetigt den Ursprungswert.

Geburtsdatum ausschliesslich im Entwurf auf01.01.1990 gesetzt. Im Rechnungstab
bleibt die bestehende Mutterauswahl erhalten; Dropdown bietet Mitglied selbst
an. Dialog ohne Speichern geschlossen. Native Kontrolle bestaetigt weiterhin
leeres Geburtsdatum. Keine Rechnung, Vertretung oder Empfaengernominierung
geaendert. Keine neue Produktkorrektur noetig, kein Runtime-Deploy.

Aktuelle Sitzung gehoert zum echten SV-Sissach-Mandanten. Die schreibende
Aufnahmeabnahme mit Faellen887/888/891 verlangt den vorbereiteten Demo-Zugang;
kein neuer Mandantenzugang erteilt. Der getrennte integrierte Browser erreicht
DEV wegen DNS-Fehler derzeit nicht. Chrome-Steuerung verlor bei Vorbereitung
der390x844-Mobilpruefung die Verbindung zum Tab. Reset der temporaeren
Viewport-Vorgabe wurde versucht, vom getrennten Browser aber nicht bestaetigt;
kein erfolgreicher neuer Mobilnachweis behauptet. Ein frischer Prueftab und
Neubindung stellten die Verbindung ebenfalls nicht wieder her.

Offen: Browsersteuerung wieder verbinden, Demo-Aufnahmekontext und getrennte
TL-Anmeldung/MFA-Einrichtung, verbleibende responsive Fortsetzung. Keine
vollstaendige neue Rollenabnahme behauptet. Stage/PROD unveraendert.
[Aggregierter Fortsetzungsbeleg](evidence/dev-browser-followup-20261203.json).
