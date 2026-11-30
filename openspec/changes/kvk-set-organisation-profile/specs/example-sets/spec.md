## ADDED Requirements

### Requirement: The KvK set's companies carry the register facts of the cast

Every `kvkCompany` row of the KvK example set MUST copy each `registered-organisation` profile field the cast fills for
its organisation, and MUST NOT name a field the cast leaves empty.

#### Scenario: Groenwerk Van Dijk B.V. shows its officers

- GIVEN the cast organisation `groenwerkbv` with two officers
- WHEN the KvK set is installed
- THEN the `kvkCompany` row for 90733105 has both officers, "Bestuurder", "Alleen/zelfstandig bevoegd"
- AND their `since` is the install day minus 21 days
