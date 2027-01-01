## MODIFIED Requirements

### Requirement: API Contract

The workflow engine SHALL provide REST endpoints for the workflow lifecycle (clone to a draft, publish, deprecate, read the active definition) and for executing a case transition. CRUD on `workflowTemplate` objects is served by OpenRegister (`/api/objects/<register>/<schema>`), not by these routes.

#### Scenario: GET /api/workflow-definitions/active/{caseTypeId} returns the active definition of a case type
@e2e exclude covered by WorkflowDefinitionControllerLifecycleTest::testActiveAnswersTheDefinitionOrNotFound (phpunit)

- GIVEN a case type with an active workflow definition
- WHEN an admin calls `GET /api/workflow-definitions/active/{caseTypeId}` (`workflowDefinition#active`)
- THEN HTTP 200 returns `{ success: true, definition }` with the definition that is published and active
- AND HTTP 404 returns `{ success: false, error: "No active workflow definition" }` when the case type has none

#### Scenario: POST /api/workflow-definitions/{id}/clone creates a new draft version
@e2e exclude covered by WorkflowDefinitionControllerLifecycleTest::testCloneReturnsTheNewDefinition and testCloneThatFailedIsABadRequest (phpunit)

- GIVEN an existing workflow definition
- WHEN an admin calls `POST /api/workflow-definitions/{id}/clone` (`workflowDefinition#cloneDefinition`)
- THEN a new draft is created from it, on the same case type and route, with the next version number, `isDraft = true` and `isActive = false`
- AND HTTP 200 returns `{ success: true, definition }` with the new draft
- AND HTTP 400 returns `{ success: false, error: "Could not clone workflow definition" }` when the draft cannot be made

#### Scenario: POST /api/workflow-definitions/{id}/publish publishes a draft
@e2e exclude covered by WorkflowDefinitionPublishTest::testEveryPublishOutcome (phpunit)

- GIVEN a draft workflow definition
- WHEN an admin calls `POST /api/workflow-definitions/{id}/publish` (`workflowDefinition#publish`)
- THEN the draft becomes published and active (`isActive = true`, `isDraft = false`) and the previously active definition of its route is deprecated
- AND HTTP 200 returns `{ success: true, definition }`
- AND a refusal answers `{ success: false, error }`: 422 when a task declaration or a step configuration is not valid, 400 (`Could not publish workflow definition`) otherwise

#### Scenario: POST /api/case/{caseId}/transition executes a workflow transition
@e2e exclude covered by StatusTransitionControllerExecuteTest::testTheEngineGetsTheTransitionCommentAndResult and testAFailedGuardIsAConflict (phpunit)

- GIVEN a case with available transitions
- WHEN a signed-in user calls `POST /api/case/{caseId}/transition` (`statusTransition#execute`) with body `{ transitionId, comment?, resultTypeId? }`
- THEN the engine executes the guarded transition and HTTP 200 returns its result
- AND HTTP 400 is returned when `transitionId` is missing, HTTP 401 when nobody is signed in
- AND HTTP 409 returns `{ error: "transition-guard-failed", code, failedGuards, message }` when a guard is not met, and the case does not move
