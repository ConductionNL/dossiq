## ADDED Requirements

### Requirement: Each kind of issue is a case type (REQ-CTP-ISSUE-06)

The package `conduction-issues` SHALL ship the case types `conduction-taak` (Taak), `conduction-bug` (Bug), `conduction-wens` (Wens) and `conduction-vraag` (Vraag), each with the statuses, results, roles, flow and fields of `conduction-issue` except `type`, and with fixed uuid5 ids in the package namespace. `conduction-issue` SHALL stay for the cases that use it and keep `type`, marked deprecated. On the issue case types `component` SHALL be a choice of Conduction's app ids, `component`, `prioriteit` and `trackerStatus` SHALL be filters, the fields `definitionOfDone`, `specificatie`, `branch` and `taken` SHALL be declared, and `sprint`, `mijlpaal`, `schatting`, `tshirt` and `labels` SHALL say in their description that they are deprecated. It SHALL contain no issue-specific code.

#### Scenario: Each issue kind runs like an issue
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest::testEachIssueKindRunsLikeIssue
- **GIVEN** the package installed
- **WHEN** an administrator opens case type Bug
- **THEN** it SHALL have the statuses Nieuw, Refinement, Opgepakt, In behandeling, In review, Te deployen, Opgelost and Gesloten, the results Opgelost and Geen actie nodig, and the moves of Issue

#### Scenario: The case types have fixed ids
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest::testTheIssueKindsHaveFixedIds
- **GIVEN** the package installed on two instances
- **WHEN** integriq looks up case type Bug
- **THEN** both SHALL answer id `8e7b10a0-a178-599c-a996-dc27f51958d3`, and Taak, Wens and Vraag SHALL answer `d38663fc-6869-5748-95ed-b0ba11d79186`, `4e67e4da-2c88-5260-8211-4cb03f438648` and `3ded704c-3a9b-5a22-b963-0934cf4c404e`

#### Scenario: Component is a choice and a filter
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest::testComponentIsAChoiceAndTheTriageFieldsAreFilters
- **GIVEN** the Cases list with case type Bug picked
- **WHEN** a handler opens the filters
- **THEN** Component SHALL offer the app ids, and Component, Prioriteit and Status in de tracker SHALL be offered as filters

#### Scenario: A story's sections have a field
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest::testStoryFieldsTypeAndDeprecatedPlanningFields
- **GIVEN** a GitHub story issue with the sections Acceptance criteria, Definition of done, Spec, Branch and Tasks
- **WHEN** integriq syncs it onto a case of type Taak
- **THEN** the case type SHALL declare acceptatiecriteria, definitionOfDone, specificatie, branch and taken for those values

#### Scenario: The list shows issue columns
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest::testTheIssueListColumnsAreColumnsOfTheCasesPage
- **GIVEN** the Cases list
- **WHEN** a handler picks case type Vraag in the sidebar
- **THEN** the list SHALL show identifier, title, status, assignee, days in status and deadline, ordered by deadline
