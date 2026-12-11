## ADDED Requirements

### Requirement: Two of the kvk team's deadlines this week are already past

The `kvk` example set SHALL date its cases so that, of the open cases with a deadline up to today + 7, exactly two
are past their deadline: HR-2026-0349 (Lotte de Graaf) and HR-2026-0410 (Iris Brouwer, waiting on the entrepreneur
for 12 days), and the number of such cases stays six.

#### Scenario: The team lead sees two cases over time
- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens his team page
- THEN six of the team's open cases fall due up to today + 7, two of them before today
- AND Iris Brouwer's bar reads one case over time of her six

#### Scenario: The paused UBO-opgave has waited twelve days
- GIVEN the `kvk` example set is installed
- WHEN HR-2026-0410 is opened
- THEN it has waited on the entrepreneur since twelve days ago and its paused term ended two days ago
