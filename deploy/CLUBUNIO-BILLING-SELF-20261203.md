# Rechnung an Mitglied selbst: altersunabhaengiger Standard

Benutzervorgabe03.12.2026: Mitglied selbst immer anbieten, auch U18 oder ohne
Geburtsdatum. Wo das Formular leer ist, Mitglied selbst vorbelegen. Bestehende
Vertretungsauswahlen bleiben erhalten.

Die gemeinsame Servicevalidierung und Zustellidentitaet enthalten keine
Alters-/Firmenbedingung mehr. Mitgliederdossier, Neuerfassung, gefuehrte Erfassung,
Anmelde-/Aufnahmeformulare sowie Portal/oeffentliche Anmeldung nutzen denselben
Standard. Oeffentliches JavaScript entfernt die Option nicht mehr nach Aenderung
des Geburtsdatums. DE/EN-Fehlermeldung verlangt nur eine gueltige Zustell-E-Mail.
Die vorhandene Vertreter-, Einwilligungs-, Rechte- und Versionspruefung bleibt.

Leere vorhandene Formularwerte werden beim Oeffnen vorbelegt und bei regulaerem
Speichern kanonisch gespeichert. Das blosse Anzeigen schreibt keine Dossiers um;
bereits nominierte Vertretungen werden nicht automatisch auf Mitglied geaendert.
Keine pauschale Wiederholung historischer Migrationen und keine neue Rechnung.
Flutter-Quellcode mit gleichem Verhalten; bereits erstellter Androidbuild26
enthaelt diese spaetere Korrektur noch nicht. Kein Store-Upload.

Abnahme:169 Backendtests/1189 Assertions erfolgreich;28 Flutter-Vertrags-,
Adapter- und Widgettests erfolgreich. DE/EN3079 Schluessel geprueft.
DEV:14 exakt gepruefte Dateien installiert,25 native Rollbackchecks erfolgreich,
0 externe Lieferungen, geschuetzte Konfiguration erhalten. Health und neues
JavaScript HTTPS200. Cachekennung des oeffentlichen Scripts auf billing-self-v3
erhoeht, damit ein alter Browsercache die Altersregel nicht weiter ausfuehrt.
Sicherung: /root/clubunio-releases/billing-self-dev-1796336290071413591.
[Aggregierter Beleg](evidence/billing-self-dev-20261203.json).
Die interaktive Chrome-Nachabnahme wartet weiterhin auf die erneut freigegebene
Browserverbindung; kein nicht ausgefuehrter Browsertest behauptet.
Stage/PROD werden in diesem DEV-Korrekturpaket nicht veraendert.
