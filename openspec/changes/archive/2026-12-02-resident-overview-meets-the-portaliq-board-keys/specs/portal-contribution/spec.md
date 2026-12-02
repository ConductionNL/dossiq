# Delta: portal-contribution

## ADDED Requirements

### Requirement: The overview heads its start tiles and ends with Recent (REQ-ROD-002)
On the citizen contribution's `overzicht` page the first start tile MUST declare
`groupHeading: "Wat kan ik regelen"` and `groupLead: "Dit kunt u meteen online regelen."`, so
portaliq draws the start tiles under that heading and line (board MyOverview, portaliq#3320); the
other tiles MUST declare neither. After the "Nieuwe berichten" list the page MUST end with an
`inbox` block on `berichten` with `display: "recent"` and the label "Recent", which portaliq fills
with the messages about the resident's records (portaliq#3325). An overview without a start point
MUST carry no heading.

#### Scenario: Sanne's overview reads as the board
@e2e exclude PHPUnit tests/Unit/Portal/PortalContributionProviderTest.php and ResidentStartPointsTest read the declaration; portaliq renders it (tests/tiles-heading.spec.mjs, tests/zuiddrecht-resident-boards.spec.mjs)
- **GIVEN** the citizen contribution with its one start point, the Woo request
- **WHEN** the overview's blocks are built
- **THEN** the Woo tile carries "Wat kan ik regelen" and its line, and the last block is the "Recent" inbox with `display: recent`

### Requirement: A message about a case links to its case (REQ-ROD-003)
The citizen inbox collection `berichten` MUST declare `recordField: "caseId"` and
`recordCollection: "mijnZaken"`, and MUST project `caseId`, so portaliq gives each message that
names a case a `recordLink` to that case's page: the message's case card and "Naar uw zaak" open
the case (portaliq#3321). A message without a case keeps no link.

#### Scenario: A message about the dakkapel opens the case
@e2e exclude PHPUnit tests/Unit/Portal/PortalContributionProviderTest.php pins the keys; portaliq InboxMessageFields::withRecordLink projects the link
- **GIVEN** Sanne's message "Wij hebben nog een bouwtekening van u nodig" with the dakkapel case in `caseId`
- **WHEN** portaliq projects the berichten inbox
- **THEN** the message carries a link to `mijnZaken` with that case's id

