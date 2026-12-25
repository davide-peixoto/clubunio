# ERPNext Desk auf Stage · Frappe 16

Der Pilot 253 verwendet das ClubUnio-Theme v5. Für weitere **isolierte Stage-Sites** ist die Installationsfolge identisch. Jede Site erhält ihre eigenen Dateien und Einstellungen. Der Sprachimport ist explizit auf die beiden Test-Sites 253 und 264 begrenzt. Keine Freigabe für PROD.

## Dateien und Konfiguration

Alle Dateien in das Verzeichnis `public/files` der jeweiligen Frappe-Site kopieren. Vorhandene abweichende Inhalte nicht überschreiben. Für neue Versionen neue Dateinamen verwenden.

| Quelle | Dateiname auf der Site |
| --- | --- |
| `deploy/erpnext-theme/desk.css` | `clubunio-desk-v5.css` |
| `public/brand/blue-v1/clubunio-symbol.svg` | `clubunio-symbol-v1.svg` |
| `public/brand/blue-v1/clubunio-logo-horizontal.svg` | `clubunio-horizontal-v3.svg` |
| `public/brand/blue-v1/clubunio-logo-horizontal-white.svg` | `clubunio-white-v3.svg` |
| `resources/brand/blue-v1/clubunio-app-icon-32.png` | `clubunio-app-icon-32.png` |

Auf 253 bestand `app_include_css` vor dieser Aktualisierung allein aus `/files/clubunio-desk-v4.css`. Diesen Eintrag durch `/files/clubunio-desk-v5.css` ersetzen. Auf leeren Sites eine Liste mit dem neuen Eintrag anlegen. Andere Styles erhalten. Das Feld `Website Settings.favicon` verwendet `/files/clubunio-app-icon-32.png`. Nur den Cache der betroffenen Site leeren und die Laufzeit des lokalen Frappe-Konfigurationscaches abwarten. Prüfen, dass Frappe den versionierten CSS-Link einbindet und die Asset-Dateien innerhalb der angemeldeten Sitzung verfügbar sind.

Bei einem Rückbau auf 253 den vorherigen CSS-Eintrag wieder einsetzen und den Site-Cache leeren. Alte Assets mindestens bis zum Ende bestehender Sitzungen aufbewahren. Der Wechsel von v4 zu v5 benötigt keine Datenbankmigration. Für Einträge im Sprachkatalog gilt der separate [Prüf- und Rückbauplan](../erp-readiness/design/README.md).

## Verhalten

Im angehefteten Desktop-Dock ergänzt die Wortmarke das bereits sichtbare U. Eine eigene Regel behandelt die App-Auswahl. Auf schmalen Bildschirmen steht das U am aufklappbaren Seitentitel. Die mobile Modulauswahl darf lange Namen umbrechen. Die Navigationszeilen sind mindestens 44 CSS-Pixel hoch. Das dunkle Design verwendet die helle Wortmarke und einen eigenen Fokusring. Primäre Seitenaktionen berücksichtigen sowohl die bisherigen Buttons als auch Frappe Espresso. Rote und deaktivierte Espresso-Aktionen bleiben unverändert.

[Stand der Prüfung und Grenzen](../erp-readiness/design/README.md)
