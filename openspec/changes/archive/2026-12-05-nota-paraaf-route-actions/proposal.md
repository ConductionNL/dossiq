# The signer on turn initials the note from its header

## Why
Board `rijkshuisstijl/DqNota` draws the note "In de route · stap 3 van 5 · wacht op jouw paraaf" with
Terug naar opsteller, Paraaf met opmerking and Paraaf zetten in the header of whoever is on turn.
Live, the beleidsnota package declared those three as `transitionActions`: every reader who may act on
the case saw them, and a paraaf jumped the note to Vastgesteld while the director-general and the
minister still had to sign. The route is decidiq's (voorbeeldzaken-nota-board 5c): a paraaf is an
approval action on the signer's own step, not a status move.

## What changes
- `GET /api/cases/{caseId}/approval-route` also answers `yourTurn`: whether the reader is the person on
  an open step.
- `POST /api/cases/{caseId}/approval-route/actions` (`act`: `sign` or `return`, `comment`) records the
  reader's act on their own open step through decidiq's route engine, with the verb the stage type takes
  (endorsement: endorsed, advisory: advised, otherwise approved; return: returned), then lets decidiq
  announce a concluded route as its own endpoint does. Only the person the step names acts, also when
  the stage itself names nobody and only its route step does.
- The case page gets three generic header actions (Initial, Initial with a remark, Back to the writer;
  nl: Paraaf zetten, Paraaf met opmerking, Terug naar opsteller), shown only while `yourTurn` holds.
- The beleidsnota package (1.7.0) places them and drops its paraaf `transitionActions`.

## Out of scope
Moving the note to Vastgesteld when the minister signs (the route's conclusion announcement is the
hook for that).
