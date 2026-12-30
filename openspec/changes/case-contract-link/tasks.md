# Tasks

- [x] Write `openspec/changes/case-contract-link/` (proposal, spec delta, tasks)
- [x] A mount-mode leaf `dossiq-contract-links` reading `GET /apps/integriq/api/contracts/links/{uuid}`, registered only when integriq is installed, placed in the case page's Linked card in both profiles
- [x] Remove the stored-URL link, if the case page has one (it had none)
- [x] The Cases page's search handler `caseOutsideKeySearch`, reading `GET /apps/integriq/api/contracts/by-key/{key}`
- [x] Vitest: the leaf through nextcloud-vue's Linked card, and the search handler
