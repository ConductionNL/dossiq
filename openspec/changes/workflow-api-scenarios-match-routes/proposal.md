# Workflow API scenarios match the routes

## Why

The API Contract requirement of `workflow-definition-engine` names four routes that do not
exist (`/api/workflows/...`, `/api/cases/.../transitions/...`). The code serves
`/api/workflow-definitions/...` and `/api/case/{caseId}/transition`. A scenario that names a route
nobody serves cannot be proven by a test and is skipped as spec drift (found on #11022).

Story: ConductionNL/dossiq#11263.

## What changes

- The four scenarios name the route the code serves, with the request and answer shapes the
  controllers use.
- Each carries an `@e2e exclude` that points at the controller unit test that asserts it.
- No route, controller or service changes.
