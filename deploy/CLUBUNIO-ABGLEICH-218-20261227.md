# Instanzabgleich der 218 offenen Pfade am 27.12.2026

Der Vergleich umfasst PHP- und Blade-Dateien unter app/ClubUnio, routes,
database/clubunio, resources/views/clubunio sowie lang/de und lang/en.
Er normalisiert Zeilenenden. Gleicher Code sagt nichts über die individuelle
Freischaltung eines Dienstes aus. Konfiguration und Daten werden nicht kopiert.

## Ergebnis

Von den 218 Ausgangspfaden sind 38 identisch, fünf teilweise angeglichen und
175 unverändert unterschiedlich. Die fünf Teilabgleiche betreffen das
Plattformlogin, mobile Mitgliederdaten, die Registrierungsdomain, den
Testmailversand und die Webrouten. Die Tabelle unten zeigt die einzelnen
Pfade. A, B und C stehen je Zeile für unterschiedliche Inhalte. Ein Strich
bedeutet, dass die Datei auf der Instanz fehlt. Die Kennzeichen beschreiben
den Stand nach dem Rollout. Sie stellen keine Abnahme der Unterschiede dar.

- DEV und Stage haben die Vereinseinstellungen für SMTP und Microsoft 365
  erhalten. Die bisherigen Sperren des Testversands bleiben erhalten.
  Ein synthetisches Mailobjekt wurde im Speicher getestet. Kein Versand,
  keine Änderung am Postfach, an Berechtigungen in Entra oder an Secrets.
- Für neue Einladungen gilt die bestehende PROD-Regel mit MFA für Administration
  und Geschäftsstelle auch im Test. Bestehende Keycloak-Konten und der
  externe Anmeldefluss blieben unverändert. Die App prüft fremde Domains.
- DEV prüft die Plattform-Sitzungsdauer und nutzt bei der mobilen Anzeige
  die Rechnungsberechtigung. Die zusätzlichen ERP-Felder bleiben bestehen.
  Die Korrektur der SFV-Platzhalter gilt auch in den beiden Testsystemen.
- PROD erhielt fünf Dateien aus 7dc5c6da. Clubhaus-PDFs werden beim Upload
  und vor der Veröffentlichung geprüft. Die PDF-Antwort begrenzt die Einbettung.
  Der Support erkennt den Status «On Hold». Die Übersetzungssuche akzeptiert
  die beiden vorhandenen Präfixe. Das Portallayout übernimmt den Head-Stack.
- Keine DDL, keine Änderung der SVS-Buchhaltung. Der Anbieter für Mandant 12
  blieb Bexio. Keine ERP-Übernahme, keine Bankaufträge, keine Einladungen.

## Prüfungen und Rückweg

Im privaten Verzeichnis /root/clubunio-releases/ liegen die gesicherten
Vorgänger mit den Paketnamen parity27-dev-771f6cd6b73d, parity27-stage-add29ceb0b6a,
parity27-dev-a292a643bbf7 und parity27-dev-92121789256f. Je Ziel in umgekehrter
Reihenfolge die Hashes im Manifest prüfen und nur unveränderte Zielstände
mit den jeweiligen Vorgängern und passendem Routen-Cache zurücksetzen.

PROD-Plan parity27-69d4d5885b674e588e1550751045d9af mit unverändertem Schema
94d2f77e9cc751cf0ea9644bb0e052565c8fb747534d15629f2f828a98f796f8.
Die Läufe inspect-3d33ec7e7ca346a097ebc185b0339ae4,
check-56004c00605d426f9520590fe066f4cc und apply-b48ccebd51a8491a8d52df6be86aecd0
verwendeten jeweils eine wiederhergestellte Kopie. Die anschliessende
Owner-Prüfung war erfolgreich. Rücknahme nur über einen neuen geprüften Plan.

Die native Prüfung umfasst unter anderem eine synthetische Virenscannerprobe,
PDF-Header, Domainablehnung, Rollen und Testversand ohne Zustellung.
Die Routenprüfung fand 776, 785 und 780 Routen auf DEV, Stage und PROD,
jeweils ohne fehlende Anwendungscontroller. Alle installierten Migrationen
stimmen mit dem lokalen Migrationsprotokoll überein. Eine vollständige
Browser-, Geräte- und externe Provider-Abnahme ist damit nicht belegt.

## Restarbeiten

Die Testpiloten und die Historie dürfen nicht pauschal auf andere Instanzen
übertragen werden. Noch fachlich zu prüfen sind insbesondere die abweichenden
Anmelde- und Wiederherstellungswege, die Kombination von Familienanmeldung
und Kontoeinrichtung, die Anbindung der Fotorouten und die Abnahme der
Betreiberrollen. Die Finanzmigration für den SV Sissach bleibt zurückgestellt.

`py tools/check-clubunio-parity.py --details` meldet die verbleibenden
Abweichungen. Die 38 neu vereinheitlichten Pfade gehören zusammen mit dem
bisherigen Satz zur verpflichtenden Teilprüfung. `--strict` meldet auch
jeden Unterschied ausserhalb dieser 64 Pfade als Fehler.

## Technische Nachweise

Die [Prüfung](instance-parity-20261227/verify.php) wird im jeweiligen
Anwendungsverzeichnis als Laufzeitbenutzer über PHP-STDIN mit dem Argument
dev, stage oder prod ausgeführt. Sie nutzt eine lesende Transaktion und
versendet keine Nachricht. Die JSON-Dateien im selben Ordner enthalten
SHA-256 vor und nach dem Rollout. Ausgangsstand ist 7dc5c6da.
Für runtime-schema werden LF sowie die Schema-Präfixe clubunio. und
clubunio_ verwendet. source bleibt bytegenau. Bei verified-instance-variant
beschreiben die beiden Patches ausschliesslich den Unterschied zum
jeweiligen Vorgänger. Ihr erneutes Anwenden wurde im isolierten Git-Index
gegen die Zielhashes geprüft. Vor jedem Einsatz die Vorgänger prüfen.
Die Patches sind keine Freigabe für weitere Instanzen.

## Einzelprüfung

| Pfad | DEV | Stage | PROD | Bereich | Befund |
|---|---|---|---|---|---|
| `app/ClubUnio/Assistant/AssistantActionTools.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Assistant/AssistantErpNextInvoiceTools.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Assistant/AssistantProvider.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Assistant/AssistantReadTools.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Http/ClubMicrosoft365MailSetup.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Http/ClubhouseController.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Http/ErpAccessController.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/ErpClubGateway.php` | – | – | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/ErpMasterController.php` | – | A | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/ErpNextSiteController.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/PlatformAdministrationController.php` | A | B | B | Login | DEV erkennt jetzt abgelaufene Sitzungen. ERP-Anlage und lokaler Anmeldeweg bleiben getrennt. |
| `app/ClubUnio/Http/PlatformErpSetupController.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/PlatformOidcController.php` | A | B | C | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Http/PlatformSmtpController.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Http/PortalController.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Http/ProfilePhotoController.php` | – | A | A | Profil | Foto-, Profil- und Freigabefunktionen hängen von lokalen Routen und Freigaben ab. Die vorhandene geschützte Profilroute bleibt bestehen. |
| `app/ClubUnio/Http/RegistrationAppReturnController.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Http/RequireStrongWebSession.php` | A | B | B | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Http/SocialStudioController.php` | A | B | B | Studio | Lokale Modulfreigabe und CSS unterscheiden sich. Kein unbeabsichtigtes Einschalten des Studios. |
| `app/ClubUnio/Http/StageErpAuthorize.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/StageErpInvoiceMailController.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/StageErpNextPilotController.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Http/StrongLoginController.php` | – | A | A | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Http/SupportCenterController.php` | A | A | B | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Http/TenantSecurityRecoveryController.php` | – | A | A | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Http/WebProfileController.php` | – | A | A | Profil | Foto-, Profil- und Freigabefunktionen hängen von lokalen Routen und Freigaben ab. Die vorhandene geschützte Profilroute bleibt bestehen. |
| `app/ClubUnio/Integrations/Accounting/ErpNextMemberLinks.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Integrations/Accounting/ErpNextSiteLifecycle.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Integrations/Accounting/ErpNextSiteRequests.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Integrations/Accounting/ErpNextSites.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Mobile/MobileAccountController.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Mobile/MobileBootstrapState.php` | A | B | B | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Mobile/MobileController.php` | A | B | B | App | Der Pilot schränkt Konten und Vereine ein. Eine Übernahme würde die Anmeldung oder die Empfängerauswahl verändern. |
| `app/ClubUnio/Mobile/MobileErpNextInvoices.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Mobile/MobileInvoiceController.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Mobile/MobileKeycloakRegistration.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Mobile/MobileMemberController.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Mobile/MobileMemberData.php` | A | B | B | App | Rechnungsrechte und Fotoanzeige abgeglichen. DEV behält zusätzliche ERP-Rechnungsfelder. |
| `app/ClubUnio/Mobile/MobileMiddleware.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Mobile/MobilePublicIdentityPolicy.php` | A | B | B | App | Domainprüfung ergänzt. Der eingeschränkte Pilotzugang bei deaktivierter Registrierung bleibt auf Stage und PROD bestehen. |
| `app/ClubUnio/Mobile/MobilePublicIntake.php` | A | B | B | App | Die Verarbeitung von E-Mail und Elternangaben bei kombinierter Registrierung erfordert einen separaten Familien-Test. Kein automatischer Wechsel der verwendeten Identität. |
| `app/ClubUnio/Mobile/MobilePushReady.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Mobile/MobileSeasonScope.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Mobile/OpenAiExpenseOcrWork.php` | A | B | A | KI | Nur Stage nutzt die begrenzte Demo-Konfiguration für Spesen. Keine Schlüssel oder Budgets übertragen. |
| `app/ClubUnio/Mobile/StageMobilePilot.php` | – | A | B | App | Der Pilot schränkt Konten und Vereine ein. Eine Übernahme würde die Anmeldung oder die Empfängerauswahl verändern. |
| `app/ClubUnio/Models/Account.php` | A | B | B | Profil | Foto-, Profil- und Freigabefunktionen hängen von lokalen Routen und Freigaben ab. Die vorhandene geschützte Profilroute bleibt bestehen. |
| `app/ClubUnio/Pages/ClubFinance.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Pages/ErpNextConnection.php` | A | B | C | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Pages/SponsorRunBilling.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/ErpNextDocumentActions.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/ErpNextExpenseCreditAction.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/ErpNextRepresentativeAddressAction.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/InvoiceResource/Pages/ViewInvoice.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/LegacyMaterialReceiptResource.php` | A | A | B | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Resources/LegacyTrainingPlanResource.php` | A | A | B | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Resources/MemberResource.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/MemberResource/Pages/ViewMember.php` | A | B | B | Profil | Foto-, Profil- und Freigabefunktionen hängen von lokalen Routen und Freigaben ab. Die vorhandene geschützte Profilroute bleibt bestehen. |
| `app/ClubUnio/Resources/Relations/InvoiceLinesRelationManager.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/Relations/SeasonFinanceActions.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Resources/SettingResource/Pages/ListSettings.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Resources/TenantAccountResource.php` | A | B | B | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Services/AccountingBalances.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/AccountingMigrationRehearsal.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/AccountingProvider.php` | A | B | A | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/BexioAttachmentService.php` | A | B | B | Finanzen | Bestehende Bexio-Bindungen und Import- bzw. Anhangslogik bewusst unverändert belassen. |
| `app/ClubUnio/Services/BexioContactBindings.php` | – | – | A | Finanzen | Bestehende Bexio-Bindungen und Import- bzw. Anhangslogik bewusst unverändert belassen. |
| `app/ClubUnio/Services/BexioInvoiceImportService.php` | A | A | B | Finanzen | Bestehende Bexio-Bindungen und Import- bzw. Anhangslogik bewusst unverändert belassen. |
| `app/ClubUnio/Services/ClubFinanceOverview.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ClubhouseMenus.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/ErpAccess.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/ErpInvoiceMail.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/ErpModuleLicense.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/ErpNextClient.php` | A | B | C | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/ErpNextConfiguration.php` | A | B | C | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/ErpNextExpenseTransferService.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextInvoiceDeliveryTrial.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextInvoiceMapping.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextInvoiceSmtpSink.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextInvoiceTransferService.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextMemberSyncService.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextRepresentativeAddress.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/ErpNextSupport.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/EventAppLinks.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/HistoricalTrainingPlanAdoption.php` | – | – | A | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/InvoicePdfService.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/InvoiceWorkflowService.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/KeycloakCodeExchange.php` | A | A | B | Login | Der zusätzliche Anmeldeanbieter ist nur auf PROD eingebunden. Keine Übernahme seiner Vertrauensregeln auf Testsysteme. |
| `app/ClubUnio/Services/KeycloakMigrationGateway.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/KeycloakMobileAssurance.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/KeycloakWebAssurance.php` | A | A | B | Login | Der zusätzliche Anmeldeanbieter ist nur auf PROD eingebunden. Keine Übernahme seiner Vertrauensregeln auf Testsysteme. |
| `app/ClubUnio/Services/KeycloakWebSocialLogin.php` | – | – | A | Login | Der zusätzliche Anmeldeanbieter ist nur auf PROD eingebunden. Keine Übernahme seiner Vertrauensregeln auf Testsysteme. |
| `app/ClubUnio/Services/LegacyMaterialReceiptService.php` | A | A | B | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/LegacyParentContactCompletion.php` | – | – | A | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/LegacyTrainingPlanImporter.php` | A | A | B | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/LookupTranslations.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/MemberChangeService.php` | A | B | C | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/Microsoft365MailTransport.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/PermissionCatalog.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/PitchPlanningProjection.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/PlatformAdminKeycloakLink.php` | A | A | B | Login | Der zusätzliche Anmeldeanbieter ist nur auf PROD eingebunden. Keine Übernahme seiner Vertrauensregeln auf Testsysteme. |
| `app/ClubUnio/Services/PlatformAdministrationService.php` | A | B | C | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/PlatformErpSetup.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/PlatformKeycloakMigration.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/PlatformSupportMetrics.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/PlatformTenantSmtp.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/PlatformWiki.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/PlatformWikiEditor.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/PlatformWikiReader.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/RoleMfaPolicy.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `app/ClubUnio/Services/SponsorRunBillingService.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/SponsorRunErpNextBilling.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `app/ClubUnio/Services/StageErpSites.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `app/ClubUnio/Services/StageMigrationTarget.php` | A | B | B | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/StageRefreshImport.php` | – | A | A | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/SupportBusinessHours.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/SupportPilotAssignment.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/SupportWikiReleases.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `app/ClubUnio/Services/SvsProductionTarget.php` | – | – | A | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/SvsRehearsalTarget.php` | – | – | A | Historie | Abweichende Importziele, historische Spalten oder Schreibsperren. Kein Import und keine Entfernung bestehender Sperren. |
| `app/ClubUnio/Services/TenantAiConfiguration.php` | A | B | A | KI | Nur Stage nutzt die begrenzte Demo-Konfiguration für Spesen. Keine Schlüssel oder Budgets übertragen. |
| `app/ClubUnio/Services/TenantAiGateway.php` | A | B | A | KI | Nur Stage nutzt die begrenzte Demo-Konfiguration für Spesen. Keine Schlüssel oder Budgets übertragen. |
| `app/ClubUnio/Services/TenantSecurityRecovery.php` | – | A | A | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `app/ClubUnio/Services/TestMailGuard.php` | A | B | B | Mail | Microsoft-365-Transport ergänzt. DEV behält den isolierten ERP-Testversand. |
| `app/ClubUnio/Services/VereinOidcDomain.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `database/clubunio/2026_10_11_000001_create_foundation.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_13_000100_social_studio.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_13_000500_member_campaigns.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_13_000610_campaign_portraits.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_13_000620_campaign_mail_queue.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_13_000630_campaign_content.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_13_002100_veo_recording_plan.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_16_000090_keycloak_account_links.php` | A | B | B | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_11_22_020000_svs_historical_import.php` | – | – | A | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_13_010000_erpnext_confirmed_balances.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_13_100000_create_erpnext_sites.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_13_100001_create_erpnext_member_links.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_13_110000_create_erpnext_site_requests.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_15_100000_erpnext_representative_addresses.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_15_120100_erpnext_invoice_credits.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_15_120200_erpnext_invoice_delivery_trials.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_16_020400_erpnext_sponsor_invoices.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_16_100000_erpnext_partial_credits.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_16_110000_erpnext_invoice_fiscal_snapshot.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_16_130000_erpnext_invoice_smtp_attempts.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_16_140000_erpnext_mixed_credit.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `database/clubunio/2026_12_17_100100_erpnext_expense_credits.php` | A | – | – | Migration | Bereits verbuchte Migration oder instanzgebundene Erweiterung. Historie und Zieldatenbankprüfungen bleiben erhalten. |
| `lang/de/assistant_billing.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/de/club_finance.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/de/erp_access.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/de/erp_invoice_mail.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/de/erp_master.php` | – | A | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/de/erp_module.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/de/erp_setup.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/de/erpnext.php` | A | B | C | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/de/erpnext_members.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/de/erpnext_provisioning.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/de/platform_smtp.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `lang/de/platform_wiki.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `lang/de/public-registration.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `lang/de/support.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `lang/de/support_metrics.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `lang/en/assistant_billing.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/en/club_finance.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/en/erp_access.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/en/erp_invoice_mail.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/en/erp_master.php` | – | A | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/en/erp_module.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/en/erp_setup.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/en/erpnext.php` | A | B | C | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/en/erpnext_members.php` | A | B | B | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `lang/en/erpnext_provisioning.php` | A | – | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `lang/en/platform_smtp.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `lang/en/platform_wiki.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `lang/en/public-registration.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `lang/en/support.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `lang/en/support_metrics.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `resources/views/clubunio/erp-access.blade.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/erpnext-connection.blade.php` | A | B | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/mail-transport-fields.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/pages/club-finance.blade.php` | A | – | – | Finanzen | DEV ergänzt Salden, Gutschriften, Dokumente oder ERP-Rechnungsfelder. Auf Stage und PROD gelten die eigenen Anbieter- und Lizenzgrenzen. Keine Übernahme von Finanzdaten. |
| `resources/views/clubunio/pages/social-studio.blade.php` | A | B | B | Studio | Lokale Modulfreigabe und CSS unterscheiden sich. Kein unbeabsichtigtes Einschalten des Studios. |
| `resources/views/clubunio/platform/erp-entry.blade.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/erp-master.blade.php` | – | A | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/erp-setup.blade.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/index.blade.php` | A | B | B | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/keycloak-selection.blade.php` | A | – | – | App | Der Pilot schränkt Konten und Vereine ein. Eine Übernahme würde die Anmeldung oder die Empfängerauswahl verändern. |
| `resources/views/clubunio/platform/monitoring.blade.php` | A | B | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/onboarding.blade.php` | A | B | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/show.blade.php` | A | B | C | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/platform/smtp.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/portal/layout.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/portal/profile.blade.php` | – | A | A | Profil | Foto-, Profil- und Freigabefunktionen hängen von lokalen Routen und Freigaben ab. Die vorhandene geschützte Profilroute bleibt bestehen. |
| `resources/views/clubunio/profile-photo-review.blade.php` | – | A | A | Profil | Foto-, Profil- und Freigabefunktionen hängen von lokalen Routen und Freigaben ab. Die vorhandene geschützte Profilroute bleibt bestehen. |
| `resources/views/clubunio/public/layout.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/public/registration.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/security/email-recovery.blade.php` | – | A | A | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `resources/views/clubunio/security/login.blade.php` | – | A | A | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `resources/views/clubunio/security/tenant-reset.blade.php` | – | A | A | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `resources/views/clubunio/smtp.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/support/platform-center.blade.php` | A | A | B | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `resources/views/clubunio/support/platform-dashboard.blade.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `resources/views/clubunio/support/platform-wiki.blade.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `resources/views/clubunio/support/wiki-recovery.blade.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `resources/views/clubunio/support/wiki-release.blade.php` | A | A | – | Support | Wiki-Redaktion, Eskalation und Kennzahlen sind auf den Betreiber-Pilot und dessen Rechte zugeschnitten. Kein neuer Produktivzugriff. |
| `resources/views/clubunio/tenant-ai-settings.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `resources/views/clubunio/tenant-switcher.blade.php` | A | B | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `resources/views/clubunio/workspace/layout.blade.php` | A | A | A | Gleich | Auf allen drei Instanzen nach dem Abgleich identisch. |
| `routes/api.php` | A | B | C | Routing | Unterschiedliche Pilotendpunkte, Zeitpläne und Schutzregeln bleiben bestehen. Keine zusätzlichen Hintergrundaufträge. |
| `routes/clubunio-console.php` | A | B | B | Routing | Unterschiedliche Pilotendpunkte, Zeitpläne und Schutzregeln bleiben bestehen. Keine zusätzlichen Hintergrundaufträge. |
| `routes/clubunio-platform-onboarding.php` | A | B | A | Routing | Unterschiedliche Pilotendpunkte, Zeitpläne und Schutzregeln bleiben bestehen. Keine zusätzlichen Hintergrundaufträge. |
| `routes/clubunio-platform.php` | A | B | B | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `routes/console.php` | A | B | B | Routing | Unterschiedliche Pilotendpunkte, Zeitpläne und Schutzregeln bleiben bestehen. Keine zusätzlichen Hintergrundaufträge. |
| `routes/erp-access.php` | – | A | – | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `routes/erp-club-api.php` | – | – | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `routes/erp-club-web.php` | – | – | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `routes/erp-master.php` | – | A | A | ERP | Mandantenanlage, Pilotrollen und ERP-Zugang unterscheiden sich je nach Site und Lizenz. Mandanten- und Umgebungssperren erhalten. |
| `routes/mobile.php` | A | B | B | Login | Die Kopplung an Keycloak, Kontowiederherstellung und Sitzungsprüfung haben unterschiedliche Voraussetzungen. Vor Übernahme sind Tests mit den jeweiligen Rollen und Anmeldewegen nötig. |
| `routes/web.php` | A | B | C | Routing | Vier geschützte Mailfunktionen ergänzt. Die übrigen Routen hängen vom ERP- und Loginprofil ab. |
