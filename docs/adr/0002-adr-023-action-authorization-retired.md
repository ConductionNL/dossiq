# ADR 0002 — ADR-023 action authorization (`requireAction`) is retired for dossiq

- Status: Accepted
- Date: 2026-12-08
- Decided by: Ruben van der Linde, 8 Dec 2026 (issue #625, "Ruben's decisions" in the dossiq fix list)
- Relates to: ADR-023 (action authorization), #805 (per-object IDOR fixes), change
  `openspec/changes/archive/2026-12-05-case-access-declared-not-guarded`

## Context

Issue #625 tracked the hydra-gates security-semantic findings of a 2026-05-26 scan. The largest group,
`no-admin-idor` (107), read every `#[NoAdminRequired]` controller method without a
`$this->actionAuth->requireAction($user, '<domain>.<verb>')` call as an action-authorization gap under
ADR-023. ADR-023's kit (`ActionAuthService`, the `InitializeActions` repair step and an actions matrix) was
never adopted by dossiq: no controller calls `requireAction()`.

In the meantime dossiq closed the gaps another way. #805 fixed the IDORs per object, and
`case-access-declared-not-guarded` moved the rule into the case schema's `authorization` block: OpenRegister
decides who may read a case and who may handle it (the assignee, the handling teams the case type names,
the assignedGroup matrix rows and every OpenRegister grant, inherited over the case hierarchy), and the
controllers put that question through `CaseAccessQuestion`, which fails closed.

## Decision

Dossiq does not adopt ADR-023's `requireAction()`. The per-object access the case schema declares, asked
through `CaseAccessQuestion` and the other per-object guards from #805, is dossiq's authorization posture.
Who may act on a case is a property of that case, not of a global verb matrix.

## Consequences

- No `ActionAuthService`, `InitializeActions` repair or actions matrix is ported into dossiq.
- A `no-admin-idor` finding on a method that resolves its object and asks `CaseAccessQuestion` (or another
  per-object guard) is answered by this ADR; a method that reads or writes an object WITHOUT a per-object
  question is still a real gap and is fixed at the method.
- The other #625 gate groups (route-auth, orphan-auth, unsafe-auth-resolver, route-reachability, stub-scan)
  are not decided here; they stay ordinary findings, fixed at the source.
- Should the fleet later make a verb matrix mandatory, this ADR is revisited, not silently overridden.
