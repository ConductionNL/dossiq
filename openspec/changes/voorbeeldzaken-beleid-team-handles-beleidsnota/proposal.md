# Directie Beleid handles the ministry's policy notes

## Why
Since #8205 the Wdto note MVZ-2026-4021 is assigned to director Annemiek Vos at the paraaf step. The case
schema grants `update` and the file rights to the assignee only, so Wouter Dijkstra, the note's writer
(role Opsteller, member of Directie Beleid), lost the right to change his own note. In the ministry movie
his mail link fails: 403 on `POST /apps/openregister/api/v1/objects/<case>/_linked/mail`.

## What changes
- The voorbeeldzaken example set gets a fragment `voorbeeldzaken.d/30-beleidsnota-handling-team.json` with one
  change that appends the cast group Directie Beleid to `handling.teams` of the beleidsnota case type.
- No code and no access rule changes: the existing generic handling-team projection
  (CaseTeamAccessListener, CaseTeamAccessRules) turns the team into read, update and file rights on every case
  of that type. The shipped beleidsnota package stays as it is.

## Impact
Only the ministry demo (voorbeeldzaken set). Removing the set takes the team off again.
