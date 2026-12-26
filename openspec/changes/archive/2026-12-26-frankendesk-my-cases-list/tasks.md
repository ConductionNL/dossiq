# Tasks

- [x] 1.1 frankendesk.json `appConfig` `menu_overlay`: menu as the seed's, My cases opens `default:my-caseload`
- [x] 1.2 saved view `my-caseload` with the board's columns, tabs with counts, title, meta and count line
- [x] 1.3 en/nl catalogue entries for the four new strings
- [x] 1.4 vitest tests/vitest/frankendeskCaseList.spec.js (overlay merged over the simple profile)
- [x] 2.1 frankendesk seed drops its own `menu_overlay` line and pins this commit (workspace-demo: seed.sh no longer sets it, apps.env pins dossiq 550f202f)
- [x] 2.2 compdiff frankendesk DqCases measured on a build with this set
  > Measured 4 Dec 2026 (helper-portaliq-2): NC 34.0.6 + PostgreSQL 16 (php -S), OpenRegister main 6294dbb6, dossiq development 29aee94f + this PR, thematiq a21b324, launchpad a13c157, pipelinq 72fa3f2, seeded as frankendesk#36's snapshot/seed.sh (packages organisatie-onboarding werkplek-beheer, then the set with --adopt ines --adopt anneli) plus snapshot/demo.sql; design-system main bd17d86 compdiff, user ines, --lang nl --ds frankendesk.
  > frankendesk's own row (`/apps/dossiq/cases`, Alle zaken): high 7 / medium 19 (baseline 7 / 13). The board is My cases, so measured again on the route the menu's Mijn zaken opens (`?savedView=default:my-caseload`, the set's overlay): high 9 / medium 14. The saved view draws the board's title, tabs (Open, Wacht op organisatie, Afgerond, Alles), the Mijn zaken | Team werkplekken | Alles switch and the board's columns.
  > Found live and fixed in this PR: the set never put its handlers in dossiq-medewerkers, the group the dossiq register admits, so Ines read her cases but no case type or status (Type and Status showed ids, Organisatie empty); the set now declares the group with ines, anneli, jonas, piotr, nadia.
  > Left (not this change): the list shows 12 open cases, not the board's 5, because frankendesk's seed still runs dossiq:demo:seed and demo.sql hands Ines nine generic demo cases (frankendesk, lane FD); frankendesk's spec row should open `?savedView=default:my-caseload`; tab counts and the sidebar's Werkvoorraad team label/counts are not drawn as on the board; lukas, aoife and matteo (frankendesk seed users, not cast) are not in dossiq-medewerkers.
