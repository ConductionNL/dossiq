## REMOVED Requirements

### Requirement: REQ-PSH-001 — Supplier portal endpoints derive scope from the authenticated session, not a client parameter
The supplier portal backend no longer exists in dossiq.

## MODIFIED Requirements

### Requirement: REQ-PSH-003 — The logo validator is wired into its write path
`TenantConfigurationService::validateLogoUpload()` SHALL be invoked before a tenant logo is persisted, and SHALL fail closed (reject the write) on invalid input.
