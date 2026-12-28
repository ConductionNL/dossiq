## MODIFIED Requirements

### Requirement: Frequency analysis MUST detect patterns in complaints
The system SHALL detect patterns in complaints, as recurring complaints about the same subject, department, or employee signal systemic issues that require management attention.

#### Scenario: Complaint frequency dashboard
@e2e exclude covered by tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testCategoriesAreRankedWithSharpRisesFlagged and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testDepartmentsSkipBlanksAndARiseFromNothingIsNotFlagged and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testChannelsCarryNoComparison and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testMonthsCoverTheTrailingYear and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testHandlingIsMeasuredOnTheClosedComplaints (phpunit)
- **GIVEN** 5 complaints in the last quarter are about waiting times at the balie
- **WHEN** a manager views the complaint analytics dashboard
- **THEN** the system MUST show:
  - Complaint frequency by category (bar chart)
  - Complaint frequency by department (bar chart)
  - Complaint frequency by intake channel
  - Trend over time (line chart, monthly granularity)
  - Average resolution time by category
- **AND** categories with significantly increased frequency (>50% increase vs. previous quarter) MUST be flagged

#### Scenario: Employee complaint threshold alert
@e2e exclude covered by tests/Unit/Service/Complaint/EmployeeComplaintCountsTest.php::testThreeComplaintsInSixMonthsRaiseASignal, tests/Unit/Service/Complaint/EmployeeComplaintCountsTest.php::testThePseudonymIsKeyedWithTheInstanceSecret, tests/Unit/Service/Complaint/EmployeeComplaintCountsTest.php::testTheSameEmployeeKeepsItsPseudonymAcrossRuns, tests/Unit/Service/Complaint/EmployeeComplaintAlertTest.php::testTheAudienceHearsOnceByPseudonymUntilTheCountRises and tests/Unit/Service/Complaint/EmployeeComplaintAlertTest.php::testACountUnderTheOldPlainHashIsMovedNotAlertedAgain (phpunit)
- **GIVEN** 3 complaints in the last 6 months reference the same `betrokkenMedewerker`
- **WHEN** the threshold of 3 complaints per employee per 6 months is exceeded
- **THEN** the system MUST alert the HR coordinator and the department head
- **AND** the alert MUST include: employee reference (anonymized in the notification), complaint count, categories, and periods
- **AND** the anonymized employee reference MUST be `M-` plus six hex characters of an HMAC-SHA256 of the lowercased reference keyed with the instance secret (Nextcloud system value `secret`), so it cannot be recomputed from the list of user ids, and MUST stay the same for the same employee from one daily run to the next
- **AND** the counts alerted last (app config `complaint_employee_alerted`) MUST be kept under that keyed hash; a count stored under the earlier plain SHA-256 of the reference MUST be read once and moved, so nobody is alerted twice for the same count
- **AND** the alert MUST NOT be visible to the regular complaint handlers (privacy protection)

#### Scenario: Systemic issue detection
- **GIVEN** complaint categories `wachttijd_balie` and `telefonische_bereikbaarheid` both show >100% increase in Q1 2026
- **WHEN** the quarterly analysis runs
- **THEN** the system MUST generate a "Systeemmelding" with: affected categories, complaint counts, trend direction, and suggested action
- **AND** the systemic issue report MUST be exportable as PDF for management reporting

#### Scenario: Benchmarking against targets
@e2e exclude covered by tests/Unit/Service/Complaint/ComplaintPatternNotesTest.php::testEachKpiIsJudgedAgainstItsTarget and tests/Unit/Service/Complaint/ComplaintPatternNotesTest.php::testTheBoundariesFallOnTheRightSide (phpunit)
- **GIVEN** the municipality has set targets: max 10 complaints/month, >90% resolved within Awb deadline, <15% gegrond rate
- **WHEN** the dashboard loads
- **THEN** KPI cards MUST show actual vs. target for each metric
- **AND** metrics exceeding targets MUST be highlighted in red
