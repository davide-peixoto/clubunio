# ClubUnio: Social-Media-Angaben und rechtliche Links

Facebook: https://www.facebook.com/clubunioch/; Instagram:
https://www.instagram.com/clubunio/. Öffentliche Marke ClubUnio, Anbieter
ClubUnio Teixeira Peixoto, Einzelunternehmen von Davide Jose Teixeira Peixoto,
Hofstettenweg 13, 4450 Sissach. Kontakt info@clubunio.com.

Facebook-Impressum und Social-Datenschutzhinweis wurden gespeichert;
Geschäftsadresse und Instagram-Verweis ergänzt. Instagram-Bio nennt die Firma;
Geschäftskontakt und Adresse sind gespeichert. Bestehende Facebook-Verknüpfung
war bereits eingerichtet. Keine neue Zugriffsdelegation, Werbung oder Einladung.

## Website und Veröffentlichung

DE/EN `/legal` bündelt Impressum, Kontakt, Verweise auf Datenschutz und die
Social-Media-Information. `/privacy#social` ergänzt Kommunikation,
Seitenstatistiken, Meta-Verantwortung und Betroffenenkontakt. Falsche GmbH-Angaben
werden durch den bestätigten Einzelfirmennamen ersetzt. Keine Register-/UID-
Nummer, Versicherung oder pauschale Haftungsbefreiung wird behauptet.

Der Release verändert ausschliesslich Root/DE/EN-Footer, zwei Datenschutzseiten
und zwei neue Legal-Seiten. Bestehende Startseiteninhalte bleiben abgesehen vom
Footerlink erhalten. Anfragehandler, CAPTCHA, Consent, SMTP, CRM-Timer,
Integrationsskripte und Bilder werden per Hash und ACL geschützt. Kein
App-Runtime-Update, Schema- oder Fachdatenwechsel. Die fremden laufenden
Erweiterungen der Zahlungshinweise sind nicht Teil dieses Commits oder Releases.

Vor Veröffentlichung: vollständige isolierte Tests über den Push-Hook und
versiegeltes PROD-Gate mit frisch wiederhergestellter ClubUnio-PROD-Kopie.
Privater Plan, Sicherung und Nachweise:
`/root/clubunio-releases/social-legal-20261222/`.
Rollback nur für die sieben Webdateien aus den gesicherten Vorherbildern über
einen neu geprüften Release; keine Datenbankrücksetzung.

Instagram erlaubt das Website-/Linkfeld im aktuellen Desktop-Web nicht zu
bearbeiten. Der klickbare Link zu `/de/legal` ist deshalb erst nach tatsächlicher
App-Eintragung als erledigt zu führen. Keine vollständige Finalisierung behaupten,
solange dies oder die öffentliche Website-Abnahme noch offen ist.

## Veröffentlichung und Abnahme am 22.12.2026

Sieben Webdateien über das versiegelte Gate veröffentlicht. Frische Kopie,
Schema- und Bestandsvergleich bestanden; keine Daten-/Schemaänderung. Acht
geschützte Handler-/Skript-/Assetdateien einschliesslich ACLs unverändert.
Vier öffentliche HTTPS-Abnahmen für Legal und Datenschutz DE/EN erfolgreich;
keine GmbH-Bezeichnung mehr. Prüfbeleg:
`deploy/evidence/social-legal-20261222.json`.

Der erste Installationsversuch stoppte vor Veröffentlichung wegen fehlender
Traverse-Rechte auf dem neuen öffentlichen Verzeichnis. Alle fünf bestehenden
Webdateien waren unverändert. Nach gezielter Korrektur für die Webdienstkonten
wurden Installer und Plan neu versiegelt und Check/Apply auf frischen Kopien
wiederholt. Private Erstversuchsbelege bleiben erhalten.

Facebook-Datenschutzlink `/de/privacy/#social` und Impressum mit vollständiger
Firma, Inhaber, Anschrift, Telefon, E-Mail und `/de/legal/` gespeichert und
sichtbar nachgelesen. Instagram zeigt das Logo, die Firmenbio und Geschäfts-
adresse; E-Mail und Telefon sind im professionellen Profil gespeichert.
`clubunio.com/de/legal` steht als Text in der Bio. Ein klickbarer Profil-Link
ist weiterhin in der mobilen Instagram-App einzutragen; das Desktop-Webfeld
ist ausdrücklich deaktiviert. Öffentlicher Link und Titel für diesen Schritt:
`https://www.clubunio.com/de/legal/`, «Impressum & Datenschutz».

Vor dem Code-Push bestand der vollständige isolierte Lauf: 3040 Tests,
160051 Assertions; 1297 bestehende native Opt-in-Tests im Offline-Modus
übersprungen. Keine Assertions oder Skips für diesen Release abgeschwächt.
