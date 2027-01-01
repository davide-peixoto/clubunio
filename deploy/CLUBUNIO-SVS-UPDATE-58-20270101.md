# My SV Sissach – Update-Hinweis auf PROD am 01.01.2027

Der Betreiber hat die Abnahme beider Vereinsbuilds bestätigt. Die Schweizer
Store-Seiten zeigen 2.0.2. Im PROD-Katalog wurden ausschliesslich die beiden
Versionen von 2.0.1 (56) auf 2.0.2 (58) angehoben. Die Ziele bleiben gleich.

- [iOS](https://apps.apple.com/ch/app/my-sv-sissach/id6792790926) für `com.my.sportvereinSissach`
- [Android](https://play.google.com/store/apps/details?id=com.my.sportvereinsissach) für `com.my.sportvereinsissach`

ClubUnio 0.1.0 (38) bleibt bis zum Firmeneintrag und zur ausdrücklichen
Produktionsfreigabe ohne Eintrag. DEV, Stage und die Stores blieben unverändert.

## Releasebeleg

- Release `b573a61027b14f69ad2ef8884a472abc` auf Basis von `de8814266a2f50729d1d64f65d31fc3aaad97179`.
- Plan SHA-256 `9d9e19ed60bf523ce100f65c6d1030e7c46a2dc78724146a481d509e52e185b6`.
- Inspect `93a6b68c3aae42dc99c5740f9cfa43c2`, Check `2b57ef020d2d4d1290ea44993562788b`, Apply `141e80d2089d4c4084accd8e7a18b786`.
- PROD-Gate auf frischer Kopie bestanden, 377 native Prüfungen, keine geänderten Tabellen oder Laufzeitabweichungen.
- Katalog und Konfigurationscache aktualisiert. Übrige Werte und Zugriffsrechte blieben erhalten.
- Rücknahme über einen neuen geprüften Releaseplan. Nur die beiden Versionspaare aus der gesicherten Vorgängerkonfiguration zurücksetzen und den Bootstrap erneut prüfen.

## Prüfung

HTTPS-Bootstrap unter `/api/mobile/v1/public/bootstrap` auf my.svsissach.ch
und app.clubunio.com geprüft. 13 Flutter-Tests mit dem ausgelieferten Katalog
bestanden. Auf beiden Plattformen zeigen 2.0.1 (56) und 2.0.2 (57) den Hinweis
mit dem passenden Store-Ziel. Bei 2.0.2 (58), (59) und ClubUnio (38) bleibt er aus.
Die Linkübergabe war simuliert. Ein Store-Download auf echten Geräten wurde nicht geprüft.
