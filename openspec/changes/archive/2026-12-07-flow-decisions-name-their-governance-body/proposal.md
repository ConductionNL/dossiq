# A decision a flow raises about a case names the body its case type declares

## Why

The live pass of 7 Dec 2026 found every decision the shipped `Case behandeling` flow raises in decidiq stuck in
`deliberating`: decidiq's `decidiq.request-decision` step raised it with no governance body, so it fell in decidiq's
fail-closed `restricted` domain ("The decision names no governance body"), and `openVoting` asks a meeting chair.
decidiq#2789 let the step name a body (step config `governanceBody`, else the object's own `governanceBody`). The
shipped flows are generic and cannot name an instance's body, so per the 30 Nov 2026 decision (option a) the case type
declares it.

## What changes

- `caseType.governanceBody` (uuid of a decidiq governance body) and `case.governanceBody` (stamped, hidden), in
  `lib/Settings/register.d/87-case-type-governance-body.json`.
- `CaseGovernanceBodyListener` puts the case type's body on every create and update of a case (cleared when the type
  declares none), next to `CasePortalThemeListener`.
- `case-flow-live-journeys.spec.ts` seeds an operations-domain body on the flow's case type, asserts the decision
  names it, and seats the admin in `behandelaars` for the preparation task (the group is provisioned empty).

## Impact

Two schema properties and one pre-save listener. A case type that declares nothing behaves as before.
