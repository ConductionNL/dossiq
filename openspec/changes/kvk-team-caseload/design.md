# Design: kvk-team-caseload

- The filler cases are minimal: case type and status lookups, assignee, team group, start date and one status history
  entry, no requester. They are background for counts; the story cases keep their full rows.
- Start dates are chosen so a filler case's term (the case type's `processingDeadline`) lands after this week: the
  board's six at-risk deadlines stay the story cases (HR-2026-0349, -0409, -0412, -0380, -0399, -0410).
- Open means no `endDate`, as the cases list and the chart count it.
