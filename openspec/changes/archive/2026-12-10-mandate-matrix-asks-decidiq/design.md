# Design: mandate-matrix-asks-decidiq

## 1. How dossiq asks

In-process, through the server container under decidiq's `FleetAppId`, exactly as `DelegatedAuthorityGuard` already does: no HTTP, no shared database. No decidiq on the instance means every mandate question refuses (fail closed), as the guard does today.

Act keys: dossiq's act for a mandate question is the case type's configured `actField` value (today `mandaatCategorie` on `bvw-mandaatbesluit`) or, for a beschikking, the act its case type declares for the beschikking's `decisionType` under `decisionActs` (decided 7 Dec 2026, option (c): `decisionType` alone is a fleet-wide verb, so an undeclared kind refuses rather than becoming an organisation-wide mandate). The case type is not part of the key: decidiq delegations carry no case-type dimension, and an organisation that wants a per-case-type mandate names a per-case-type act.

Amounts: dossiq stores integer euro cents (ADR-031); decidiq takes euro. The adapter divides by 100 at the seam and nowhere else.

## 2. Moving the rows

`occ dossiq:mandates:copy-to-decidiq [--dry-run]` reads every `mandaat` under an active `mandaterings-besluit` and writes one decidiq `authority-delegation` per row, recording the source id in `migratedFromObject` so a second run writes nothing new. `plafondCents` becomes `financialCeiling` in euro, `decisionTypes` becomes `acts`, `subdelegatie` becomes `subMandatePermitted`, the besluit becomes the delegation's granting decision reference, and validity copies over.

The holder is the open question: a dossiq mandate is held by an `organisatie-rol`, and a person holds a role through an assignment with its own window (`primair`, `waarnemer`, `tijdelijk`). Options:

- (a) one Nextcloud group per role (`dossiq-role-<slug>`), members synced from current assignments; the delegation names the group. Simple, but the assignment windows are lost: a `tijdelijk` holder keeps the mandate until the sync removes them.
- (b) one delegation per assignment and mandate, naming the account, with the assignment's window intersected with the mandate's. Keeps every window exact; more rows, and a new assignment needs a new delegation.
- (c) (a) for `primair` assignments and (b) for `waarnemer`/`tijdelijk`.

Recommendation (b): the windows are the substitution rule, and decidiq's check already judges windows per row.

Decided 7 Dec 2026 (FINISH-ORDER DECISIONS): option (b). The delegation's window is the intersection of the mandate decision's (`effectiveFrom`..`expiryDate`), the mandate's and the assignment's (`validFrom`..`validUntil`); a pair whose window is empty or already closed is skipped. `migratedFromObject` is `dossiq:mandate/<mandate id>/assignment/<assignment id>`. A mandate narrowed by `caseTypes`, `caseTypeGroups` or `confidentialityLevels` is skipped with that reason: a decidiq delegation has no such axis, so copying it would grant more than the local row does.

## 3. Escalation

A refused act opens an OpenRegister user task on the case, candidates the users and groups `holdersOf(act, amount)` names. Approve and reject are the task's outcomes; reroute on a personnel change is OpenRegister's candidate re-resolution. Nothing escalation-specific stays in dossiq.

## 4. Order

Groups 1 and 2 ship first and run beside the local matrix; group 3 removes it once the copy reports zero rows left to copy on the reference instances.
