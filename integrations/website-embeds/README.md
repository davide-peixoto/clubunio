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

Die erweiterten Layouts sind als editierbare Figma-Frames für
[Mannschaft Deutsch](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=99-2542),
[Mannschaft Englisch mobil](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=99-2589),
[Vorstand](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=99-2624),
[Vereinsfunktionen mobil](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=99-2653)
und [Matchcenter](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=99-2672) vorhanden.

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
| `teams` | Aktive Teams der aktiven Saison. Optional mit `team_id` und `team_links` für Verweise auf freigegebene Teamdetails. |
| `team-detail` | Name und Saison des Teams aus `team_id`, sichtbare Trainingszeiten und optionale Inhalte. Konfiguration über `team_photo`, `staff_assignment_ids`, `player_assignment_ids`, `fixture_ids`, `result_ids` und `sponsors`. |
| `trainers` | Name und Rolle der freigegebenen aktiven Teamstaff-Zuordnungen aus `staff_assignment_ids`, mit Teamname und optionalem `team_id`-Filter. |
| `board` | Name und Funktion aktiver Vereinsmitglieder mit Vorstandszuordnung aus `function_assignment_ids`. |
| `officials` | Name und Funktion aktiver Vereinsmitglieder mit weiteren Vereinsfunktionen aus `function_assignment_ids`. |
| `results` | Resultate von freigegebenen Spielen aus `result_ids`. Verwendet in Social Studio erfasste Resultate, deren Spielangaben unverändert sind. |
| `match-centre` | Spielplan aus `fixture_ids` und Resultate aus `result_ids`, jeweils für aktive Spiele mit Anzeigetafelfreigabe. |
| `facility-status` | Status aktiver Anlagen. |
| `membership` | Link zum bestehenden ClubUnio-Anmeldeformular, sofern die Anmeldung des Vereins freigegeben ist. |
| `agenda` | Titel und Termine aktiver bevorstehender Vereinsereignisse aus der expliziten Liste `event_ids`. |
| `sponsors` | Freigegebene Einträge aus `sponsors`. Ein Name kann als Text oder zusammen mit einem öffentlich freigegebenen Logo als Objekt `{"name":"Muster AG","logo":"/images/sponsors/muster.png"}` eingetragen werden. Logos müssen als PNG, JPEG oder WebP auf derselben ClubUnio-Adresse unter `/images/` oder `/brand/` bereitliegen. |

Für `team_links` verbindet ein JSON-Objekt Team-IDs mit den IDs ihrer
`team-detail`-Publikationen, etwa `{"456":"73b689af4f6862f5be822d8f693e6b2b"}`.
Ziel und Liste müssen zum selben Verein gehören. Die Detailseite öffnet sich
in einem neuen Tab und übernimmt die Sprache der Teamliste.

Bei Personenlisten werden IDs der Zuordnungen aus `team_staff`,
`team_players` oder `member_functions` konfiguriert. Bei einer leeren Liste
bleibt der jeweilige Abschnitt leer. Kader zeigen Vorname und Initial des
Nachnamens. Teamstaff und Vereinsfunktionen zeigen Name und öffentliche Rolle.
Kontaktdaten, Geburtsdaten und interne IDs der Zuordnungen fehlen in der
HTML-Ausgabe. Bei einem Saisonwechsel müssen die neuen Teamzuordnungen für
die Website freigegeben werden. Fotos folgen denselben Anforderungen wie
Sponsorenlogos. Die Redaktion gibt Bilder und Personenlisten je Publikation
frei und wählt für teambezogene Matchmodule die zugehörigen Spiel-IDs aus
`competitions` aus.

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

Die erweiterte Ausgabe wurde auf dem Pi gegen ClubUnio DEV mit
synthetischen PostgreSQL-Daten geprüft. Der
[`check-website-embeds-dev.php`-Prüfer](../../deploy/check-website-embeds-dev.php)
prüft Mannschaft, Funktionsrollen, Spielplan, Sprachwechsel,
Einbettungsursprung und Datenbegrenzung in einer zurückgerollten
Transaktion. Das erzeugte Test-HTML wurde in Chrome bei 390 und 680 Pixel
Breite ohne horizontalen Überlauf gerendert.

## Öffentlicher DEV-Pilot mit synthetischen Daten

Der Pi bedient das vorgesehene Pfadpräfix auf `dev.clubunio.ch` über HTTPS.
Eine eigene Laravel-Instanz liest ausschliesslich die separate PostgreSQL-
Datenbank des Pilots. Das Datenbankkonto hat nur Leserechte. Die bestehende
ClubUnio-Auslieferung und die Vereinsdaten sind vom Pilot getrennt. Eine
Beispiel-URL zeigt die [synthetische Mannschaft](https://dev.clubunio.ch/api/v1/website-embeds/431ece0f0691463a91485691cd2e2735/de).
Auch Teams, Trainer, Vorstand, weitere Vereinsfunktionen und das
Matchcenter sind unter den IDs in
[`publications.php`](../../deploy/website-embed-dev-pilot/publications.php) abrufbar.

Die Frame-Policy erlaubt den Testursprung `https://cms-pilot.test`. Der
[`browser-probe.mjs`-Prüfer](../../deploy/website-embed-dev-pilot/browser-probe.mjs)
lädt dort von den drei CMS gerenderte Dateien `wordpress.html`, `joomla.html`
und `typo3.html`. Per Chrome DevTools werden nur die lokalen Testseiten unter
den `.test`-Adressen bereitgestellt. Die iFrames laden das tatsächliche
DEV-HTTPS-Ziel. Der Prüfer kontrolliert den sichtbaren Inhalt, den
horizontalen Überlauf und eine blockierte Einbettung vom unfreigegebenen
Ursprung. WordPress 7.2 mit Gutenberg, Joomla 5.4.12 und TYPO3 13.4.41
bestanden in Chrome bei 390 oder 680 Pixel Breite. Elf zusätzliche HTTPS-
Prüfungen bestätigten die sechs Publikationen, abgewiesene Varianten und
den bisherigen Frame-Schutz von `/up`. Öffentlich erreichbare Vereins-
CMS-Domains brauchen weiterhin eine ausdrückliche Freigabe je Publikation.

Der Installations- und Rückweg steht im
[DEV-Betriebsleitfaden](../../deploy/website-embed-dev-pilot/README.md).

## Abgleich mit der Vereinswebsite

Die Themen und Inhaltsstruktur orientieren sich an den öffentlichen
[Teamprofilen](https://www.svsissach.ch/teams/aktiven-herren/1te-mannschaft),
dem [Matchcenter](https://www.svsissach.ch/matchcenter), dem
[Vorstand](https://www.svsissach.ch/organisation/vorstand), der
[Trainerübersicht](https://www.svsissach.ch/organisation/trainer) und den
[Vereinsfunktionen](https://www.svsissach.ch/organisation/funktionen) des
SV Sissach. Automatische SFV-Ranglisten und Endresultate, Teamkategorien,
öffentliche Funktionskontakte und Probetraining bleiben beim DEV-Pilot als
separate Bausteine offen.

Die Abnahme mit dem öffentlichen SV-Sissach-Auszug prüfte zwei Teams
(4. Liga und 1. Liga Frauen), Präsidium und Materialleitung, das Spiel
gegen SC Fulenbach am 13. Februar 2027 um 16 Uhr und das 6:1 gegen den
FC Birsfelden vom 31. Oktober 2026. Die fünf Publikationen umfassten
Teamübersicht, Teamprofil, Vorstand, Vereinsfunktionen und Matchcenter.
[Teamübersicht](https://www.svsissach.ch/teams) · [Teamprofil und Spielresultat](https://www.svsissach.ch/teams/aktiven-herren/1te-mannschaft) · [Veröffentlichte Vereinsrollen](https://www.svsissach.ch/organisation/vorstand) · [Spielplan](https://www.svsissach.ch/matchcenter)

WordPress 7.2 erzeugte den Gutenberg-Block und den Shortcode. Eine frische
Joomla-Installation mit Version 5.4.12 lieferte das veröffentlichte Modul
über ihr Frontend. TYPO3 13.4.41 renderte das Inhaltselement. Chrome lud alle
15 Kombinationen am freigegebenen Testursprung über das tatsächliche
DEV-HTTPS-Ziel bei 390 oder 680 Pixel Breite. Auf einem anderen
Testursprung blockierte die Frame-Policy für jedes CMS die Einbettung.
Alle fünf Publikationen waren auf Deutsch und Englisch erreichbar. Der
Auszug enthielt keine Kontaktfelder. Nach der Abnahme lieferten die
temporären Publikationen HTTP 404. Der bestehende synthetische Pilot
antwortete weiterhin mit HTTP 200.
