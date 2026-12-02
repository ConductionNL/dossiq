# Delta: portal-contribution

## ADDED Requirements

### Requirement: A status action may name its status by role or name (REQ-PCSB-001)

A case type's `portalStatusActions` MAY be keyed by a status's `role` or by its
`name` in any language, besides its uuid. On every create and update of a case
type, dossiq MUST add, for each key that is not the uuid of one of the case
type's statuses (inherited ones included) and that names one, the same entry
under that status's uuid. A role MUST win over a name; of two statuses with the
role, the one with the lowest `order` is meant. The key as written MUST stay. A
key that names no status adds nothing. When the statuses cannot be read the
save MUST go on as written.

#### Scenario: An example set names the step by its role
- GIVEN the omgevingsvergunning case type, whose status "In behandeling" has role `in-progress`
- WHEN it is saved with `portalStatusActions: {"in-progress": {"label": "Stuur de ontbrekende stukken", "kind": "task", "target": "aanvulling"}}`
- THEN it is stored with that entry under `in-progress` and under the uuid of "In behandeling"
- @e2e exclude pre-persist hook, covered by PHPUnit `CaseTypeStatusActionKeysListenerTest` and `ZuiddrechtOmgevingsvergunningStatusActionsTest`

#### Scenario: A key that names no status adds nothing
- GIVEN a case type without a status named or with role `ingetrokken`
- WHEN it is saved with `portalStatusActions: {"ingetrokken": {...}}`
- THEN it is stored as written
- @e2e exclude covered by PHPUnit `StatusActionKeysTest`

### Requirement: A request names its task type and its day (REQ-PCSB-002)

`vragenAanU` MUST project `kind`, the task type a `task` button names as its
`target`, and MUST declare `dueField: hersteltermijn`, so the portal's banner
names the day the answer is asked by.

#### Scenario: The button opens the open request
- GIVEN a case in progress with an open request for completion of kind `aanvulling`
- WHEN the portal draws the step's `task` button with target `aanvulling`
- THEN the button opens that request
- @e2e exclude a declaration; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheQuestionsToTheResidentAreScopedAndMinimal

## MODIFIED Requirements

### Requirement: The case page orders its blocks as the Zaak board

The case page SHALL declare the requests on the case below the steps, as
"Uw taken bij deze zaak", and Gegevens before Stukken and the timeline.

#### Scenario: The facts come before the documents

- **GIVEN** the resident's case page
- **WHEN** it is declared
- **THEN** its blocks SHALL read citizenCase (outcome), steps, tasks, detail, documents, timeline, the calls to action, citizenCase
- @e2e exclude {a declaration; asserted in tests/Unit/Portal/PortalCasePageTest.php::testTheCasePageCarriesTheResidentsOwnCase}
