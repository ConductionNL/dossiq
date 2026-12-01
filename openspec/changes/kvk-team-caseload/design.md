# Design: kvk-team-caseload

- The filler cases are minimal: case type and status lookups, assignee, team group, start date and one status history
  entry, no requester. They are background for counts; the story cases keep their full rows.
- Start dates are chosen so a filler case's term (the case type's `processingDeadline`) lands after this week: the
  board's six at-risk deadlines stay the story cases (HR-2026-0349, -0409, -0412, -0380, -0399, -0410).
- Open means no `endDate`, as the cases list and the chart count it.
- Thomas Akkerman's two cases are appeals (`beroep`): the `bezwaar` case type ships twice with one id (package and
  register.d), so a lookup on its identifier does not find exactly one row.
- HR-2026-0380 leaves the team queue (it is Sanne's on board LpTeamLead); the queue keeps four received cases:
  HR-2026-0401, -0411, -0413 and -0414. `KvkExampleSetQueueTest` lists them.
