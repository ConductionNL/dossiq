## ADDED Requirements

### Requirement: REQ-FCF-013 A Link Opens The New Case Dialog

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

### Requirement: REQ-FCF-014 A Link Presets The Case Type

A create link that carries `caseTypeIdentifier` SHALL open the New case dialog with the case type set to the version of that case type that is offered for new cases today (published, not replaced by a later version, valid today), so the form shows that case type's own questions (REQ-FCF-003). The link SHALL name the case type by its identifier, which every version shares; the dialog SHALL receive that version's uuid. An identifier that names no such version, or one the reader cannot read, SHALL open the dialog without a preset and SHALL raise no error.

#### Scenario: The link sets the case type
@e2e exclude covered by tests/vitest/newCaseDeepLink.spec.js (vitest): the redirect adds the uuid of the offered version as `caseType`, which the Cases page seeds into the dialog through `createQueryFields`

- **GIVEN** a user who may create cases and a published, current version of the case type `conduction-issue`
- **WHEN** they open `/apps/dossiq/cases?new=1&caseTypeIdentifier=conduction-issue`
- **THEN** the New case dialog SHALL open with that version as its case type

#### Scenario: An unknown case type
@e2e exclude covered by tests/vitest/newCaseDeepLink.spec.js (vitest)

- **GIVEN** `caseTypeIdentifier` names no case type the user can read, or only drafts and replaced versions
- **WHEN** the link is opened
- **THEN** the New case dialog SHALL open without a preset case type
- **AND** no error SHALL be shown
