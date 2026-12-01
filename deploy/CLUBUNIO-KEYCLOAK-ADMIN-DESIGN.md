# Keycloak-Administrationsdesign (01.12.2026)

Aktives bestehendes Admin-Theme `clubunio`, geerbtes `keycloak.v2` auf Keycloak
26.8.2. Neues versioniertes CSS: ClubUnio-Blau, dunkle Navigation, abgerundete
Arbeitsbereiche, Fokusmarkierung und mobile Abstaende. Native Dark-Mode-
Oberflaechen und reduzierte Bewegung beruecksichtigt. Keine neuen UI-Texte;
Keycloak-Sprachkataloge bleiben zustaendig.

Logo-Pfad mit fuehrendem Schraegstrich korrigiert: Startseite und Masthead
verwenden unterschiedliche interne Pfadverknuepfungen. Beide Bilder laden.

Nur Admin-CSS und theme.properties auf auth.clubunio.com bereitgestellt.
Keine Migration, keine Realm-/Client-/Benutzer-/Berechtigungsaenderung.
Die gemeinsame Auth-Instanz wurde zur Cacheerneuerung kurz neu gestartet;
waehrend des Starts war voruebergehend HTTP 502 sichtbar.

Rueckweg: `/root/clubunio-releases/keycloak-admin-20261201/admin-before`
auf `/opt/keycloak/themes/clubunio/admin` zurueckkopieren und Keycloak neu
starten. Das neue CSS kann unreferenziert liegen bleiben.

Referenz: https://www.keycloak.org/ui-customization/themes
