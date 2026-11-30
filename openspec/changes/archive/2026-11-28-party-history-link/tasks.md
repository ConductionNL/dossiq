# Tasks: party-history-link

- [x] 1.1 Test: both side history cards link to their sidebar's `audit` tab, reading "Historie bekijken" (`tests/vitest/partyHistoryLink.spec.js`, red on development).
- [x] 1.2 `side-history` link on ContactDetail and OrganisationDetail; "View history" in en/nl.
- [x] 1.3 Live: "Historie bekijken" opens the History tab on DqContact and DqOrganisation on :8080, after the nextcloud-vue release. (live 28 Nov 2026, help-launchpad-2: NC 34.0.6 + MariaDB + Redis, OpenRegister main, dossiq development 0.4.72 with nextcloud-vue 2.235.2, Zuiddrecht set: 'Historie bekijken' in the Historie side card opens the sidebar on its history (the audit trail list with action, user and date filters) on DqContact (Henk Bakker) and DqOrganisation (Buurtvereniging Oost))
