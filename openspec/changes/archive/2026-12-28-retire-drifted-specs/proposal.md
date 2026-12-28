# Retire or rewrite specs that describe retired code

## Why
Several dossiq specs still describe services, properties or flows that are no longer in `lib/` or the register. Their scenarios cannot name a passing test, so the coverage report counts them as uncovered, and a reader could write tests against a retired design. Story: ConductionNL/dossiq#10497.

## What changes
Each listed spec is rewritten to the shipped design, or its requirements are removed with a pointer to the spec that replaced them. Every scenario that stays names its test or carries a reasoned `@e2e exclude`.

- `tenant-schemas`: the `isolationMode` and `dataResidency` enums and the unique `slug` constraint are gone from the register; the five satellites reference OpenRegister's Organisation instead of the Tenant schema. REQ-009-SCHEMA (tenant-scoped queries at materialisation) is removed: the active tenant is OpenRegister's active organisation (tenant-organisation-boundary REQ-TAO-002).
- `termijn-escalation`: retired. The daily scan is gone and both requirements are described by termijnbewaking-op-engine-timers (REQ-TOT-002, REQ-TOT-003, REQ-TOT-004); its parity entries now point there.
- `vth-config-foundation`, LHSO requirement: the `lhs-matrix` package seeds a 48-cell matrix on three axes (severity, behaviour, actor type) beside the 16-cell behaviour by consequence grid, whose fields are now English (`behaviourRow`, `consequenceColumn`, `interventionStep`). The requirement says so and its scenarios name their tests. Its workflow-template requirement is removed in favour of vth-workflow-templates, and its seed-case and master-repair-step requirement is removed because the `vth` package ships no cases.
- `tenant-provisioning` and `tenant-crud-lifecycle`: retired. dossiq has no provisioning service, no schema or database per tenant, and no tenant API or status machine; tenant-organisation-boundary (REQ-TAO-005, REQ-TOO-002 to REQ-TOO-004) describes what replaced them. Their parity entries now point there.
- `parafeerroute-engine`: retired. Its schemas and pages left on 2026-09-03 and the parafering runtime runs in decidiq; dossiq-decisions-to-decidiq (REQ-DDTD-001, REQ-DDTD-002) describes what is left.
- `vth-beschikking-generation`: keeps only the requirement that a flow step generates the decision letter (REQ-CRS-06), which `filinq.generate-document` and `DocumentGeneratedListener` deliver; generation, required fields and template management are removed in favour of decision-document (REQ-DDC-001 to 003) and generate-fills-per-template (REQ-CRS-11).

No behaviour changes.
