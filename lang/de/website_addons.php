<?php

return [
    'title'=>'Website-Add-ons für Vereine',
    'lead'=>'Mit diesen Paketen zeigst du freigegebene ClubUnio-Inhalte wie Trainingszeiten, Spielpläne, Resultate oder Sponsoren auf eurer Vereinswebsite. Nur angemeldete Nutzer können die Pakete herunterladen. Die eingebetteten Inhalte sind öffentlich. Prüfe deshalb die Freigabe vor der Veröffentlichung.',
    'prepare'=>'Fordere beim ClubUnio-Support die Publikations-URL für euren Verein an. Nenne den gewünschten Inhalt und die genaue HTTPS-Adresse der Website sowie gegebenenfalls der Vorschau. Verwende die vollständige URL mit der 32-stelligen Publikations-ID anstelle von <ID>. Die Endung /de oder /en bestimmt die Sprache. Ein API-Schlüssel ist nicht erforderlich.',
    'download'=>'ZIP herunterladen · :file',
    'wordpress'=>[
        'title'=>'WordPress · ClubUnio Embed 0.1.0',
        'steps'=>[
            'Voraussetzungen sind WordPress ab 6.3, PHP ab 8.2 und das Recht, Plugins zu installieren. Sichere die Website vor der Installation.',
            'Öffne im Dashboard Plugins → Installieren → Plugin hochladen. Wähle die ZIP-Datei, installiere sie und aktiviere ClubUnio Embed.',
            'Öffne die gewünschte Seite im Blockeditor, füge den Block ClubUnio ein und trage die Publikations-URL ein. Alternativ kannst du den folgenden Shortcode mit eurer ID verwenden.',
        ],
    ],
    'joomla'=>[
        'title'=>'Joomla · ClubUnio Embed 0.1.0',
        'steps'=>[
            'Sichere die Website. Das Modul wurde mit Joomla 5.4.12 getestet. Öffne als Administrator System → Installieren → Erweiterungen und lade das ZIP-Paket hoch.',
            'Öffne unter Inhalt → Site-Module das Modul ClubUnio-Einbettung. Trage die Publikations-URL und die gewünschte Höhe ein.',
            'Wähle eine sichtbare Modulposition im Template. Weise die gewünschten Menüpunkte zu, setze den Status auf Veröffentlicht und speichere.',
        ],
    ],
    'typo3'=>[
        'title'=>'TYPO3 13.4 LTS · ClubUnio Embed 0.1.0 (Beta)',
        'steps'=>[
            'Lass die Erweiterung zuerst in einer Testinstallation prüfen. Benötigt werden PHP 8.2 oder neuer aus der Reihe 8.x, TYPO3 13.4 und fluid_styled_content 13.4. Sichere Dateien und Datenbank.',
            'Entpacke die ZIP-Datei im lokalen Paketverzeichnis des Composer-Projekts. Registriere den Ordner als Path-Repository und installiere das lokale Paket clubunio/website-embed mit Composer.',
            'Prüfe die beiden neuen Felder für tt_content im Datenbankschema und übernimm sie. Binde das statische TypoScript «ClubUnio Embed» ein. Leere die Caches.',
            'Platziere das Inhaltselement ClubUnio-Einbettung auf der Seite, trage URL und Höhe ein und kontrolliere die Vorschau.',
        ],
    ],
    'check'=>'Starte mit 480 Pixeln Höhe. Möglich sind 220 bis 1600 Pixel. Prüfe die Darstellung auf Smartphone und Desktop. Bei leerer Anzeige kontrolliere die URL, die Freigabe der Domain und die iFrame-Einstellungen der Website. Ein Fehler 404 kann auf eine ungültige oder widerrufene Publikation hinweisen.',
    'remove'=>'Entferne vor der Deinstallation alle Blöcke, Module oder Inhaltselemente. Um auch den Direktzugriff zu beenden, lass die Publikation beim ClubUnio-Support widerrufen.',
];
