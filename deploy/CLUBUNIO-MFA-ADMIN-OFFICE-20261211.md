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

Abnahme vor Auslieferung: 89 fokussierte Tests mit 330 Assertions,
DE/EN-Katalogprüfung und PHP-Syntax für alle drei PROD-Varianten. Die
Providerantworten in den Tests sind simuliert. PROD-Auslieferung und
Laufzeitnachweis stehen aus. Der verpflichtende PROD-Release-Gate benötigt
einen frischen, lesenden Quell-Snapshot.
