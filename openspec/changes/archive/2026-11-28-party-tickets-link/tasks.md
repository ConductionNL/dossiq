# Tasks: party-tickets-link

- [x] 1.1 Test: both Tickets cards link to pipelinq by master entity, nl "Alle {total} tickets bekijken", no note (`tests/vitest/partyTicketsLink.spec.js`, red on development).
- [x] 1.2 Config + en/nl key.
- [x] 1.3 Live: "Alle 2 tickets bekijken" on DqContact opens Sanne de Vries's tickets in pipelinq on :8080. (live 28 Nov 2026, help-launchpad-2: NC 34.0.6 + MariaDB + Redis, OpenRegister main, dossiq and pipelinq development (nextcloud-vue 2.235.2), Zuiddrecht set incl. pipelinq's fragment: the Tickets card header link on DqOrganisation Buurtvereniging Oost reads 'Alle 4 tickets bekijken' and opens pipelinq's /tickets/party/{masterEntityRef}, which lands on its ticket list filtered to that client (4 van 4 tickets); on DqContact Henk Bakker 'Alle 1 tickets bekijken' opens his one ticket the same way. Sanne de Vries's tickets come with portaliq's set, not installed here. Follow-up seen: a single ticket reads 'Alle 1 tickets bekijken' (no singular form))
