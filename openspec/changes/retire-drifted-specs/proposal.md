# Retire or rewrite specs that describe retired code

## Why
Several dossiq specs still describe services, properties or flows that are no longer in `lib/` or the register. Their scenarios cannot name a passing test, so the coverage report counts them as uncovered, and a reader could write tests against a retired design. Story: ConductionNL/dossiq#10497.

## What changes
Each listed spec is rewritten to the shipped design, or its requirements are removed with a pointer to the spec that replaced them. Every scenario that stays names its test or carries a reasoned `@e2e exclude`.

- `tenant-schemas`: the `isolationMode` and `dataResidency` enums and the unique `slug` constraint are gone from the register; the five satellites reference OpenRegister's Organisation instead of the Tenant schema. REQ-009-SCHEMA (tenant-scoped queries at materialisation) is removed: the active tenant is OpenRegister's active organisation (tenant-organisation-boundary REQ-TAO-002).
- `termijn-escalation`: retired. The daily scan is gone and both requirements are described by termijnbewaking-op-engine-timers (REQ-TOT-002, REQ-TOT-003, REQ-TOT-004); its parity entries now point there.
- Still to do in this change: `tenant-provisioning`, `tenant-crud-lifecycle`, `parafeerroute-engine`, `vth-beschikking-generation`, `vth-config-foundation`.

No behaviour changes.
