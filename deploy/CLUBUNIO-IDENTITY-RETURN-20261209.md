# Registrierung: automatischer Zugang und App-Rueckweg

Serverstatus: DEV4, Stage3 und PROD12 ausgeliefert und HTTPS-geprueft.
Gemeinsame Keycloak-Weiterleitung nach separater frischer PROD-Wrapperpruefung
aktiv; alle drei Client-Loginseiten laden das neue oeffentliche Skript mit
exaktem Zielhash. Beide PROD-Releases je285 native Checks/Wiederholung0Writes;
Schema unveraendert, Importvertrag aktiv. Kein automatischer Store-Livegang.

Auftrag09.12.2026: Stage-Testkonto fuer erneute Registrierung entfernen,
E-Mail-Verifikationsrueckweg ergaenzen und automatische Mitglieder-/Eltern-/
Trainer-/TL-Zuordnung auf DEV und PROD nachziehen.

## Vertrag

Die eigene E-Mail und der Name von Mitglied1626 stimmen auf Stage ueberein.
Der Benutzer hat das bisherige Austrittsdatum entfernt; der aktive Abgleich
erkennt das Mitglied jetzt. Nur das zuvor angelegte inaktive Stage-Testkonto,
seine einzige Registrierungsakte und seine exakt gebundene Keycloak-Identitaet
wurden nach verschluesselter und entschluesselungsgepruefter Sicherung entfernt.
Keine Mitgliederdaten oder anderen Konten geaendert; keine entsprechenden Konten
auf DEV/PROD vorhanden. Die lokale Transaktion wurde nach der Ablehnung der
geschuetzten Audit-Metadaten zurueckgerollt; anschliessend wurde der eng begrenzte
lokale Reset als DB-Owner abgeschlossen. Keine erweiterten Runtime-Rechte.

Die Verifikationsmail verwendet die exakte bereits freigegebene Client-
Callbackadresse. Nur GET ohne Queryparameter auf dem Vereinscallback erzeugt
einen zehn Minuten gueltigen signierten Navigationslink; kein Login, keine
Identitaetsbestaetigung und kein Verbrauch eines laufenden Loginzustands.
Callbacks mit code/state/error bleiben im vollstaendigen OIDC-Verfahren.
Die DE/EN-Fortsetzungsseite oeffnet die vorhandene App-Marken-URL mit eigenem
registration-Host, ohne Konto, Token oder E-Mail in der URL. Bei Browserblockade
bleiben ein expliziter Oeffnen-Link und ein Hinweis zur manuellen Anmeldung.
Keine neuen Keycloak-Redirects, Wildcards oder Administratorcredentials noetig.

Auf der Keycloak-Infoseite wird zusaetzlich ausschliesslich deren vorhandener
Ruecklink zu einer der drei exakten, querylosen Vereinscallbackadressen automatisch
geoeffnet. Das oeffentliche Themeskript ignoriert andere Aktionen, fremde Origins,
andere Pfade, Zugangsdaten, Query und Fragment.15 synthetische JavaScript-Pruefungen
und der tatsaechliche Info-Templatevertrag von Keycloak26.8.2 geprueft. Sechs
oeffentliche Theme-Dateien, keine Realm-/Client-/Kontoeinstellung; wegen des
gemeinsamen Keycloak auch separat durch den PROD-Releasewrapper.

Die App behandelt den Link als unbestaetigten Navigationshinweis. Nur erlaubte
Origins/Markenschemata und gueltige Vereinsreferenzen, keine Uebernahme von
Sitzungen, keine Rollen aus dem Link. Die eigene Anmeldung prueft die bestaetigte
Identitaet, aktuelle Mitgliedschaft und sportliche Funktion frisch. Admin,
Geschaeftsstelle, Clubhaus, manuelle Profile und ausdrueckliche Sperren bleiben
erhalten. Unbekannte/mehrdeutige Angaben erzeugen kein Konto und keine Mail.
Der neue native Handler benoetigt einen neuen App-Build; physische iOS-Abnahme
und Verteilung sind getrennt vom Serverrelease nachzuweisen.

## Release und Abnahme

Eigene Pakete pro Runtime, Dreiwegeabgleich statt pauschalem Ueberschreiben.
Explizite SVS-Freigabe DEV4, Stage3, PROD12. DEV benoetigt zusaetzlich den
bisher fehlenden App-Keycloak-Adapter; lokale Reset-/Enrollmentwege im
OIDC-only-Modus bleiben geschlossen. Bestehende ERP-/Mail-/Providerkonfiguration
wird nicht aus einer anderen Umgebung uebernommen.

16 gezielte Backendtests/84 Assertions und synthetische App-Linktests bestanden.
Je45 native Checks auf frischen verschluesselten Datenbankkopien pruefen
OIDC-Callback, Tokenredeem, Vereinskontext, Rollenauf-/Abstufung, Elternrechte,
Sperren, Wiederholung und DE/EN-Rueckweg. Alle358/361/362 Tabellen nach Rollback
identisch. Keine echte Provideranfrage oder Nachricht durch die Kopietests.
PROD-Code-/Konfigurationsrelease ausschliesslich ueber den verbindlichen
SVS-Releasewrapper: frische Kopie, Schemaidentitaet, Delta-Erhaltung und
Wiederholung. Auslieferungs-/HTTP-Belege unter
[evidence/identity-return-20261209](evidence/identity-return-20261209).
Vollstaendige Tests vor jedem Push und anschliessende CI-Pruefung verbindlich.

Ein Stage-Vorlauf stoppte am nicht lesbaren generierten Laravel-Servicecache;
eigene Dateien wurden zurueckgenommen, die Cache-Lesbarkeit wiederhergestellt
und Kopietests mit eigenen Service-/Paketmanifestpfaden wiederholt. Der erste
Theme-Owner stoppte vor Theme-Schreibvorgaengen, weil `/opt/keycloak/themes`
ein Installationssymlink ist. Exakte unberuehrte Theme-/Runtime-/Schemawerte,
gueltiger Importvertrag und die frischen285 bestandenen Kopiechecks geprueft;
danach den vorherigen bestaetigten Import-Ausgangsstand wiederhergestellt.
Korrigierter Owner loest nur den bekannten Theme-Root auf; neue versiegelte
Releaseplanung und vollstaendige frische Wrapperpruefung. Keine Delta-Guards
abgeschaltet und kein Owner ausserhalb eines Wrapper-Tickets gestartet.

## Nativer App-Stand

Mobile-Commit `de15cb963fbe646e89c61749d0a7455d10afe823`: vollstaendige Suite
1501 bestanden,1 bestehender Skip; Analyse,2689 Meldungen in5 Katalogen und26
Python-Buildgrenzentests bestanden. Android-Debug0.1.0(31),
`com.my.clubunio.core`, lokal gebaut und native Metadaten verifiziert.
SHA256 `fc87ac43d17ad01fcaa3016f92b1d8cab66b73f819282990690669beef58d295`.
Kein Storeupload, kein aktiver Updatekatalog; der lokale Debugbuild ist keine
veroeffentlichte oder vollstaendig auf einem Geraet abgenommene App.
iOS-Quellcode ist vorbereitet; Neubau/Signierung und Verteilung brauchen
macOS/Xcode. Die alte iPhone-App erhaelt diesen Handler nicht durch ein
Backendrelease. Bei Browserblockade/manueller Rueckkehr bleibt Anmeldung moeglich.

Vor Ruecknahme die privaten Vorimages unter
`/root/clubunio-releases/identity-return-ENV-20261209/apply-*/before` pruefen.
Nur eigene exakte Dateien/Allowlistwerte und Cache gemeinsam zuruecknehmen;
keine ganze Datenbank oder fremde Konfiguration zurueckspielen. Korrekte seitdem
entstandene Konten, Zuordnungen und Audits erhalten.
