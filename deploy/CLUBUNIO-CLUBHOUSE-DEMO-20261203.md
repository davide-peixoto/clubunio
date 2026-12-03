# SV Sissach: Clubhaus-Demodaten auf DEV

Am 03.12.2026 auf Benutzerauftrag ausschliesslich in `clubunio_dev`,
SV Sissach (Mandant 4), drei DEMO-Menuekarten angelegt:

- 21: Softdrinks, sieben Positionen mit CHF-Preisen und Mengen.
- 22: Biere, fuenf Positionen einschliesslich alkoholfrei.
- 23: Kleine Clubhauskueche, acht Positionen: Bratwurst/Brot,
  Cervelat/Brot, Bratwurst/Pommes, Pommes, Burger, Hotdog, Kaesetoast, Salat.

Alle Karten sind Entwuerfe ohne Veroeffentlichung oder Ausgabekanaele;
Gueltigkeit 03.12.2026 bis 31.12.2027. Beispielpreise und illustrative
Allergenangaben sind keine freigegebene Betriebskarte. Titel und Freitexte
sind DE/EN gepflegt. Das bestehende strukturierte Schema hat keine getrennten
Sprachfelder: deutsche Positionsnamen, englische Beschreibungen, zweisprachige
Abschnitts-/Allergenlabels. Vollstaendige englische Karte steht im EN-Freitext;
keine automatische Ersetzung vorhandener Freitexte. Fuer spaetere Signage ist
eine getrennte strukturierte Sprachvariante weiterhin zu implementieren.

Erstellung ueber `ClubhouseMenus::save` mit bestehendem berechtigtem Konto 3,
Anwendungsvalidierung, Audit und Transaktion. CLI-Helfer
`tools/clubhouse-demo-svs-dev.php` prueft Host, Datenbank und Verein vorab,
blockiert externe HTTP-Aufrufe und unterdrueckt Versand/Queues.
Vorhandene Testkarte 6 mit Revision 2 bytegleich erhalten. Keine DDL,
Einstellungen, Rechte, Oeffnungszeiten oder Publikationen geaendert.
Stage/PROD unveraendert, kein Runtime-Release.

Abnahme: 3 Karten/20 Positionen angelegt, gespeicherte Entwurfs- und
Sprachfelder kontrolliert, Bestandsvergleich erfolgreich. Wiederholung:
0 neue Karten/0 neue Positionen. PHP-Syntax und Uebersetzungskatalogpruefung
lokal ausgefuehrt. Keine Browser-/App-Abnahme behauptet.

Rueckweg: ausschliesslich die drei unpublizierten DEMO-Karten 21/22/23
ueber die normale Menueverwaltung archivieren. Testkarte 6 erhalten.
Kein Datenbankrefresh und kein Restore bestehender Vereinsdaten.
