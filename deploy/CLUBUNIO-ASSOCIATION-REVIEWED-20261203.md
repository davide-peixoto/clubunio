# Bestaetigte Verbandszuordnungen (03.12.2026)

Betreiber hat22 offene Quellfaelle beantwortet:16 direkte Zuordnungen,
zwei explizite Dubletten-Zusammenfuehrungen und vier weiterhin unbekannte Ziele.
Die widerspruechliche doppelte Zielangabe wurde separat geklaert; die bestaetigte
Korrektur liegt ausschliesslich im privaten Entscheidungsplan.

## Direkte Zuordnungen

tools/association-reviewed-plan.py verbindet ausschliesslich ausdruecklich
bestaetigte Quellzeilen mit den angegebenen bestehenden Dossiers. Keine neue
Namensheuristik und kein neues Dossier. Beide privaten Verbandsdateien bleiben
lokal; Zeilenwerte werden nicht in Modell-/Konsolenausgaben uebernommen.

Auf PROD gespeichert:16 Dossiers,48 Leerfeldergaenzungen und fuenf autorisierte
Geburtsdatumkorrekturen, insgesamt53 Felder. Davon16 PersonIDs, neun Passnummern,
vier J&S-Nummern, acht verschluesselte AHV, fuenf Nationalitaeten, zwei fehlende
E-Mail-Adressen, zwei fehlende Geburtsdaten und zwei Telefonnummern.
Keine Feldausnahmen/Kennnummernkollisionen. Bestehende Namen, Adressen, E-Mails,
Vertretungen und Rechnungsempfaenger bleiben erhalten.

Derselbe gepruefte Owner-Datenhelfer wie beim ersten autorisierten Abgleich:
frische HMAC-Zeilenbindung, Rechte-/Tenantpruefung, Transaktion, serverseitige
AHV-Validierung/Verschluesselung, feldbezogener Audit ohne Klartextkennnummern.
Verschluesselter Plantransport, verschluesselte pruefbar lesbare Vollsicherung
und Mitglieder-Vorherbild. Keine Provider-/Versand-/Zahlungsaktionen.

PROD-Gate62305b26e48049048d363810c9e7de0e: Inspect auf frischer Kopie bestanden,
188 Migrationen unveraendert. Apply erfolgreich aktiviert:268 Erhaltungschecks,
keine Runtime-Ausgangsabweichung. Separate fachliche Kopieprobe:16 Dossiers,
Datenwiederholung0Writes; anschliessender Delta konfliktfrei und wieder0Writes.
346 andere Tabellen sowie unselektierte Mitglieder unveraendert. Live16 Dossiers
angewendet, Verify-only0Writes. Erneuter privater Export/Abgleich:0 Restwrites
fuer diese16 Entscheidungen. HTTPS /up200.
[Sanitisierter Nachweis](evidence/association-reviewed-20261203.json).
DEV/Stage werden durch diese PROD-spezifischen Datenentscheidungen nicht geaendert.

## Dubletten: am04.12.2026 zusammengefuehrt

3909 auf4816 und4771 auf4794 erfolgreich auf PROD zusammengefuehrt.
13 Rechnungen/fuenf Bexio-Verknuepfungen und saemtliche gefundenen Abhaengigkeiten
erhalten; Altzeilen entfernt, Importidentitaeten/alte Kontakte erhalten,
Delta-Wiederholung0Writes. [Folgerelease und Nachweis](CLUBUNIO-MEMBER-MERGE-20261203.md).

Die folgende Bestandsanalyse dokumentiert die vor dem Merge geprueften Risiken.

Beide Paare sind anhand gleicher Namen und Geburtsdaten sowie der expliziten
Benutzerentscheidung bestaetigt. Keine automatische Auswahl des Zieles.
Bestandsanalyse:13 umzuzuordnende Rechnungen, fuenf Bexio-Importverknuepfungen,
Familien-/Mannschafts-/Teilnahmezuordnungen und Vertretungen. Beide Paare haben
jeweils verschiedene bestehende Bexio-Kontakte. Alle vier Mitglieder sind im
strengen wiederkehrenden Importledger separat verankert.

Vor einer Loeschung braucht der Merge einen geprueften Alias-/Identitaetsvertrag:
beide bisherigen Importidentitaeten und Bexio-Kontakte erhalten, kuenftige
Verweise auf das gewaehlte Ziel fuehren, Rechnung/PDF/Zahlungshistorie samt
Originalbelegen unveraendert bewahren. Konflikt mit eindeutiger
representative_billing_migrations-Mitgliederzeile ist explizit aufzulösen;
beide alten Entscheidungsverlaeufe muessen auditierbar bleiben.
Die separate Zielvorschau der zwei Dubletten bestaetigt ausserdem eine bereits
am alten Dossier belegte Passnummer. Daher keine vorgezogene Teiluebernahme der
Kennnummern: beide Zielzuordnungen bleiben fuer den atomaren Merge vorgemerkt.
Kein simples DELETE, kein FK-Cascade, keine Feldbaseline zuruecksetzen und
keine Live-Pausschalimporte. Diese Voraussetzungen wurden im oben verlinkten Folgerelease geprueft und
erfuellt; der Merge ist abgeschlossen.

Vier Quellfaelle mit unbekanntem Ziel bleiben unzugeordnet. Pruef-XLS bislang
nicht ueberschrieben; die expliziten Entscheidungen liegen privat getrennt vom
originalen, unveraenderten Arbeitsbuch.
