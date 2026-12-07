## MODIFIED Requirements

### Requirement: The complaint patterns sit on the process analysis page

The frequency analysis SHALL be drawn at the foot of the process analysis page, as board DqProcessAnalysis draws "Klachten: terugkerende patronen": the last full quarter against the one before, four figures against their targets, the system report with its pdf export, complaints per category (a rise above 50 % flagged), per department, per channel and per month, and the average handling time per category. It SHALL be drawn only for the roles of that page. It SHALL NOT carry the per-employee threshold alert, which goes only to the hr coordinator and the department head.

The patterns SHALL be read from the cases of the shipped complaint case type (`klacht-behandeling`, REQ-CMP-CT-01), not from the legacy complaint records the upgrade carries into cases: a case is received on its start date, its category and department are its case properties `klachtCategorie` and `afdeling`, its channel is its intake channel, it is handled once it has an end date, it is handled within the term when that end date falls on or before its deadline (else 42 days after receipt), and it is upheld when the latest finding recorded on it is `upheld` or `partly-upheld`.

#### Scenario: A manager reads the quarter's complaint patterns
@e2e exclude needs the endpoint GET /api/complaints/patterns; the configuration is covered by tests/vitest/processComplaintPatterns.spec.js
- **GIVEN** complaints in the last two quarters
- **WHEN** a manager opens the process analysis page
- **THEN** the complaint cards show the quarter's figures, the system report and the breakdowns
- **AND** no card names an employee

#### Scenario: Complaint cases feed the patterns
@e2e exclude asserted in PHPUnit tests/Unit/Service/Complaint/ComplaintPatternsTest.php and ComplaintCaseRowsTest.php
- **GIVEN** four complaint cases started in the third quarter, three with category "Wachttijd balie", and one in the quarter before with that category
- **AND** one of them closed before its deadline with the latest finding "upheld"
- **WHEN** the patterns of the third quarter are read
- **THEN** they count four complaints, "Wachttijd balie" first with 3 and a rise of 200 %
- **AND** the closed case counts as handled within the term and upheld
