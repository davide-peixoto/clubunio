# ERPNext Stage 253 · Standardziel ab 25.12.2026

Der ClubUnio-Link ruft sso.start ohne destination auf. Bei fehlendem oder
leerem Ziel leitet der Pilot nach /desk/setup/home. Explizites /desk und
bestehende Einzelbeleglinks bleiben erhalten. Start und Callback prüfen
denselben Zielpfad. Keine Schema- oder Datenmigration.

Beim Neuaufbau des Stage-Pakets die Änderung in clubunio_accounting/sso.py
übernehmen. Für den bisherigen Stand auf dem Pi sudo python3 erpnext-stage-home.py
ausführen. Zum Rückbau --rollback ergänzen. Das Skript prüft den Quellstand
und die Zielpfade vor dem Austausch. Danach den Gunicorn-Master des Containers
clubunio-erp-stage-253-web-1 mit docker top anhand des Elternprozesses
docker-init identifizieren und nur diesem Master HUP senden.

Abnahme am 25.12.2026 über ERPNext-Pilot öffnen im angemeldeten Edge.
Neuer Tab Start auf /desk/setup/home. Im Stage-Webcontainer zweimalige
Zielprüfung für sales-invoice/SINV-001 und purchase-invoice/PINV-001
mit unveränderten Pfaden. Keine echten Belege geöffnet.
