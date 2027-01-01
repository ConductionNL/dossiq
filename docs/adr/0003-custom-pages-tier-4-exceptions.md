# ADR 0003 — The six custom pages left are Tier-4 exceptions

- Status: Accepted
- Date: 2026-12-08
- Decided by: the dossiq lane working issue #514 (DOSSIQ-FIXES batch 22)
- Relates to: ADR-024 (pages are manifest config over typed primitives), #514

## Context

Issue #514 counted 11 `type: custom` pages out of 58 and asked to convert them to typed
pages or record them as Tier-4 exceptions. Six have since become typed pages. Five are
left, and each one says in the manifest why a typed page cannot carry it:

| Page | Where | Why it stays custom |
|---|---|---|
| `PublicAppointment` | `src/manifest.json` | Anonymous, token-based page; nextcloud-vue has no typed public page. |
| `PublicStatus` | `src/manifest.json` | Citizen case tracker over OpenRegister's public case-token endpoint; same gap. |
| `PublicFederatedTransfer` | `src/manifest.json` | Remote organisation accepts or rejects a transfer with a share bearer token, not a session. |
| `ProcessingRegister` | `src/manifest.d/38-processing-register.json` | Reads OpenRegister's processing register (AVG art. 30) and dossiq's case types together; it holds no records of its own to index. |
| `CaseTypeFlow` | `src/manifest.d/69-case-type-flow.json` | The status and transition canvas is drawn by no declared widget. |

## Decision

These five stay `type: custom` as Tier-4 exceptions under ADR-024. Each keeps its reason in
the manifest (`_note` on the page, or `_meta.why-custom` on its fragment).
`tests/vitest/customPagesAreRecordedExceptions.spec.js` holds the list: a new custom page,
or one of these without its reason, fails the test until it is added here with a reason.

## Consequences

- The three public pages collapse into typed pages once nextcloud-vue offers an anonymous
  or token page type; then they come off the list.
- `CaseTypeFlow` collapses when a flow canvas widget exists in nextcloud-vue.
- `ProcessingRegister` stays custom while its data is read through an OpenRegister
  endpoint with its own access check.
- `MailIntakeLog` came off the list: it is an index page over the intake-log endpoint, and the
  endpoint's own role check answers 403, which the page shows as a refusal.
