# Mobile-Anhaenge: PROD-Lesezugriff und kompakte Darstellung

04.12.2026: Drei vom Betreiber gemeldete historische Anmeldeanhaenge geben503
zurueck. Native Diagnose als App-Benutzer: globaler Azure-Leseadapter deaktiviert,
kein globaler Key; bereits verschluesselt importiertes Vereinsprofil inaktiv.
Eine rein prozesslokale Leseprobe mit diesen vorhandenen Credentials liefert
dreimal200/image/jpeg. Keine Blob-Dateien oder Personenstammdaten veraendert.

Korrektur: Nur der konfigurierte Altverein darf fuer die vier festen historischen
Pfadgruppen auf sein eindeutiges, verschluesseltes Azure-Quellprofil im Container
svs-prod-private zurueckgreifen. Kein neuer Key, keine Aktivierung des Profils,
kein globales Umstellen des Uploadziels. Azure-SAS nur HTTPS/Lesen, begrenzte
Bytes/Timeouts, keine Weiterleitung. Fremde Mandanten, Profilpfade und andere
Container bleiben gesperrt; mehrdeutige Quellen liefern weiterhin keinen Zugriff.

Lokal13 gezielte Tests/94 Assertions erfolgreich. PROD-Freigabe wird ausschliesslich
ueber inspect/check/apply des Importvertrags-Gates ausgefuehrt, code-only ohne DDL.
Ownerhelper prueft exakte Vorherhashes, erhaelt ACLs/Konfiguration und nimmt den
eigenen Dateitausch bei Fehlern zurueck. Native Nachabnahme liest nur die drei
gemeldeten Dateien als App-Benutzer, keine Provider-Schreiboperationen.

Status: Korrektur vorbereitet, PROD-Deployment/Abnahme noch ausstehend.
Die reale Bildervorschau im neu gebauten iPhone-Client ist separat abnehmen.
Mobile-Darstellung und Buildbedarf werden im eigenen Mobile-Repository gefuehrt.
