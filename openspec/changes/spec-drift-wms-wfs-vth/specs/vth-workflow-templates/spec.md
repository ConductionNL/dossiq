## REMOVED Requirements

### Requirement: REQ-001: SeedVthWorkflowTemplates repair step SHALL idempotently seed the VTH workflow catalog from bundled JSON files
**Reason**: `SeedVthWorkflowTemplates` does not exist. The VTH case types and flows ship as the `vth` package ("VTH workflow template library" and "The VTH flows ship in the vth package" describe that).
**Migration**: Install the `vth` package.
