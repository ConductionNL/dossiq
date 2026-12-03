# The kvk cases that wait on the entrepreneur say who they wait on

## Why
Board kvk/LpTeamLead's "Termijnen in gevaar" offers "Rappel sturen" on HR-2026-0410 (UBO-opgave Nordlicht Handels
GmbH), whose clock stands still while Iris waits on a certified ID copy. The widget picks that action when the case's
`pauseWaitingOn` is filled. The kvk set paused the statutory terms of the five waiting cases (HR-2026-0405, 0410,
0393, 0392, 0391) but never wrote who they wait on, so the row offered "Volgen", and Dossiq's queue could not read
"wacht op ondernemer" on them either.

## What changes
Configuration only (example set `kvk`, no code): each of the five waiting cases gets `pauseWaitingOn: applicant` and
`waitingSince` (the moment the case entered its waiting status), and each paused term gets `pauseWaitingOn: applicant`,
as a pause registered through the pause service would write them. Zuiddrecht and La Frankendesk sets are untouched.
