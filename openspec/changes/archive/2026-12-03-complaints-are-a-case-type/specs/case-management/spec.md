## MODIFIED Requirements

### Requirement: A complaint number comes from the same counter mechanism (REQ-CNUM-01)

A klachtnummer SHALL be issued by the platform and not counted in dossiq. The
`complaint` schema, kept as the source of the carry-over onto
`klacht-behandeling` cases, SHALL declare `complaintNumber` through
`x-openregister-generated` with its own sequence `complaint`, format
`KL-{year}-{seq:4}` and `resetOn: year`. No dossiq class SHALL count existing
rows to produce one; a complaint filed today is a case and carries the case
number.

**Feature tier**: MVP

#### Scenario: A complaint is filed and carries a KL number
@e2e exclude {no surface files a complaint record any more; the schema declaration is asserted in tests/Unit/Settings/CaseIdentitySchemaTest.php}

- **GIVEN** a complaint record saved to the `complaint` schema
- **WHEN** it is saved
- **THEN** its complaintNumber SHALL match `KL-YYYY-NNNN`

#### Scenario: Deleting a complaint does not hand its number out again
@e2e exclude {the platform counter is the platform's; the declaration is asserted in tests/Unit/Settings/CaseIdentitySchemaTest.php}

- **GIVEN** this year's last complaint is KL-2026-0007
- **WHEN** it is deleted and another complaint is filed
- **THEN** the new complaint SHALL NOT be numbered KL-2026-0007
