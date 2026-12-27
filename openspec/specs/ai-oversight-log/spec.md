# ai-oversight-log Specification

## Purpose
Record what the AI assistance did on a case, so an overseer can query the entries, export them under RBAC and review them on the oversight surface.
## Requirements
### Requirement: Audit entries are queryable

`GET /api/ai/audit` SHALL return the recorded `aiAuditEntry` objects from OpenRegister — filterable by `caseId` and `type`, paged via `limit` (default 50, max 200) and `offset`, newest first. The stub response SHALL be gone.

#### Scenario: Filtered audit listing

- **GIVEN** recorded audit entries for two cases
- **WHEN** a behandelaar requests `GET /api/ai/audit?caseId=<case-a>`
- **THEN** only case A's entries return, newest first, with paging metadata

@e2e exclude the HTTP contract of GET /api/ai/audit (filter, order, paging; PHPUnit); the page over the same entries is scenario 'Oversight page lists AI activity'

#### Scenario: Stub removed
@e2e exclude covered by tests/Unit/Controller/AiControllerAuditIndexTest.php::testAuditIndexReturnsRealEntriesNotStub (phpunit)

- **WHEN** the audit endpoint is called
- **THEN** the response contains real entries (or an empty list) — never the placeholder message "implement with OpenRegister object listing"


### Requirement: RBAC-gated export

`GET /api/ai/audit/export` SHALL stream the audit log as CSV (all schema fields; `format=json` optional), and SHALL be restricted to members of `auditors`, `secretariaat`, `beheerders`, `admin` groups or NC admins — the same gate as the parafering audit export. Unauthorized users receive 403.

#### Scenario: Auditor exports CSV
@e2e exclude covered by tests/Unit/Controller/AiAuditExportControllerTest.php::testExportAllowedGroupReturnsCsv (phpunit)

- **GIVEN** a user in the `auditors` group
- **WHEN** they request the export
- **THEN** they receive a `text/csv` download containing one row per audit entry with type, action, caseId, model, confidence, userAction, reason, userId and timestamps


#### Scenario: Unauthorized export denied

- **GIVEN** an authenticated user in none of the allowed groups
- **WHEN** they request the export
- **THEN** the response is 403 and no data is returned

@e2e exclude an HTTP status (403) of GET /api/ai/audit/export for a user outside the allowed groups; the page offers no export to that user

### Requirement: Oversight surface

The manifest SHALL declare an "AI oversight" `index` page at `/settings/ai-oversight` over `(dossiq, aiAuditEntry)` with a detail page showing the full entry (prompt, suggestion, human decision), following the existing settings index-page pattern.

#### Scenario: Oversight page lists AI activity
@e2e exclude the list and its detail page moved to hermiq; dossiq keeps only the Settings entry, covered by tests/vitest/aiOversightSettingsLink.spec.js ('opens hermiq\'s AI oversight page', 'is offered only while hermiq is installed') (vitest)

- **GIVEN** an authorized user opens Settings → AI oversight
- **THEN** a list of AI audit entries renders with type, action, model, userAction and user columns
- **AND** opening a row shows the full prompt/suggestion/decision detail


### Requirement: Suggestion-time logging completeness

Every AI operation exposed by `AiController` (classify, extract, ask, summarize, suggestRouting, suggestNext) SHALL record an audit entry at suggestion time, including at minimum: type, model, prompt reference, suggestion, confidence, userId.

#### Scenario: Summarize is logged
@e2e exclude covered by tests/Unit/Service/AiServiceAuditLoggingCompletenessTest.php::testSummarizeLogsAuditEntry (phpunit)

- **GIVEN** AI assistance is configured
- **WHEN** a user requests a case summary
- **THEN** an `aiAuditEntry` is recorded for the summarize operation before the response returns


