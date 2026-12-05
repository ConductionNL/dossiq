## ADDED Requirements

### Requirement: The policy directorate handles the ministry's policy notes
The voorbeeldzaken example set MUST make the Directie Beleid group a handling team of the beleidsnota case
type, so its members keep update and file rights on a policy note that is assigned to someone else.

#### Scenario: The writer links a mail while the director holds the note
- GIVEN the voorbeeldzaken set is installed and MVZ-2026-4021 is assigned to Annemiek Vos in group Directie Beleid
- WHEN Wouter Dijkstra, a member of Directie Beleid, links a mail to MVZ-2026-4021
- THEN OpenRegister allows the update and the mail shows as linked

#### Scenario: Removing the set takes the team off
- GIVEN the voorbeeldzaken set is installed
- WHEN the set is removed
- THEN the beleidsnota case type no longer lists Directie Beleid in its handling teams
