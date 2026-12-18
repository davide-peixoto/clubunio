# Spesenfreigabe am 18.12.2026

Backend 3b7ada6d auf DEV, Stage und PROD. Die App ab ae4a891 fragt
nur bei Ablehnung (R) nach einer Begründung von 10 bis 500 Zeichen.
Die normale Statusbestätigung bleibt bestehen. Frühere App-Versionen
zeigen den alten Dialog weiterhin. Die API akzeptiert deren Prüfvermerke.

## Bestand und Migration

Nur beim Wechsel F nach Z sind unveränderte Importpositionen ohne
Spielkategorie, Spiel-ID und Ausnahme von der nachträglichen SFV-Pflicht
ausgenommen. Freigabe und Import müssen vor dem 07.12.2026 liegen.
Legacy-ID, Revision 1 und identische Erstellungs- und Änderungszeit sind
erforderlich. Andere Positionen desselben Belegs werden regulär geprüft.
Die Regel zu begründeten Spielausnahmen für neue Positionen bleibt bestehen.
Keine DDL, Datenkorrektur, Zahlung oder automatische Statusänderung.

## Nachweis

PROD-Gate 4c3ba203f8a596659f9caa08e271b0a3 mit inspect, check und apply.
369 Bestandsprüfungen je Kopie, keine geänderten Tabellen.
Schema b59e3723491dc81f3f47c43b6ef095e40530235ebb5a7f7d0f351e290f2681e7.
Alle vier PHP-Dateien stimmen auf den drei Instanzen überein, HTTPS /up 200.
DEV und Stage mit synthetischen Positionen geprüft. Auf PROD wurde
die fehlende Zuordnung an einer importierten Dressreinigung lesend
reproduziert. Die Freigabeprüfung akzeptiert den unveränderten Bestand.
Beträge, Kontozuordnung, Belegpflicht und offene Uploads geprüft.
Den echten Statuswechsel führt die berechtigte Person selbst aus.
Bei Rücknahme die gesicherten vier Vorgängerdateien über ein neues
geprüftes Release einspielen und die App-Kompatibilität berücksichtigen.
