## ADDED Requirements

### Requirement: A system-raised attention reason is in the reader's language
The reason a system-raised attention marker carries MUST be translated with the app's l10n when the marker is raised,
so a case saved under a Dutch instance or user reads its reason in Dutch. Without l10n the reason MUST stay the English
text.

#### Scenario: Term exceeded on a Dutch instance
- GIVEN a case whose deadline has passed and whose status is not final
- AND the app's l10n is Dutch
- WHEN its attention markers are evaluated
- THEN the term-exceeded reason MUST be "De datum waarop over deze zaak besloten moest zijn, is voorbij."

#### Scenario: Several overdue advice requests
- GIVEN a case with two advice requests past their date
- WHEN its attention markers are evaluated
- THEN the reason MUST use the plural form for two requests, never "(s)"
