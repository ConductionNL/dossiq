# case-roles-representation-end Specification

## Purpose
A representative on a case shows until when the representation runs, read from the end date the link already holds.

## Requirements

### Requirement: A representative on a case shows when the representation ends

The Roles section of a case SHALL show, on the row of a party that acts for another party and whose link has an end date, a warning pill "Machtiging tot {date}" (English "Authorisation until {date}").

#### Scenario: DqCaseParties
@e2e exclude a parties-card declaration read; covered by tests/vitest/caseRolesRepresentationEnd.spec.js ('asks the parties widget for the pill, in words Dutch readers get as "Machtiging tot"') and tests/vitest/caseRolesBoardRowsSimple.spec.js ('name when a representation ends, as the full structure does') (vitest)
- GIVEN J. van Wijk is the authorised representative of Aannemersbedrijf Van Wijk B.V. until 31 December
- WHEN the Betrokkenen tab opens
- THEN his row in Rollen ends with "Machtiging tot 31 dec"
