# ADR-006: The ZGW audit-trail reader and the sign-off row mapper are an ADR-022 documented exception

- **Status:** Accepted
- **Date:** 2026-12-19
- **Sunset:** 2027-06-30
- **Gate 23 rules:** 2, 3
- **Deciders:** Ruben van der Linde (coordinator decision of 19 December 2026, option (a)), dossiq architecture
- **Scope:** dossiq, the ZGW audittrail endpoints and the Parafen card of a policy note
- **References:** hydra ADR-022 (apps consume OpenRegister abstractions), exception clause. Hydra gate 23, `or-abstraction-anti-patterns`, rule 2 (audit trail) and rule 3 (approval workflow). ADR-004 of this app, which refuses renames as a way to clear a name rule. Canonical spec `voorbeeldzaken-navigation`.

## Context

ADR-022 gives the audit trail and the approval workflow to OpenRegister. Gate 23
enforces that on file name: rule 2 flags `*AuditTrail*.php` (and audit listeners
and validators), and rule 3 flags `*ApprovalChain*.php` and `*ApprovalStep*.php`.

Two dossiq files match. Each one already does what ADR-022 asks. They match only
on their names:

`lib/Service/Zgw/ZgwAuditTrail.php` keeps no trail of its own. It reads an
object's trail from OpenRegister through `ObjectService::getLogs()` and returns
it in the shape of the ZGW `audittrail` resource. It writes nothing. Where an
object has no entries, OpenRegister is absent or the read fails, it returns one
synthetic creation entry, so a ZGW client always gets a trail. This is the
consumer ADR-022 asks for: the trail belongs to OpenRegister, and dossiq only
translates it into the ZGW API.

`lib/Service/Cases/CaseApprovalStep.php` is not an approval engine. It is a pure
row mapper. It takes one decidiq sign-off stage and the latest action at that
stage, and returns the row the Parafen card shows: who, in which role, the state
word, whether the stage counts as signed, when, and the remark. It reads
nothing, keeps no state and decides no transition. `CaseApprovalRoute` does the
reading, and the sign-off itself stays in decidiq and OpenRegister.

A rename would clear both findings without changing any behaviour. ADR-004
already refuses that as a way to satisfy a name rule: the gate would reward a
cosmetic edit, and the names describe what the classes are. Changing gate 23 for
every app (for example, by not counting a read-only consumer) can follow as a
separate `.github` change if other apps hit the same case.

## Decision

Under the ADR-022 exception clause, the gate suppresses these paths for the rule
named after each one, and for no other rule. Every other rule in gate 23 still
judges both files.

- `lib/Service/Zgw/ZgwAuditTrail.php` (gate 23 rules: 2)
- `lib/Service/Cases/CaseApprovalStep.php` (gate 23 rules: 3)

The exception holds only while these facts hold:

- `ZgwAuditTrail` reads OpenRegister's trail and writes no audit record of its own.
- `CaseApprovalStep` reads nothing and holds no approval state or transition table.

A change that breaks either fact must drop that path from this list in the same
pull request.

## Consequences

- Gate 23 prints both suppressions with this ADR's name on every run, so they stay visible.
- On 2027-06-30 the sunset passes, and the gate counts both files again. By then,
  either gate 23 tells a read-only consumer from an implementation, or this ADR
  is renewed with a reason.
