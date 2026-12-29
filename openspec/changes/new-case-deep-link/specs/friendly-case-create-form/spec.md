## ADDED Requirements

### Requirement: REQ-FCF-004 A Link Opens The New Case Dialog

The cases list SHALL open the existing New case dialog when its address carries `new=1`, and SHALL remove `new` from the address, keeping every other query parameter, so a reload or Back does not open the dialog again. There SHALL be no second create form: the link is turned into the library's `action=create`.

#### Scenario: The link opens the create dialog
@e2e exclude covered by tests/vitest/newCaseDeepLink.spec.js (vitest): the redirect that turns `new=1` into `action=create`

- **GIVEN** a user on `/apps/dossiq/cases?new=1&caseTypeIdentifier=conduction-issue`
- **WHEN** the page loads
- **THEN** the cases list SHALL open with the New case dialog open
- **AND** `new` SHALL be gone from the address while `caseTypeIdentifier` stays

#### Scenario: Any other value opens nothing
@e2e exclude covered by tests/vitest/newCaseDeepLink.spec.js (vitest)

- **GIVEN** a link with `new=0`
- **WHEN** the page loads
- **THEN** no dialog SHALL open and `new` SHALL be removed from the address
