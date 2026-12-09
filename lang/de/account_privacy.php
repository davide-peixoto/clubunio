<?php

return json_decode(<<<'JSON'
{
  "deletion_subject": "Antrag auf Löschung des App-Kontos",
  "deletion_body": "Ich beantrage die Löschung meines ClubUnio-App-Kontos und der zugehörigen löschbaren personenbezogenen Daten. Dies ist KEIN Vereinsaustritt. Meine Mitgliedschaft bleibt unverändert. Bitte Identität, weitere Vereinszugänge und notwendige Aufbewahrungspflichten prüfen, mit ClubUnio koordinieren und mich über Bearbeitung und Ergebnis informieren. Es wurde noch kein Konto und keine Mitgliedschaft gelöscht.",
  "office_notice": "Ein persönlicher Antrag auf Kontolöschung wartet auf Bearbeitung. Die Mitgliedschaft bleibt unverändert.",
  "chat_locked": "Für diesen Chat ist zuerst die Freigabe eines berechtigten Elternlogins erforderlich.",
  "public_title": "ClubUnio-App-Konto löschen lassen",
  "public_steps": "In der App: Profil → Datenschutz und Chatfreigaben → Kontolöschung beantragen. Bestätige den Antrag. Die Geschäftsstelle erhält ein persönliches Ticket; Rückfragen und das Ergebnis findest du unter Hilfe und Support. Ohne App-Zugang kannst du mit deiner Konto-E-Mail-Adresse an deine Geschäftsstelle oder info@clubunio.com schreiben. Nenne ClubUnio, deinen Verein und die Konto-E-Mail-Adresse. Sende keine Passwörter oder Ausweiskopien per E-Mail.",
  "public_scope": "Die Anfrage betrifft das App-Konto und zugehörige personenbezogene Daten, nicht den Vereinsaustritt. Mitgliedschaft und weitere Vereinszugänge werden nicht automatisch beendet. Die Geschäftsstelle prüft deine Identität und stimmt die Bearbeitung mit ClubUnio und gegebenenfalls weiteren Vereinen ab.",
  "public_retention": "Löschbare Konto-, Profil- und Kommunikationsdaten werden im Rahmen der Bearbeitung geprüft. Gesetzlich benötigte Vereins-, Rechnungs- und Buchhaltungsunterlagen sowie notwendige Sicherheitsnachweise können bis zum Ablauf der jeweiligen Aufbewahrungspflichten erhalten bleiben. Die Geschäftsstelle informiert dich über die konkret gelöschten oder weiter aufbewahrten Daten und die zutreffenden Fristen. Das Absenden ist noch keine ausgeführte Löschung.",
  "public_contact": "Anfrage ohne App-Zugang",
  "chat_safety": "Vor dem Chatten: Teile keine Passwörter, Zugangscodes oder sensiblen Daten. Melde unangemessene Nachrichten und wende dich bei Problemen an eine vertraute erwachsene Person."
}
JSON, true, 512, JSON_THROW_ON_ERROR);
