# organisation-header-actions Specification

## Purpose
An organisation's page offers the lifecycle actions the board draws.

## Requirements

### Requirement: An organisation can be suspended, resumed and ended from its page

`EnvironmentOrganisationDetail` SHALL offer Suspend while the organisation is active and Resume while it is suspended,
both in the header, and End the organisation under More with a confirmation. Each SHALL call OpenRegister's organisation
lifecycle endpoint for the organisation (`suspend`, `activate`, `deprovision`) with PUT.

#### Scenario: An active organisation
@e2e exclude covered by tests/vitest/organisationHeaderActions.spec.js::shows Suspend and Resume in the header and End under More, confirmed and tests/vitest/organisationHeaderActions.spec.js::organisation-suspend calls OpenRegister suspend with PUT (vitest)

- **GIVEN** an active organisation's page
- **THEN** the header shows "Opschorten", and "Beëindigen" is under Meer, as on board DqTenant

### Requirement: The clerk creates a portal account from the organisation page (REQ-ORG-ACC-001)

The organisation page SHALL offer "Create account" when portaliq answers `available` on
`GET /apps/portaliq/api/accounts/for-object`, and SHALL NOT draw it otherwise. The action SHALL
post the organisation (`register` `dossiq`, `schema` `kvkCompany`, its id), the typed e-mail
address and contact name and `claimFields {kvkNumber: kvkNumber}`, naming no audience (the portal's business audience applies), to
`POST /apps/portaliq/api/accounts/for-object`, and SHALL show portaliq's `message`.

#### Scenario: A deployment that names a portal
@e2e exclude the request wiring is covered by tests/vitest/portalAccountAction.spec.js ('posts the organisation to portaliq and names no audience', 'hands over the KvK number as a claim field', "shows portaliq's message") (vitest); the login name and initial password are portaliq's answer, which needs a published portal that CI does not have
@e2e exclude covered by tests/vitest/organisationPortalAccount.spec.js::posts the organisation and the typed contact to portaliq's for-object endpoint and shows its message and tests/vitest/organisationPortalAccount.spec.js::names no audience, so the portal decides (vitest)
- **GIVEN** portaliq's `object_account_portal` names a published portal and Sanne holds `portal.provision`
- **WHEN** she opens Bakkerij De Gouden Korst and chooses "Create account" with fenna@example.org
- **THEN** the dialog shows the login name and the initial password

#### Scenario: A deployment that names none
@e2e exclude covered by tests/vitest/portalAccountAction.spec.js::is drawn only when portaliq is installed and answers available (vitest)
@e2e exclude covered by tests/vitest/organisationPortalAccount.spec.js::is drawn only where portaliq is installed and answers available (vitest)
- **GIVEN** `object_account_portal` is empty, or portaliq is not installed
- **WHEN** a clerk opens an organisation
- **THEN** no "Create account" action is drawn
