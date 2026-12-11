# Website: neue Funktionen und Sicherheit (11.12.2026)

Die kompakte DE/EN-Startseite beschreibt Elternzugriffe, Spesen aus geteilten
Belegen, KI-Unterstützung mit Vereinsfreigaben und die eigene Domain samt
Vereinsauftritt beim Login. Drei bestehende Demoaufnahmen und Lightbox bleiben
erhalten. Keine detaillierte technische Produkt-Roadmap auf der Website.

Ein kurzer Sicherheitsbereich erklärt rollenbezogene Zugriffe, Web-MFA,
HTTPS, Uploadprüfung und verschlüsselte Sicherungen mit Wiederherstellung.
Cloudflare wird ausdrücklich als zusätzliche Schutzschicht **zum öffentlichen
GoLive** beschrieben: DDoS-Abwehr, WAF und Regeln gegen missbräuchliche
automatisierte Anfragen. Kein bereits aktiver Zonenschutz, bezahlter Tarif,
Zertifizierung oder lückenlose Schutzgarantie wird behauptet. Die aktuelle
DNS-Einrichtung ersetzt die geplante Proxy-/Regelaktivierung nicht.

Vor öffentlichem GoLive: passenden Tarif wählen, Proxy und Schutzregeln
aktivieren und Login, App/API, Uploads, öffentliche Signage und das Anfrageformular
mit den tatsächlichen Regeln abnehmen. Dieser Websiteauftrag bucht kein Abo
und verändert weder DNS noch Cloudflare-Sicherheitseinstellungen.

Quellen: Sicherheitsrelease vom 25.11., DNS-Einrichtung vom 09.12.,
KI-Plattform-/Elternzugriffsreleases vom 11.12. und Betreiberfreigabe im Chat.
Cloudflare-Funktionsumfang geprüft anhand
https://developers.cloudflare.com/waf/ und
https://developers.cloudflare.com/waf/rate-limiting-rules/.

Releasepaket: ausschliesslich Root/DE/EN-Startseiten und Relaunch-CSS.
Formularhandler, ERPNext-Bridge, SMTP, reCAPTCHA, Consent, vorhandene Bilder
und Datenschutzseiten bleiben byte-/ACL-geschützt. Fremde laufende Änderungen
an den Datenschutzquellen werden weder veröffentlicht noch mitcommittet.
Private Plan-/Abnahmebelege: `/root/clubunio-releases/website-security-20261211/`.
Veröffentlichung ausschliesslich über das versiegelte PROD-Release-Gate mit
frischer Kopie, Schema-/Runtime-Abgleich und Erhaltungstest; vollständige
isolierte Regression und neuer GitHub-Status vor Abschluss der Synchronisierung.
