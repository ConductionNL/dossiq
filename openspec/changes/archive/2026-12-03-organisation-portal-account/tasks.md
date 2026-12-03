# Tasks: organisation-portal-account

- [x] **T01**: Header action `create-portal-account` on `OrganisationDetail` (REQ-ORG-ACC-001)
  - `npm run check:manifest`, `npm run test:l10n`
- [x] **T02**: Strings in `l10n/` (en, nl)
- [x] **T02b**: No audience in the request: the portal's business audience applies (portaliq REQ-PIS-OBJ-003)
- [x] **T03**: Live on the KVK stack: the dialog creates Fenna's account (live NC34 + PostgreSQL 16, 2026-12-03: Sanne Verhoeven, kvk set + mijn-kvk, POST 200 `Account created for Bakkerij De Gouden Korst`; Fenna then signs in to Mijn KVK with audience `business`)
