# Design: case-access-declared-not-guarded

## D-1. Parity first, deletion last
Each slice replaces call sites with an OpenRegister question and adds a parity test that runs the old guard and the new
question over the same fixture matrix (admin, assignee, grant holder, inherited grant, handling team member,
assignedGroup member at each confidentiality level, matrix holder in and out of the row's statuses, stranger,
OpenRegister absent). A slice merges only when the two agree on every row, or the row that differs is the one the
decision in the proposal changes. The guard classes go in the last slice, when nothing calls them.

## D-2. Fail closed stays
The guard denies when OpenRegister is absent, unconfigured or throws. OpenRegister's contract makes the posture a
declaration (`closed` or `open`); the case schema declares `closed`. `CaseAccessPolicy`'s three fail-open branches do
not survive.

## D-3. The dead `assignees` branch is not carried over
The case schema has no `assignees` property; the guard's branch for it never matched. Nothing replaces it.

## D-4. Slices by surface, not by verb
Controllers under `Controller/Support` (the shared gates: CaseCaller, CaseChangeGate, CaseHandlerGate,
CaseAccessRefusal, ...) first, because most controllers reach the guard through them; then the remaining
controllers, then services, then the MCP tools, then the kernel contracts and the classes.
