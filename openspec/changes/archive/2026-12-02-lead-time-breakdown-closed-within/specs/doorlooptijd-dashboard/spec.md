## ADDED Requirements

### Requirement: The case-type breakdown can count only recently closed cases
The metrics endpoint MUST accept an optional `breakdownClosedWithin` parameter of the form `<n>m` or `<n>d`. When it
is set, `caseTypeBreakdown` MUST count only closed cases whose end date is on or after today minus that window. When
it is absent, every closed case MUST count, as before. A malformed value MUST be refused with HTTP 400.

#### Scenario: a long case closed long ago no longer sets the average
- GIVEN a case type with one case closed 516 days ago after 182 days
- AND another case type with two cases closed last week
- WHEN a widget reads the metrics with `breakdownClosedWithin=1m`
- THEN `caseTypeBreakdown` lists only the second case type

#### Scenario: without the parameter nothing changes
- GIVEN the same cases
- WHEN a widget reads the metrics without `breakdownClosedWithin`
- THEN `caseTypeBreakdown` lists both case types

#### Scenario: a malformed window is refused
- WHEN a client reads the metrics with `breakdownClosedWithin=last month`
- THEN the endpoint answers 400 with "breakdownClosedWithin must look like 1m or 30d"
