# Retire the supplier scenarios from security-hardening

## Why
The supplier portal backend (`SupplierAuthMiddleware`, `SupplierMasterDataMutationService`, the supplier controllers) was removed from dossiq; Portaliq owns the supplier surface. Three scenarios still described that code, so none could name a passing test.

## What changes
- REQ-PSH-001 (supplier scope from the session) is removed with its three scenarios.
- REQ-PSH-003 keeps only the logo validator; the KvK scenario is removed.

Spec: `openspec/specs/security-hardening/spec.md`. Story: ConductionNL/dossiq#10594.
