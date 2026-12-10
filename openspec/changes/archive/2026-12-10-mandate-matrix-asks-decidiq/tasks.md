# Tasks: mandate-matrix-asks-decidiq

## 1. Ask decidiq

- [x] 1.1 A `DecidiqMandates` adapter (container lookup under FleetAppId, cents to euro at the seam, fail closed without decidiq) for `check`, `heldBy`, `holdersOf` and `record`, with unit tests on a fake decidiq.
- [x] 1.2 `DelegatedAuthorityGuard` records each authorised use through `record()`; the case's mandate audit trail reads `AuthorityUseLog::usesOf(caseId)`. (The guard's confirmed verdict carries its use; `MandateUseRecorder` records it when `CaseMoveLedger::record` writes the committed move's status record, so a guard evaluated only to offer a transition records nothing. The trail reads the local rows and then decidiq's, each decidiq row marked `source: decidiq`.)
- [x] 1.3 `DecisionDocument/MandaatVerifier` asks `check()` with the beschikking's amount; the `mandaat-regeling` level walk goes.
  (Act keys decided 7 Dec 2026, option (c): the case type declares `decisionActs`, one act per kind of decision; an
  undeclared kind refuses 409 without asking decidiq. `feeAmount` is euro, sent as cents through `DecidiqMandates::check`.
  `mandateGranted` records decidiq's allocation as `mandateSchemeId` and the act as `mandateLevel`. An unreachable
  register or unreadable case type refuses 503; an act decidiq does not authorise stays `mandaat_insufficient` 403.)
- [x] 1.4 `CaseType/RoleMandateCeilings` and the applicable-mandates read use `heldBy()`.
  (`Mandate/CaseMandates` answers `GET /api/mandate/cases/{caseId}/applicable` from `heldBy()` for the session user,
  narrowed to the case type's declared act when a `decisionType` is named; decidiq that cannot answer refuses 503.
  A role's Decide cell asks `heldBy()` for each current holder (`Mandate/RoleHolders`, from the role assignments, as
  decision (b) names accounts) and keeps the authorities for the case type's `decisionActs`; none declared counts every
  one. `DecidiqMandates::check` shares the adapter's one catch, so the swallowing-catch ceiling stays at 231.)
- [x] 1.5 Escalation opens an OpenRegister user task with `holdersOf()` as candidates (design.md section 3).
  (`POST /api/mandate/escalations` calls `Mandate/CaseMandates::escalate()`: the case type's declared act, decidiq's
  `holdersOf(act, amount)` as `candidateUsers`/`candidateGroups`, no assignee, written through the engine's import path,
  `kind: mandate-decision`, act and decision kind in `metadata.dossiq.mandate`. Nobody holding the act refuses 409
  `mandate-no-holder`; decidiq or the engine unreachable refuses 503. Approve and reject of rows opened before this
  stay on `MandaatEscalatieService` until group 3 removes it.)

## 2. Move the rows

- [x] 2.1 `occ dossiq:mandates:copy-to-decidiq [--dry-run]`, idempotent on `migratedFromObject` (design.md section 2; holder question decided 7 Dec 2026, option (b): one delegation per assignment and mandate naming the account, windows intersected). Mandates narrowed by case type, case-type group or confidentiality are skipped with that reason, never copied wider.

## 3. Retire the local matrix (after 2.1 reports zero on the reference instances)

Decided 10 Dec 2026 (Ruben, decisions/RUBEN-DECISIONS.md 3, option (a)): decidiq stays optional and the local matrix
stays as the fallback, the same rule as committees (8 Dec). 3.1 to 3.3 close as "fallback stays": nothing is deleted.
`Mandate/LocalMandates` answers `check`, `heldBy` and `holdersOf` from the local matrix (read through
`MandateCopyToDecidiq::localDelegations`, the copy's own projection) when decidiq is not installed; `DecidiqMandates`
and `Transitions/DelegatedAuthorityGuard` ask it instead of refusing. Decidiq installed but unreadable, or a local
matrix that cannot be read, still refuses.

- [x] 3.1 (closed: fallback stays) Delete `MandaatCheckService`, `MandaatEscalatieService`, `MandaatGebruikService`, `MandaatImportService`, `Mandaat/MandaatCsvParser`, `Mandaat/MandaatRepository`, `Mandaat/MandaatRegistryService`, `MandateCheck`, `MandateApproval`, `MandateImportTally`, their interfaces and `ContractBindings` rows, `MandaatMatrixController`, `MandaatRegistryController` and the `/api/mandate/*` routes.
- [x] 3.2 (closed: fallback stays) Remove `DelegationImportPanel`, `RoleAssignmentsTable`, `DelegationMatrixTab`; the settings page links to decidiq's delegations index.
- [x] 3.3 (closed: fallback stays) Deactivate the five schemas (rows stay readable) and retire the stored keys `mandaat_decidesk_connection`, `mandaat_default_extension_days`, `mandaat_auto_finalize_approved`.
- [x] 3.4 Tick `procedures-are-configuration-dossiq` T12.
  (The ask side and the fallback are built; the three stored keys keep their values with the local matrix.)
