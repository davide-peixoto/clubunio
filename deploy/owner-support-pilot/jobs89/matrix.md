# Einzelprüfung der 89 Hintergrundaufgaben

26.12.2026 · Betreiber-Site DEV/Stage · [Prüfverfahren und Betrieb](README.md)

Alle 89 Methoden waren im isolierten Abbild fällig. Die Reihenfolge folgt dem
Methodennamen. Die Spalte Takt zeigt die Frappe-Vorgabe. Für die zwei aktiven
Methoden setzt systemd die Uhrzeiten. Alle übrigen bleiben für diesen Pilot gesperrt.

| Nr. | Methode | Takt | Freigabe | Begründung |
| ---: | --- | --- | --- | --- |
| 1 | `erpnext.accounts.deferred_revenue.process_deferred_accounting` | Monthly Long | Nein | Abgrenzungsbuchungen erzeugen |
| 2 | `erpnext.accounts.doctype.bank_transaction_rule.bank_transaction_rule.scheduler_run_rule_evaluation` | Hourly Maintenance | Nein | Banktransaktionsregeln auswerten |
| 3 | `erpnext.accounts.doctype.fiscal_year.fiscal_year.auto_create_fiscal_year` | Daily Maintenance | Nein | Geschäftsjahre automatisch anlegen |
| 4 | `erpnext.accounts.doctype.gl_entry.gl_entry.rename_gle_sle_docs` | `30 * * * *` | Nein | Hauptbuch- und Lagerbelege umbenennen |
| 5 | `erpnext.accounts.doctype.process_statement_of_accounts.process_statement_of_accounts.send_auto_email` | Daily Maintenance | Nein | Kontoauszüge per Mail versenden |
| 6 | `erpnext.accounts.doctype.process_subscription.process_subscription.create_subscription_process` | Daily Maintenance | Nein | Abonnementverarbeitung einreichen |
| 7 | `erpnext.accounts.utils.auto_create_exchange_rate_revaluation_daily` | Daily Maintenance | Nein | Tägliche Fremdwährungsbewertung |
| 8 | `erpnext.accounts.utils.auto_create_exchange_rate_revaluation_monthly` | Monthly Long | Nein | Monatliche Fremdwährungsbewertung |
| 9 | `erpnext.accounts.utils.auto_create_exchange_rate_revaluation_weekly` | Weekly | Nein | Wöchentliche Fremdwährungsbewertung |
| 10 | `erpnext.accounts.utils.run_ledger_health_checks` | Daily Maintenance | Nein | Prüfergebnisse im Hauptbuch aktualisieren |
| 11 | `erpnext.assets.doctype.asset_maintenance_log.asset_maintenance_log.update_asset_maintenance_log_status` | Daily Maintenance | Nein | Anlagenwartungsprotokolle ändern |
| 12 | `erpnext.assets.doctype.asset.asset.make_post_gl_entry` | Daily Maintenance | Nein | Anlagebuchungen auslösen |
| 13 | `erpnext.assets.doctype.asset.asset.update_maintenance_status` | Daily Maintenance | Nein | Wartungsstatus von Anlagen ändern |
| 14 | `erpnext.assets.doctype.asset.depreciation.post_depreciation_entries` | Daily Maintenance | Nein | Abschreibungen buchen |
| 15 | `erpnext.buying.doctype.supplier_quotation.supplier_quotation.set_expired_status` | Daily Maintenance | Nein | Lieferantenangebote auf abgelaufen setzen |
| 16 | `erpnext.buying.doctype.supplier_scorecard.supplier_scorecard.refresh_scorecards` | Daily Maintenance | Nein | Lieferantenbewertungen neu erstellen |
| 17 | `erpnext.controllers.accounts_controller.update_invoice_status` | Daily Maintenance | Nein | Rechnungsstatus aktualisieren |
| 18 | `erpnext.crm.doctype.appointment.appointment.handle_expired_unverified_appointments` | Hourly Maintenance | Nein | Unbestätigte Termine löschen |
| 19 | `erpnext.crm.doctype.contract.contract.update_status_for_contracts` | Daily Maintenance | Nein | Vertragsstatus und Erfüllungsstatus ändern |
| 20 | `erpnext.crm.doctype.email_campaign.email_campaign.send_email_to_leads_or_contacts` | Daily Maintenance | Nein | Kampagnenmails versenden |
| 21 | `erpnext.crm.doctype.email_campaign.email_campaign.set_email_campaign_status` | Daily Maintenance | Nein | Kampagnenstatus aktualisieren |
| 22 | `erpnext.crm.doctype.opportunity.opportunity.auto_close_opportunity` | Daily Maintenance | Nein | Verkaufschancen automatisch schliessen |
| 23 | `erpnext.crm.utils.open_leads_opportunities_based_on_todays_event` | Daily Maintenance | Nein | Leads und Chancen anhand von Terminen öffnen |
| 24 | `erpnext.erpnext_integrations.doctype.plaid_settings.plaid_settings.automatic_synchronization` | Hourly Maintenance | Nein | Externe Plaid-Synchronisation |
| 25 | `erpnext.manufacturing.doctype.bom_update_log.bom_update_log.resume_bom_cost_update_jobs` | `0/15 * * * *` | Nein | Unterbrochene Stücklistenbewertung fortsetzen |
| 26 | `erpnext.manufacturing.doctype.bom_update_tool.bom_update_tool.auto_update_latest_price_in_all_boms` | Daily Maintenance | Nein | Stücklistenpreise neu berechnen |
| 27 | `erpnext.projects.doctype.project.project.collect_project_status` | Hourly Maintenance | Nein | Projektantworten übernehmen und speichern |
| 28 | `erpnext.projects.doctype.project.project.hourly_reminder` | Hourly | Nein | Projektbeteiligte per Mail erinnern |
| 29 | `erpnext.projects.doctype.project.project.project_status_update_reminder` | Hourly Maintenance | Nein | Projektstatus-Erinnerungen auslösen |
| 30 | `erpnext.projects.doctype.project.project.send_project_status_email_to_users` | Daily Maintenance | Nein | Projektstatus per Mail versenden |
| 31 | `erpnext.projects.doctype.project.project.update_project_sales_billing` | Daily Maintenance | Nein | Projektabrechnung ändern |
| 32 | `erpnext.projects.doctype.task.task.set_tasks_as_overdue` | Daily Maintenance | Nein | Überfällige Aufgaben umstellen |
| 33 | `erpnext.quality_management.doctype.quality_review.quality_review.review` | Daily Maintenance | Nein | Qualitätsprüfungen anlegen |
| 34 | `erpnext.selling.doctype.quotation.quotation.set_expired_status` | Daily Maintenance | Nein | Angebote und Verkaufschancen aktualisieren |
| 35 | `erpnext.setup.doctype.company.company.cache_companies_monthly_sales_history` | Daily Maintenance | Nein | Unternehmensumsätze aggregieren und speichern |
| 36 | `erpnext.setup.doctype.email_digest.email_digest.send` | Daily Maintenance | Nein | Mailzusammenfassung versenden |
| 37 | `erpnext.stock.doctype.repost_item_valuation.repost_item_valuation.repost_entries` | Hourly Maintenance | Nein | Lagerbewertung neu buchen |
| 38 | `erpnext.stock.doctype.repost_item_valuation.repost_item_valuation.run_parallel_reposting` | `0/15 * * * *` | Nein | Parallele Lagerneubuchungen starten |
| 39 | `erpnext.stock.doctype.serial_no.serial_no.update_maintenance_status` | Daily Maintenance | Nein | Seriennummern-Wartungsstatus setzen |
| 40 | `erpnext.stock.doctype.stock_reposting_settings.stock_reposting_settings.repost_incorrect_valuation_entries` | Weekly | Nein | Bewertungskorrekturen einreihen |
| 41 | `erpnext.stock.reorder_item.reorder_item` | Daily Maintenance | Nein | Nachbestellungen auslösen |
| 42 | `erpnext.support.doctype.issue.issue.auto_close_tickets` | Daily Maintenance | Nein | Offene Supportfälle ohne Freigabe schliessen |
| 43 | `erpnext.support.doctype.service_level_agreement.service_level_agreement.check_agreement_status` | Daily Maintenance | Nein | Abgelaufene ERP-SLA deaktivieren, ClubUnio berechnet eigene Ziele |
| 44 | `erpnext.support.doctype.service_level_agreement.service_level_agreement.fail_overdue_agreements` | Hourly | Nein | ERP-SLA-Verstösse setzen, keine parallele SLA-Logik |
| 45 | `erpnext.utilities.bulk_transaction.retry` | Hourly Maintenance | Nein | Ungeprüfte Sammelvorgänge erneut einreihen |
| 46 | `erpnext.utilities.doctype.video.video.update_youtube_data` | Hourly Maintenance | Nein | YouTube-Daten extern abrufen |
| 47 | `erpnextswiss.erpnextswiss.doctype.inspection_equipment.inspection_equipment.check_calibration_status` | Daily | Nein | Kalibrierstatus ändern und Kommentare anlegen |
| 48 | `erpnextswiss.erpnextswiss.ebics.sync` | Daily | Nein | Bankanbindung über EBICS |
| 49 | `erpnextswiss.erpnextswiss.edi.process_incoming` | Hourly | Nein | Eingehende EDI-Kommunikation verarbeiten |
| 50 | `frappe.automation_engine.drainer.drain_due` | `0/5 * * * *` | Nein | Ungeprüfte Automatisierungsaufträge ausführen |
| 51 | `frappe.automation_engine.drainer.purge_queue` | Daily Maintenance | Nein | Automatisierungswarteschlange bereinigen |
| 52 | `frappe.automation_engine.scheduler.process_cron` | `0/5 * * * *` | Nein | Beliebige Cron-Regeln einreihen |
| 53 | `frappe.automation_engine.scheduler.process_date_based` | Hourly | Nein | Datumsabhängige Regeln auslösen |
| 54 | `frappe.automation.doctype.auto_repeat.auto_repeat.make_auto_repeat_entry` | Daily Maintenance | Nein | Wiederkehrende Dokumente erzeugen |
| 55 | `frappe.automation.doctype.reminder.reminder.send_reminders` | `0/15 * * * *` | Nein | Erinnerungen senden |
| 56 | `frappe.core.doctype.log_settings.log_settings.run_log_clean_up` | Daily Maintenance | Nein | Protokolle löschen und Aufbewahrung ändern |
| 57 | `frappe.core.doctype.prepared_report.prepared_report.expire_stalled_report` | Hourly Maintenance | Nein | Berichte auf Fehler setzen und Benutzer informieren |
| 58 | `frappe.core.doctype.security_settings.security_settings_alert.check_security_txt_expiry` | `0 6 * * *` | Nein | Warnung zur Gültigkeit der security.txt versenden |
| 59 | `frappe.core.doctype.user_invitation.user_invitation.mark_expired_invitations` | Daily Maintenance | Nein | Einladungen für abgelaufen erklären |
| 60 | `frappe.deferred_insert.save_to_db` | `0/15 * * * *` | Nein | Aufgeschobene Einfügungen aus Redis übernehmen |
| 61 | `frappe.desk.doctype.event.event.send_event_digest` | Daily | Nein | Terminzusammenfassung per Mail |
| 62 | `frappe.desk.form.document_follow.send_daily_updates` | Daily | Nein | Tägliche Dokumentbenachrichtigung |
| 63 | `frappe.desk.form.document_follow.send_hourly_updates` | Hourly Maintenance | Nein | Stündliche Dokumentbenachrichtigung |
| 64 | `frappe.desk.form.document_follow.send_weekly_updates` | Weekly Long | Nein | Wöchentliche Dokumentbenachrichtigung |
| 65 | `frappe.desk.notifications.clear_notifications` | Daily Maintenance | Ja | Nur Cache der Anzeigezähler invalidieren |
| 66 | `frappe.desk.page.backups.backups.delete_downloadable_backups` | Hourly Maintenance | Nein | Herunterladbare Sicherungen entfernen |
| 67 | `frappe.desk.utils.delete_old_exported_report_files` | Hourly Maintenance | Nein | Exportdateien löschen |
| 68 | `frappe.email.doctype.auto_email_report.auto_email_report.send_daily` | Daily Maintenance | Nein | Tägliche Berichtsversände anstossen |
| 69 | `frappe.email.doctype.auto_email_report.auto_email_report.send_monthly` | Monthly | Nein | Monatliche Berichte senden |
| 70 | `frappe.email.doctype.email_account.email_account.notify_unreplied` | `0/15 * * * *` | Nein | An unbeantwortete E-Mails erinnern |
| 71 | `frappe.email.doctype.email_account.email_account.pull` | `0/10 * * * *` | Nein | Postfächer abrufen |
| 72 | `frappe.email.doctype.notification.notification.trigger_daily_alerts` | Daily | Nein | Tägliche Benachrichtigungen auslösen |
| 73 | `frappe.email.doctype.notification.notification.trigger_offset_alerts` | `0/5 * * * *` | Nein | Zeitversetzte Benachrichtigungen auslösen |
| 74 | `frappe.email.queue.flush` | All | Nein | Postausgang versenden |
| 75 | `frappe.email.queue.retry_sending_emails` | All | Nein | Fehlgeschlagene E-Mails erneut einreihen |
| 76 | `frappe.integrations.doctype.google_calendar.google_calendar.sync` | All | Nein | Google-Kalender synchronisieren |
| 77 | `frappe.model.utils.link_count.update_link_count` | `0/15 * * * *` | Nein | Zähler im Feld idx beliebiger Dokumente ändern |
| 78 | `frappe.model.utils.user_settings.sync_user_settings` | Hourly Maintenance | Ja | Nur lokale Benutzeransichten aus dem Cache in __UserSettings speichern |
| 79 | `frappe.monitor.flush` | All | Nein | Überwachungsdaten in Datei schreiben und Redis kürzen |
| 80 | `frappe.oauth.delete_oauth2_data` | Hourly Maintenance | Nein | OAuth-Daten löschen |
| 81 | `frappe.search.sqlite_search.build_index_if_not_exists` | `0 */3 * * *` | Nein | Suchindex mit weiteren Daten aufbauen |
| 82 | `frappe.sessions.clear_expired_sessions` | Daily Maintenance | Nein | Sitzungen entfernen |
| 83 | `frappe.twofactor.delete_all_barcodes_for_users` | Hourly Maintenance | Nein | Zwei-Faktor-QR-Dateien löschen |
| 84 | `frappe.utils.change_log.check_for_update` | Weekly Long | Nein | Releaseprüfung über GitHub |
| 85 | `frappe.utils.global_search.sync_global_search` | `0/15 * * * *` | Nein | Daten aus Redis in den globalen Suchindex übertragen |
| 86 | `frappe.utils.telemetry.pulse.client.send_queued_events` | `0/15 * * * *` | Nein | Telemetrie nach extern übertragen |
| 87 | `frappe.website.doctype.personal_data_deletion_request.personal_data_deletion_request.process_data_deletion_request` | Hourly Maintenance | Nein | Löschung personenbezogener Daten auslösen |
| 88 | `frappe.website.doctype.personal_data_deletion_request.personal_data_deletion_request.remove_unverified_record` | Daily Maintenance | Nein | Unbestätigte Löschanfragen entfernen |
| 89 | `frappe.website.doctype.web_page.web_page.check_publish_status` | Hourly Maintenance | Nein | Webseiten zeitgesteuert veröffentlichen oder ausblenden |
