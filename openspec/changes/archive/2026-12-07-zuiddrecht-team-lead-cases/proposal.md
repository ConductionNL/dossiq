# zuiddrecht-team-lead-cases

## Why

The department page of the Zuiddrecht demo (launchpad board LpDepartment, also in the Baarn style) shows the team
lead's "My cases" card with four open cases, each with a status and a deadline. Live, the card says "No open cases are
assigned to you": the Zuiddrecht example set assigns no open case to Marieke Jansen, the team lead.

## What changes

- A new example-set fragment `zuiddrecht.d/74-team-lead-own-cases.json`: four open environmental permit cases assigned
  to Marieke Jansen, due today, tomorrow, in three days and in sixteen days (date offsets), with the statuses in
  progress, decision making, in progress and received.
- Each start date is its deadline minus the case type's 56-day term, so the computed deadline agrees with the declared one.

Data only: no code changes, nothing named after a demo in code.
