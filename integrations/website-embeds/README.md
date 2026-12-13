# ClubUnio Website-Add-ons für DEV

WordPress, Joomla und TYPO3 binden dieselbe öffentliche ClubUnio-Publikation
ein. Das Ausgabeformat ist responsives HTML mit DE/EN und kommt ohne
JavaScript, CMS-seitige API-Schlüssel oder zusätzliche Datenbankmigration in
ClubUnio aus. Figma enthält editierbare
[Desktop-](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=88-2632),
[Mobil-](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=88-2646)
und [Editor-Layouts](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=88-2660).
Das [Sponsor-Layout](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=91-2542)
zeigt Name und optionales Logo.

## Publikation einrichten

In der DEV-Konfiguration `CLUBUNIO_WEBSITE_EMBEDS_ENABLED=true` und
`CLUBUNIO_WEBSITE_EMBED_PUBLICATIONS` setzen. Letzteres ist ein JSON-Objekt
aus Veröffentlichungs-IDs. Eine ID besteht aus 32 kleinen Hexadezimalzeichen
und lässt sich mit `php -r "echo bin2hex(random_bytes(16));"` erzeugen. Nur
für freigegebene DEV-Testvereine und deren tatsächlich verwendete
Einbettungsdomains konfigurieren. Beispiel ohne produktive Daten:

```json
{
  "73b689af4f6862f5be822d8f693e6b2b": {
    "tenant_id": 123,
    "feed": "training-times",
    "frame_origins": ["https://cms.example"],
    "team_id": 456,
    "accent": "#164b8a"
  }
}
```

| Feed | Ausgegeben |
| --- | --- |
| `fixtures` | Aktive für die Anzeigetafel freigegebene Spiele der nächsten drei Monate und der Platz. Die Aktivierung dieses Feeds veröffentlicht diese Daten auch für die Website. |
| `training-times` | Sichtbare Trainingszeiten der aktiven Saison im geltenden Trainingsplan. Optional mit `team_id`. |
| `teams` | Aktive Teams der aktiven Saison ohne Personenlisten. Optional mit `team_id`. |
| `facility-status` | Status aktiver Anlagen. |
| `membership` | Link zum bestehenden ClubUnio-Anmeldeformular, sofern die Anmeldung des Vereins freigegeben ist. |
| `agenda` | Titel und Termine aktiver bevorstehender Vereinsereignisse aus der expliziten Liste `event_ids`. |
| `sponsors` | Freigegebene Einträge aus `sponsors`. Ein Name kann als Text oder zusammen mit einem öffentlich freigegebenen Logo als Objekt `{"name":"Muster AG","logo":"/images/sponsors/muster.png"}` eingetragen werden. Logos müssen als PNG, JPEG oder WebP auf derselben ClubUnio-Adresse unter `/images/` oder `/brand/` bereitliegen. |

Öffentliche URL `https://dev.clubunio.ch/api/v1/website-embeds/<ID>/de`
oder `/en`. Eine direkte Navigation funktioniert ebenfalls. Die
`frame_origins` bestimmen über Content Security Policy, welche HTTPS-Ursprünge
die URL einbetten dürfen. Der Inhalt selbst ist zur Veröffentlichung bestimmt
und die ID ist kein Zugangsschutz. Alle Ausgaben sind auf den konfigurierten
Verein und Feed beschränkt. Pro Widget werden bis zu 50 Einträge angezeigt.

Entfernen der Publikation oder Abschalten der Funktion und Erneuern des
DEV-Konfigurationscaches widerruft die URL. Der Endpunkt antwortet mit
`Cache-Control: private, no-store`. Der bestehende Status von Website-API,
SSO und Mitgliederportal bleibt in der Verantwortung der jeweiligen Systeme.

## CMS-Pakete bauen und verwenden

```text
python integrations/website-embeds/build.py storage/framework/testing/website-embeds-build
python integrations/website-embeds/verify.py
```

- **WordPress** installiert `clubunio-embed-wordpress.zip` als Plugin. Block
  «ClubUnio» im Editor einsetzen und URL eintragen. Alternativ
  `[clubunio_embed url="https://dev.clubunio.ch/api/v1/website-embeds/<ID>/de" height="480"]`.
- **Joomla** installiert `mod_clubunio_embed.zip` als Site-Modul und
  platziert es mit URL und Höhe an der gewünschten Modulposition.
- **TYPO3 13 LTS** installiert `clubunio_embed.zip` als Extension. Im
  Composer-Projekt das entpackte Paket als lokale Repository-Quelle
  aufnehmen und `clubunio/website-embed` installieren. Danach die beiden
  Felder per Schema-Update für `tt_content` ergänzen, das statische
  TypoScript «ClubUnio Embed» einbinden und das Inhaltselement platzieren.
  Beim Rückbau Inhaltselemente entfernen oder auf eine andere Darstellung
  migrieren. Der Schema-Entzug folgt separat.
- **Andere Websites** verwenden einen iFrame, dessen `src` die URL oben und
  dessen `title` eine verständliche Bezeichnung ist. Ein direkter Link dient
  als Alternative, falls die Website iFrames einschränkt.

Das CMS benötigt einen freigegebenen Einbettungsursprung. Ein getrennt
gehosteter Vorschauursprung braucht eine eigene Eintragung. Die Manager der
Zielwebsite vergeben ihre bestehenden CMS-Editorrechte für die Einbettung.
Für separates öffentliches Probetraining fehlt im Bestand ein eigener
Anmeldeeinstieg. Die CMS-seitige Suchmaschinenprojektion benötigt ebenfalls
einen eigenen Datenvertrag. `verify.py` prüft in der CI den reproduzierbaren
Archivbau und die Manifeste.

Lokal auf frisch eingerichteten Wegwerf-Installationen geprüft:

- WordPress 7.2 mit MariaDB: Plugin-ZIP installiert und aktiviert, Block und
  Shortcode im WordPress-Renderer geprüft, Paket erneut installiert und danach
  erfolgreich deaktiviert und entfernt.
- Joomla 5.4.12 mit MariaDB: ZIP installiert, per Upgrade erneut eingespielt,
  veröffentlichtes Modul per lokalem HTTP abgerufen und per Joomla-CLI entfernt.
- TYPO3 13.4.41 mit SQLite: Paket aus dem ZIP per Composer installiert, Site
  eingerichtet und Erweiterungsfelder im Schema bestätigt. Gültige und
  ungültige URLs über den nativen TYPO3-Renderer geprüft.

Reale Browserabnahme und Einbettung auf freigegebenen CMS-DEV-Domains folgen
beim Pilot.
