# Design: handling-team-takes-unclaimed-cases

## D-1. Opt-in per case type, default off
REQ-ACC-10 (Ruben, 16 Oct 2026) has a team member claim a case before acting on it, and the 5 Dec
decision keeps `handle` the assignee's. Both stay the default. A case type whose cases arrive in a
team queue without a handler (a portal intake) switches `handling.teamHandlesUnclaimed` on; Zuiddrecht,
La Frankendesk and every shipped type that does not declare it keep today's behaviour.

## D-2. Declared, not guarded
The right is a conditional entry on the case schema, written by the existing projector
(`CaseTeamAccessProjector`), so every call site that asks `CaseAccessQuestion::allowsHandle` (the
lifecycle read, the gestures, the acts) gets the same answer from OpenRegister.

## D-3. Unclaimed is `null` or `""`
OpenRegister's matcher compares a `null` match value with a null or absent field, and `$exists`
does not cover the empty string a release may leave behind; so each team gets two `handle` entries.

## D-4. The merge keeps recognising the projector's own rules
`CaseAuthorizationEntries::isTeamRule` accepts a match on `caseType` with an empty `assignee`, so a
team or a switch taken away removes its entries instead of keeping them as a local edit.
