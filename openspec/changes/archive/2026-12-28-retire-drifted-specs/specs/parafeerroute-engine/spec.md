## REMOVED Requirements

### Requirement: Parafeerroute Schema Registration

**Reason**: the `parafeerroute`, `parafeeractie` and `paraferingAuditEntry` schemas left the register on 2026-09-03, with the Voorstellen pages. A case type's sign-off chain is its `workflowDefinition`, and the decision is raised in decidiq. Superseded by dossiq-decisions-to-decidiq, "No local decision authoring" (REQ-DDTD-001), and case-management.
**Migration**: none; the legacy route objects were left behind with the schema.

### Requirement: Sequential Step Routing

**Reason**: dossiq runs no parafeer engine; dossiq#1666 moved the parafering runtime to decidiq. Superseded by dossiq-decisions-to-decidiq REQ-DDTD-001.
**Migration**: none.

### Requirement: Admin parafeerroute configuration

**Reason**: approval routes are authored in decidiq, and the `/settings/parafeerroutes` pages, including the read-only `/settings/parafeerroutes/:id`, are gone. Superseded by dossiq-decisions-to-decidiq, "No local decision-authoring UI" (REQ-DDTD-002).
**Migration**: none.

### Requirement: Override Route on Specific Voorstel

**Reason**: a running route is changed in decidiq, which runs it; dossiq has no voorstel object to override. Superseded by dossiq-decisions-to-decidiq REQ-DDTD-002.
**Migration**: none.
