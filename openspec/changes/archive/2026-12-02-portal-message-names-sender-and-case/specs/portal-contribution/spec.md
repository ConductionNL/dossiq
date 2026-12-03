# Delta: portal-contribution

## ADDED Requirements

### Requirement: A message names its sender, its case number and its case (REQ-PORTAL-035)

The citizen inbox collection `berichten` MUST name the field that holds who wrote a message (`senderRoleField: senderName`), the field that holds the case number it is about (`aboutField: caseReference`), and the case it is about (`recordField: caseId`, `recordCollection: mijnZaken`). Each named field MUST be one the collection projects.

#### Scenario: Sanne opens the Woo decision message
- GIVEN a message from Gemeente Zuiddrecht about case 2026-0082 in Sanne's inbox
- WHEN portaliq draws the message page
- THEN it reads the sender from `senderName` and the case number from `caseReference`, and the case card opens that case in Mijn zaken
- @e2e exclude a declaration; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheInboxNamesItsSenderCaseNumberAndCase
