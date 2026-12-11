# Angemeldete KI-Plattformabnahme (11.12.2026)

Nach der persoenlichen DEV-Plattformanmeldung mit MFA wurden die ausgelieferten
Plattformansichten auf DEV, Stage und PROD in Chrome aufgerufen. Die vorhandene
SSO-Sitzung wurde verwendet; keine Zugangsdaten wurden aus Dateien ausgelesen.

- KI-Navigation, zentrale Kostenverbindung und Funktionsfreigaben sichtbar.
- DEV: Assistent-Freigabedetails aufgeklappt; Monatswechsel Dezember/November
  per Formular erfolgreich. Der abgeschlossene Monat zeigt das Abgleichformular.
- Alle drei Umgebungen: vereinsbezogene Abrechnung mit Standardaufschlag200%.
  Offener Monat und fehlende ERPNext-Konfiguration verhindern die Uebertragung.
- PROD: bestehender Trainingsspeicher als bereit mit1.998.934Bytes angezeigt.
  Die293 indexierten Dateien sind separat im Provider-/App-Readback belegt;
  diese Dateizahl wird nicht aus einer nicht vorhandenen UI-Spalte abgeleitet.
- Keine Konfiguration gespeichert, Freigabe erweitert, Rechnung erstellt oder
  kostenpflichtige Generierung ausgefuehrt. Adminschluessel weiterhin nicht hinterlegt.

Die Vereins-Rollenmatrix wartet noch auf einen bestehenden Vereinsadmin-Zugang.
Das verwendete aktive Plattformkonto besitzt keine Vereinsmitgliedschaft,
Vereinsrolle oder Vereins-Identitaetsverknuepfung. Der Vereins-OIDC-Callback
verweigert deshalb403, waehrend die Plattform weiterhin zugaenglich ist.
Diese Diagnose wurde lesend anhand der Zugriffsregeln bestaetigt; sie ist kein
behaupteter gespeicherter Fehlercode. Es wurden keine Vereinsrechte ergaenzt.
Der Benutzer erhielt die Anmeldung zur persoenlichen Uebernahme.

Native Rollen-/Revisions-/Rueckrollpruefungen und acht synthetische DE/EN-
Headless-Sichtpruefungen bleiben getrennte Nachweise. Die Browserpruefung ersetzt
keinen echten Kosten-API-Import oder bezahlten Provideraufruf.

[Sanitierter Browserbeleg](evidence/ai-platform-20261210/browser-platform-acceptance.json)
und [Release mit nativer Abnahme](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).
