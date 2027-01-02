# Decision specs use English names

Ruben decided on 1 Jan 2027 (ConductionNL/dossiq#10353, item 7) that beschikkingen are part of dossiq as the English concept "decision", and that technical names (routes, classes, schemas, properties, events) are never Dutch. The decision specs still named them in Dutch. This change renames them in the specs, so the code renames that follow (ConductionNL/dossiq#11347, #11348, #11349, #11350) have English names to build from.

## What changes
- The capability `beschikking-generatie` is renamed `decision-generation`. `vth-beschikking-generation` is folded into it as REQ-CRS-06 and its folder removed.
- Every route, class, schema, property, state and event named in `decision-generation` is English: `/api/decisions` with `/{id}/approve`, `/audit-package`, the classes `DecisionController`, `DecisionLifecycleService` and `DecisionGenerationService`, the `decision` schema, `stateMachineLog.transition` (`from`, `to`, `at`), the states `draft`, `approved-mandate`, `signed`, `sent`, `archived`, and the fields (`addressee`, `scope`, `rationale`, `caseId`, `announcementDate`, `objectionTermEndDate`, and so on).
- Scenario and requirement titles say "decision", not "beschikking" or "besluit".
- The two drifted route scenarios ("A composition request carries the case id and returns a PDF preview", "The decision entity is fully queryable") name the routes the code will serve after ConductionNL/dossiq#11347, with the case reference as `caseId`.
- In `decision-document` the decision types in examples are `grant` and `rejection`.
- Every `@spec` and `@e2e` reference to the old capability name or to a renamed scenario slug is updated, and `openspec/parity/capabilities.json` lists the new capability.

## Out of scope
- The code still carries the Dutch names until ConductionNL/dossiq#11347 to #11350 land. The `@e2e exclude` lines keep citing the existing test files and test names, which do not change here.
- ZGW standard names (`informatieobject`, `zaakinformatieobject`, `besluittype`) stay, because they belong to the Common Ground standard.
- Dutch stays in labels, translations, quoted user-facing messages and examples.

Spec: this change. Story: ConductionNL/dossiq#11346.
