# Delta: portal-contribution

## ADDED Requirements

### Requirement: The overview ends with Recent (REQ-ROD-002)
After the "Nieuwe berichten" list the citizen contribution's `overzicht` page MUST end with an
`inbox` block on `berichten` with `display: "recent"`, the label "Recent" and a limit of 5, which
portaliq fills with the messages about the resident's records (board MyOverview, portaliq#3325).
Those are the messages that carry a case (REQ-PORTAL-035).

#### Scenario: Sanne's overview ends with what changed on her cases
@e2e exclude PHPUnit tests/Unit/Portal/PortalContributionProviderTest.php and ResidentStartPointsTest read the declaration; portaliq renders it (tests/zuiddrecht-resident-boards.spec.mjs)
- **GIVEN** the citizen contribution
- **WHEN** the overview's blocks are built
- **THEN** the last block is the "Recent" inbox on `berichten` with `display: recent`, after "Nieuwe berichten"

