## ADDED Requirements

### Requirement: The kvk set's waiting cases say they wait on the applicant

The `kvk` example set SHALL give each case that waits on the entrepreneur (HR-2026-0405, HR-2026-0410, HR-2026-0393,
HR-2026-0392, HR-2026-0391) `pauseWaitingOn` "applicant" and a `waitingSince` equal to the moment it entered its
waiting status, and SHALL give each of their paused statutory terms `pauseWaitingOn` "applicant".

#### Scenario: The team lead is offered a reminder on the paused UBO filing
- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens his start page with "Termijnen in gevaar"
- THEN the row of HR-2026-0410 offers "Rappel sturen"

#### Scenario: Only the waiting cases wait on the applicant
- GIVEN the `kvk` example set
- WHEN the cases with a filled `pauseWaitingOn` are listed
- THEN they are exactly HR-2026-0405, HR-2026-0410, HR-2026-0393, HR-2026-0392 and HR-2026-0391
