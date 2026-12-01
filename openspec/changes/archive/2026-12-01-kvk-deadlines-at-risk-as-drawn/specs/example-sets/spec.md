# Delta: example-sets

## ADDED Requirements

### Requirement: The kvk set's at-risk deadlines are the board's

The `kvk` example set SHALL date its cases so that the open cases with a deadline within seven days are exactly
HR-2026-0349, 0409, 0412, 0380, 0399 and 0410, ordered by deadline, with 0349 22 days late.

#### Scenario: Ruud reads Termijnen in gevaar
- GIVEN the kvk set is installed today
- WHEN Ruud Hofstede opens his team page
- THEN "Termijnen in gevaar" lists HR-2026-0349, 0409, 0412, 0380, 0399 and 0410
- AND HR-2026-0349 reads 22 dagen te laat

#### Scenario: Sanne's deadlines this week
- GIVEN the kvk set is installed today
- WHEN Sanne Verhoeven opens her view "Termijn deze week"
- THEN it holds HR-2026-0412 (today) and HR-2026-0380 (in 3 days)
