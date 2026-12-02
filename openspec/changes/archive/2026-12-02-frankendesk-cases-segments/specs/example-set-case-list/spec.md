# example-set-case-list (delta)

## ADDED Requirements

### Requirement: La Frankendesk's My cases switches between mine, my team's and all cases

The frankendesk example set's My cases view MUST declare a segment switch Mijn zaken, Team werkplekken, Alles, with
Mijn zaken pressed by default, narrowing together with the state tabs.

#### Scenario: Inês widens to her team

- GIVEN the frankendesk set is installed and Inês opens My cases
- THEN Mijn zaken is pressed and the list holds her open cases
- WHEN she presses Team werkplekken
- THEN the list holds the open cases of her team and the Open tab stays active
