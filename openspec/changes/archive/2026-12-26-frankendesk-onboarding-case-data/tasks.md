# Tasks

- [x] 1.1 roles Aanvrager, Behandelaar and Techniek on fd-onboarding-freiburg
- [x] 1.2 four documents with fictional files, joined to the case
- [x] 1.3 Intake task with six checklist points, four done
- [x] 1.4 Inês's note on the Keycloak coupling
- [x] 1.5 tests/Unit/Settings/FrankendeskOnboardingCaseDataTest.php
- [x] 2.1 frankendesk pins this commit (workspace-demo apps.env pins dossiq 550f202f, which contains it)
- [x] 2.2 compdiff frankendesk DqCase measured on a build with this set
  > Measured 4 Dec 2026 (helper-portaliq-2): NC 34.0.6 + PostgreSQL 16 (php -S), OpenRegister main 6294dbb6, dossiq development 29aee94f + this PR, thematiq a21b324, launchpad a13c157, pipelinq 72fa3f2, seeded as frankendesk#36's snapshot/seed.sh (packages organisatie-onboarding werkplek-beheer, then the set with --adopt ines --adopt anneli) plus snapshot/demo.sql; design-system main bd17d86 compdiff, user ines, --lang nl --ds frankendesk.
  > frankendesk's own row (first row of Alle zaken) opened a generic demo case: high 13 / medium 9 (baseline 13 / 7). Measured on the board's case, `{object:dossiq/case:identifier=2026-0412}` (Onboarding Stadt Freiburg): high 13 / medium 10. The set's data reaches the page (four documents in Bestanden, the Intake task in Taken, Mathilde's request text, Ines as handler, term 8 days to 12 December).
  > Left, the layout gap (board vs the generic case page, not data): the board's header card with breadcrumb and five-step lifecycle (live shows six statuses of the package), the Intake checklist card, the Aanvraag card, the Betrokkenen card with roles, Gekoppeld links and the Notitie card are not drawn on the case page; live adds Wat nu?, Zaakgegevens, Prioriteit, Locaties, Zaakplan, Toegang and Status cards. A case-page layout for the onboarding case type is a separate change.
