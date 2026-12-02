## ADDED Requirements

### Requirement: The clerk creates a portal account from the organisation page (REQ-ORG-ACC-001)

The organisation page SHALL offer "Create account" when portaliq answers `available` on
`GET /apps/portaliq/api/accounts/for-object`, and SHALL NOT draw it otherwise. The action SHALL
post the organisation (`register` `dossiq`, `schema` `kvkCompany`, its id), the typed e-mail
address and contact name and `claimFields {kvkNumber: kvkNumber}`, naming no audience (the portal's business audience applies), to
`POST /apps/portaliq/api/accounts/for-object`, and SHALL show portaliq's `message`.

#### Scenario: A deployment that names a portal
- **GIVEN** portaliq's `object_account_portal` names a published portal and Sanne holds `portal.provision`
- **WHEN** she opens Bakkerij De Gouden Korst and chooses "Create account" with fenna@example.org
- **THEN** the dialog shows the login name and the initial password

#### Scenario: A deployment that names none
- **GIVEN** `object_account_portal` is empty, or portaliq is not installed
- **WHEN** a clerk opens an organisation
- **THEN** no "Create account" action is drawn
