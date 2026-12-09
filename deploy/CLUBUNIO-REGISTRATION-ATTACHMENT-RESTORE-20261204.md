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

Status: PROD aktiviert, Quellcommit0ab5ca0d, ohne DDL/Datenmigration.
Gate-Beleg: ce71bf7f914b4029bb584f3d9ebf7b31 /
apply-9fbdae96fb024cc794e4e845da2dec41/proof.json (root-privat).
Schemahash cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc.
268 native Erhaltungspruefungen, Delta nur auf Kopie, Wiederholung0Writes;
Importvertrag aktiviert. Ein vorheriger eigener Lauf wurde vor Liveaktionen
wegen eines korrigierten QA-Skriptaufrufs unterbrochen; Kopien entfernt.
Der finale Wrapper hat alle Kopietests erneut mit dem versiegelten Paket bestanden.

Native Owner-Abnahme:19 Pruefungen, drei erfolgreiche JPEG-Lesezugriffe,
keine Provider-Schreiboperationen, Prueftransaktion zurueckgerollt.
Nachabnahme ueber den mobilen Datei-Controller als App-Benutzer:15 Pruefungen
fuer200, JPEG, Dateilaenge, SHA256 und private/no-store bei allen drei Dateien.
Eigene Payloadhashes nach Deployment identisch; geschuetzte Konfiguration erhalten.
Globaler Azure-Adapter und Uploadprofile bleiben deaktiviert.
HTTPS /up200; /api/mobile/v1/.../files/... ohne Anmeldung401.
Kein echter Geraetelogin durch diese CLI-Abnahme.

Die reale Bildervorschau im neu gebauten iPhone-Client ist separat abnehmen.
Mobile-Darstellung und Buildbedarf werden im eigenen Mobile-Repository gefuehrt.
