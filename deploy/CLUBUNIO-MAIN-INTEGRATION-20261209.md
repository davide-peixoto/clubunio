# Backend nach main zusammenfuehren

Benutzerauftrag09.12.2026: den geprueften Entwicklungszweig einschliesslich
Registrierungs-/Identitaetskorrekturen nach main zusammenfuehren. Basis main
da59c023, Quelle54fd86a5. Alle fuenf eigenstaendigen main-Commits zu Website-
Mannschafts-/Organisationsfeeds und geschuetztem Stage-Deployment erhalten;
automatische Zusammenfuehrung von API-Registry, Katalogen, Routen und Tests.

Eigener isolierter Integrations-Worktree; offene Marketingaenderungen im
kanonischen Checkout unberuehrt. Vollstaendige isolierte Offline-Regression
und Uebersetzungspruefung vor dem Push des exakten Merge-Commits, danach dessen
GitHub-Checks pruefen. Keine Datenmigration oder Instanzpromotion durch diesen
Merge: der geschuetzte Stage-Runner beobachtet ausschliesslich origin/stage.
Der Merge ersetzt kein PROD-Releasegate und keine Freigabe neuer Providerjobs.

Der zugehoerige Android31-Upload ist separat ausschliesslich fuer den internen
Google-Play-Test freigegeben. Build-/Trackbeleg im Mobile-Repository unter
`docs/MAIN-INTEGRATION-PLAY31-20261209.md`; kein oeffentlicher Store-Rollout.
