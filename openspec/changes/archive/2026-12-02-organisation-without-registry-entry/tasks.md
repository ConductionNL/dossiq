# Tasks

- [x] Register fragment `25-unregistered-organisation.json` with schema `unregisteredOrganisation` (ns#Requester)
- [x] `PARTY_SCHEMAS` and `RequesterProjection::SETS` include it, last
- [x] Unit tests: projection, case leaf reader, schema shape, schema version digest
- [x] La Frankendesk set: Stadt Freiburg as unregistered organisation, requester of 2026-0412, 2026-0401, 2026-0420
- [x] Pipelinq's frankendesk client Stadt Freiburg carries the same masterEntityRef (pipelinq development, lib/Settings/example-sets/frankendesk.json)
- [x] Requester picker searches the new set: `InitiatorPickerModal` offers `unregisteredOrganisation` (title `{name}`, second line `{country}`), `initiatorChoice("organisation", row)` records it as a company without a number (`organisationResult`); the selection line shows no empty brackets. vitest: `initiatorSearch.spec.js`, `initiatorPickerModal.spec.js`.
