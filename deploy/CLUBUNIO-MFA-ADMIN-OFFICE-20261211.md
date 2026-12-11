# Pflicht für den zweiten Faktor bei Vereinskonten

Im Vereinslogin gilt die Rollenpflicht für Vereinsadmins und Geschäftsstelle.
Eine dieser Rollen in einem anderen Verein reicht für die Pflicht aus.
Plattformadmins behalten ihren MFA-Schutz. Die Rolle Technische Leitung
und ihre sportliche Zuweisung lösen für sich allein keine Pflicht aus.
Ein bereits eingerichteter zweiter Faktor bleibt erhalten.

ClubUnio verwendet beim Anlegen und Einladen eines Vereinsbenutzers dieselbe
Rollenregel. E-Mail-Bestätigung und Passwortwahl bleiben Bestandteil der
Einladung. Der separate Einladungsweg für Plattformadmins bleibt streng.
Eine Einladung für den reinen Anmeldungsstatus verlangt bei Ersteinrichtung
ebenfalls nur E-Mail-Bestätigung und Passwortwahl.

Beim erneuten Einladen eines Kontos ohne Rollenpflicht entfernt der
Einladungsweg die noch offene Keycloak-Aufgabe zur OTP-Einrichtung.
Alle anderen Aufgaben und eingerichteten Faktoren bleiben erhalten.
Bereits versandte Links enthalten ihre ursprünglichen Aktionen. Der neue
Link entsteht erst, wenn der Betreiber den Versand erneut bestätigt.

## PROD-Auslieferung am 11.12.2026

Der Release-Gate installierte um 22:36 Uhr drei PHP-Dateien aus dem
Quell-Commit `9e7a4dac`. Die Aktivierung erfolgte mit unverändertem Schema.
Der einmalige, lesende PHPMaker-Export lieferte 100 Tabellen mit 56 611 Zeilen.
Die isolierte PROD-Kopie bestand 293 Erhaltungsprüfungen. Abgleich und
Wiederholung meldeten null Einfügungen, Aktualisierungen und Konflikte.

20 native Prüfungen als PROD-App-Benutzer bestätigten die Rollenregel und
die Einladungsaktionen bei simulierten Keycloak-Antworten. HTTPS meldete
HTTP 200. Drei der vier bisherigen Testkonten haben gemäss der wirksamen
Rolle weiterhin MFA-Pflicht. Die Einladungsfunktion bleibt für die manuelle
Bestätigung verfügbar. Dieser Release führte keinen Live-Import, keine
Keycloak-Kontoänderung und keinen Einladungsversand aus.

89 fokussierte Tests mit 330 Assertions, die DE/EN-Katalogprüfung und die
PHP-Syntaxprüfung der drei PROD-Dateien waren erfolgreich. Ein persönlicher
Login über einen frisch versandten Link war nicht Teil der Abnahme.

Die gesicherten Vorherbilder stehen für einen geprüften Rückweg über den
PROD-Release-Gate bereit. [Release-Nachweis](evidence/role-mfa-admin-office-prod-20261211.json).
