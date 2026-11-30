# Approval gates name their governance body

## Why

A gate approval this app raises (`ApprovalRequest` -> `DecisionRequestedEvent`) names no governance
body. decidiq then resolves the decision's domain to its fail-closed `restricted` one, where `decide`
is not permitted, so no case approval can reach `decided` and the gated act stays refused forever
(live-dossiq-1, 30 Nov 2026 02:14Z; `decision-outcomes-on-the-case.spec.ts` 'granted lets the besluit
through' red).

Decision (FINISH-ORDER.md DECISIONS, 30 Nov 2026 03:50Z, "dossiq/decidiq gate approval governance
body", option (a)): dossiq passes the governance body its case type declares on the raise; a case
type that declares none keeps the fail-closed refusal with a message naming the missing body; the
e2e seeds an operations-domain body on its case type.

## What changes

- An `approvalGates` row may name `governanceBody`, the id of a decidiq governance body
  (register fragment `74-approval-gates-name-their-governance-body.json`).
- `ApprovalGateDeclaration` reads it (a string, trimmed; anything else names none).
- `ApprovalRequest` sends it with the raise; `ContractDecisionDelegationService` puts a named body
  in the event payload's `governanceBody`, which decidiq writes onto the decision
  (decidiq `a-raised-decision-names-its-governance-body`, REQ-DDE-009).
- A gate naming none sends none: decidiq keeps the decision fail-closed and its refusal says the
  body is missing.
- The e2e seeds an `operations`-domain governance body in decidiq and names it on the gate.

## Not in this change

No access is widened by default. The admin form for case type approval gates is unchanged; the
field is reachable through the case type object.
