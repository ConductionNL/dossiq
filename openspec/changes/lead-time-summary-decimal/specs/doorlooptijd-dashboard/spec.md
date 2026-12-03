## ADDED Requirements

### Requirement: The processing-time summary gives its average to one decimal

The processing-time metrics summary SHALL contain `avgDaysDecimal`: the average of the same closed cases as `avgDays`,
rounded to one decimal, or null when no case closed. `avgDays` SHALL keep its whole-number value.

#### Scenario: an average with a fraction
- GIVEN five cases closed in the past 12 months that took 3, 4, 3, 3 and 4 days
- WHEN the processing-time metrics are read
- THEN `summary.avgDays` is 3
- AND `summary.avgDaysDecimal` is 3.4

#### Scenario: no closed cases
- GIVEN no case closed in the past 12 months
- WHEN the processing-time metrics are read
- THEN `summary.avgDays` and `summary.avgDaysDecimal` are null
