# Automatische Dossierrechte für gesetzliche U18-Vertretungen

Genehmigte und gültige gesetzliche Vertretungen mit aktiviertem, verifiziertem
persönlichem Zugang erhalten automatisch die fünf Rechte für das zugeordnete
Kind: Ansehen, Termine, Dokumente, Rechnungen und Änderungsanträge.
Die Regel gilt bei bestehenden und neuen Verknüpfungen und wird live aus dem
aktuellen Geburtsdatum und der gültigen Beziehung berechnet. Web und App
verwenden dieselbe Zugriffsprüfung.

Die Einzelrechte bleiben gespeichert. Ab dem 18. Geburtstag in der Zeitzone
Europe/Zurich gelten wieder die Einzelrechte zusammen mit der bestehenden
Einwilligungsprüfung. Nicht gesetzliche Vertretungen verwenden weiterhin ihre
Einzelrechte. Der DE/EN-Hinweis unter «Ansehen» erklärt beide Fälle im Formular.

Genehmigung, Gültigkeit, Kontonachweis, persönlicher Zugang, aktives Mitglied
und Mandantenzuordnung bleiben Voraussetzungen. Der Rechnungsempfänger wird
separat verwaltet. Bei Rücknahme sind die fünf eigenen Quelldateien über den
PROD-Release-Gate aus dem gesicherten Vorzustand auszutauschen.
Es gibt keine Tabellenmigration oder nachträgliche Änderung der Einzelrechte.


Auslieferung auf PROD am 11.12.2026 über Release
`8c81c9b17f6245fa9961d7e712f75def`. Der erste Lauf wurde während der Kopieprüfung
abgebrochen, weil ein Aufruf der Formularabnahme nicht zur Filament-Version
passte. Die Kopie wurde aufgeräumt. Beim zweiten Lauf waren beide
Sprachvarianten und 17 lesende Prüfungen als PROD-App-Rolle erfolgreich.
3 derzeit verknüpfte gesetzliche U18-Beziehungen hatten alle fünf Rechte.
285 Erhaltungsprüfungen und die Wiederholung ohne Schreibvorgänge waren
erfolgreich. App und Vereinsdomain antworteten mit HTTP 200.
[Releasebeleg](evidence/u18-representatives-prod.json).
