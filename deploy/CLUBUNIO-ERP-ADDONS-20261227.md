# Website-Add-ons im ClubUnio-Wissen · 27.12.2026

[Support → Wissen → Website-Add-ons](https://app.clubunio.com/help?tab=knowledge#website-addons)
enthält durchsuchbare Anleitungen auf Deutsch und Englisch für WordPress,
Joomla und TYPO3 (Beta). Jede Anleitung enthält Voraussetzungen, Installation,
Einbindung, Fehlerhilfe und ein ZIP der Version 0.1.0 mit SHA-256.

Der Zugang läuft über die Websitzung eines aktiven persönlichen ClubUnio-Kontos.
Die Vereins- und Plattformansichten behalten ihre jeweiligen Rollenprüfungen.
Gäste, reine API-Konten und Stellvertretung per Impersonation erhalten keine
Pakete. Die Anleitungen sind getrennt vom öffentlichen Katalog und der KI-Suche.
Die Texte werden in `lang/{de,en}/website_addons.php` gepflegt. Es gibt keine
zusätzliche Veröffentlichung im Frappe Wiki.

## Betrieb und Rückweg

Die drei geprüften Pakete aus dem CMS-Rollout liegen ausserhalb des Webroots
unter `resources/`. Bei jedem Abruf prüft WebsiteAddonKnowledge die Sitzung,
den Paketnamen und die hinterlegte Prüfsumme. Antworten sind privat und mit
`no-store` markiert. Für Updates die geprüften Pakete und Hashes gemeinsam
ersetzen und die Tests in `deploy/owner-support-pilot/addons-release/` wiederholen.
Keine ZIPs oder Prüfsummen mehr nach `public/downloads/clubunio` kopieren.

Das bisherige öffentliche Verzeichnis liegt im privaten Release-Backup
`before/old-public-downloads`. Bereits bezogene Kopien können weiter existieren.
Bei Rücknahme die vorherigen Dateien aus dem Backup über den Releaseprozess
wiederherstellen und neue Dateien entfernen. Alte öffentliche Pfade gesperrt
lassen und anonyme HTTP-Prüfungen wiederholen.

## Freigabenachweis

- Quellstand `3ee9b13dfff810c67f01fb7429189f8ea7019551`, vollständige Offline-Prüfung und GitHub Actions.
- DEV, Stage und PROD mit Prüfsummen der drei Archive, nativen Lesetests
  mit simuliertem Sitzungskontext und anonymen HTTP-Abrufen geprüft.
- Release `3dbde794d45b4717bcc3063977ba4e6b`, Plan `a09f19ff0d1b82f0aa2bb0f6e7719cd70c27ff1e45f0ff2333cabe20c751c868`.
- Schema `94d2f77e9cc751cf0ea9644bb0e052565c8fb747534d15629f2f828a98f796f8`. Keine Migration und keine fachlichen Datenänderungen.
- `inspect-91c083d70da846cab15905f837dad187`, `check-d85709f8dcb64ee483b88f285958b745`,
  `apply-9dfadb855d4c4a77929f2fbe28b910a2`.
- PROD mit 377 nativen Prüfungen und ohne Abweichungen der Laufzeitdateien.
  Gäste erhalten HTTP 403 für alle drei Downloads und HTTP 404 für alle
  vier alten Dateien. Die öffentliche Hilfe zeigt keine Add-on-Artikel.
