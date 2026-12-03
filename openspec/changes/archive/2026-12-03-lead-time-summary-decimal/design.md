# Design

`DeadlineComplianceCalculator::summaryOf()` already holds the list of day counts behind `avgDays`
(`ClosedCaseTally::recentDays()`). The new field averages that same list and rounds with `round(x, 1)`, so both figures
always describe the same cases and only their precision differs.

A new field instead of changing `avgDays` to a float: pages that show `avgDays` with one decimal (for example the
voorbeeldzaken team lead board) would otherwise change their figure, and the "differences between demos are
configuration" rule asks for the old behaviour as default.
