# Tasks

- [x] `PortalCaseAppointments` reads a case's public appointments through OpenRegister
- [x] `PortalCaseReaders::caseAppointments`, `PortalContributionProvider::caseAppointments`
- [x] "Mijn zaken" declares `appointments` (goldens regenerated)
- [x] Unit tests
- [x] kvk example set: the Fenna Roelofs appointment gets public words (after openregister#13807 is in the kvk pin)
  - Done 7 Dec 2026 (live-thematiq-1, dossiq#8824): kvk.json gives `kvk-afspraak-fenna` `public: {summary: "Identiteitscontrole en KVK-nummer", location: "KVK-kantoor Utrecht, balie 2"}`. Live on NC 34.0.6 + PostgreSQL 16, OpenRegister main 0cc88fff (#13807 in), dossiq development 4b672a59 + this PR: `occ openregister:example-set:install kvk` linked 10 appointments, 1 with public words; `PublicLinkedEvents::forObject` and `PortalContributionProvider::caseAppointments` on HR-2026-0412 answer `[{title: "Identiteitscontrole en KVK-nummer", location: "KVK-kantoor Utrecht, balie 2", start, end}]`, on a case with only an internal appointment `[]`.
