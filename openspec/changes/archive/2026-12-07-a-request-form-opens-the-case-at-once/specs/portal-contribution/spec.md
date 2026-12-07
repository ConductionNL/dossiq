## MODIFIED Requirements

### Requirement: REQ-PORTAL-002 — The citizen audience MUST expose the 'Mijn gemeente' surface as subject-scoped, field-projected collections plus one safe create

For `audience: 'citizen'`, `getContribution()` MUST return `mijnZaken` (`case`) and `berichten` (`portaalBericht`, `kind: 'inbox'`), and, when a filing case type is set, `verzoeken`: the resident's own cases filtered on `caseType` to the filing case types. Each carries a `fields` whitelist without staff columns. Nothing MAY read or write `portaalVerzoek`.

#### Scenario: Citizen sees their own cases, inbox and requests

- GIVEN a resolved citizen subject and the filing case types `bezwaar` and `klacht-behandeling`
- WHEN `getContribution()` runs for `audience: 'citizen'`
- THEN the manifest lists `mijnZaken`, `berichten` and `verzoeken`, each with a `fields` whitelist
- AND `verzoeken` reads `case`, scopeField `portalSubject`, filtered on `caseType` in those two case types
- AND its page starts with `createKlacht`

#### Scenario: No filing case type, no requests list

- GIVEN no filing case type is set
- WHEN `getContribution()` runs for `audience: 'citizen'`
- THEN the manifest declares no `verzoeken` collection and no `verzoeken` page

#### Scenario: Every citizen scopeField and projected field exists on its schema

- GIVEN the citizen collections' schemas in `dossiq_register.json`
- WHEN each collection's `scopeField` and each `fields` entry is checked against the schema properties
- THEN every one exists (register-drift pin)
