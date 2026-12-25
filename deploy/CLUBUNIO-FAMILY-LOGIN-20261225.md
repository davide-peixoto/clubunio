# Familienregistrierung und Erstanmeldung am 25.12.2026

Eine E-Mail-Adresse im Mitgliedsdossier eines Minderjährigen kann auch die
persönliche Login-Adresse seiner gesetzlichen Vertretung sein. Die automatische
Zuordnung berücksichtigt in diesem Fall nur die bestehende Vertretung für
dieses Kind. Ein Vorname allein genügt nur als Ergänzung zu einer weiteren
gültigen gesetzlichen Vertretung mit vollständigem Namen und derselben
Adresse. Widersprüche bei anderen aktiven Mitgliedern oder Vertretern
blockieren die Zuordnung. Die E-Mail-Bestätigung bleibt erforderlich.
Die generische Antwort auf Deutsch und Englisch vermeidet die Offenlegung
von Konten und nennt die nächsten Schritte bei ausbleibender E-Mail.

## Abnahme

- Backend `dc9f81ad6b52d111321d49ace2e1b3d3a52ab748`. Lokal bestanden
  3’045 Tests, 1’297 wurden im Offline-Modus übersprungen. Die drei
  GitHub-Prüfungen waren erfolgreich.
- Auf DEV und Stage vor und nach dem Wechsel mit temporären PostgreSQL-Tabellen
  geprüft. Der Geschwisterfall funktioniert erst nach dem Wechsel. Falscher
  Nachname und gesperrte Zuordnung blieben ausgeschlossen. Die Umgebungen
  behalten ihre unterschiedlichen bestehenden Prüfungen für das Leserecht.
- PROD-Release `04a70eb85772447aa3c5cd17ec86d570`, inspect
  `08c10aa39f6f4d7d8d2564304df91bba`, check `a9e573bd793f4db696bd96cba9d6f8fc`,
  apply `339cbfdb5c0e4c0f8d9fd3667e380b3b`. Keine Änderung von Schema,
  Konten oder Dossierdaten durch den Release. Bei Rückbau die drei
  gesicherten Dateien unter family-login-20261225 je Umgebung mit dem
  aktuellen Stand vergleichen und für PROD erneut den Wrapper verwenden.
- Vergleich auf PROD nach Login-Adresse bei aktiven Minderjährigen mit
  genehmigter, zeitlich gültiger, zum Login zugelassener gesetzlicher
  Vertretung durch eine Person. Mit den gespeicherten Namensbestandteilen
  waren zuvor 260 von 295 Gruppen zuordenbar, danach 279. Keine Regression
  im Vergleich. 16 Gruppen erfordern Prüfung. Der Abgleich simuliert die
  Kandidatensuche, keine E-Mail-Bestätigung oder tatsächliche Anmeldung.
  Personenbezogene Listen bleiben ausserhalb des Repositorys.

## Einmalige Erinnerungen

39 neue Aktivierungslinks über Keycloak, vier Anmeldehinweise über den
SVS-Graph-Transport und ein neuer Bestätigungslink für eine nachweislich
noch nicht abgeschlossene App-Erstregistrierung. Zwei Konten ohne Freigabe
ausgeschlossen. Versandannahme ist kein Zustellnachweis. Keine
automatische Wiederholung. Die allgemeinen Mail-Sperren bleiben unverändert.

## Push

Der mobile Commit `6f073d8` bietet die Geräteeinrichtung nach interaktiver
Keycloak-Anmeldung an. Sieben Tests in device_setup_flow_test.dart bestanden.
Build 56 enthält die Änderung noch nicht. Ein neues signiertes Paket und
die Abnahme auf physischen Geräten bleiben erforderlich. Vorher können
Benutzer Mitteilungen im Profil aktivieren.
