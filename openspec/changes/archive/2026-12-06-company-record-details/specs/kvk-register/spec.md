## ADDED Requirements

### Requirement: The company record keeps the facts a portal shows of it

The `kvkCompany` schema SHALL declare `tradeNames`, `registrationChannel`, `activityDescription`,
`representationNote`, `contactDetails` (phone, email, website, messageBox) and `pendingChange` (title,
reportedOn, caseReference), and on its items `activityCodes[].kind`, `activityCodes[].note`,
`establishments[].tradeNames`, `establishments[].postalAddress` and `establishments[].addressShielding`. All are
optional; a record without them MUST save and read as before.

#### Scenario: The seed writes the company's contact details
- **WHEN** a client patches Bakkerij De Gouden Korst with `contactDetails.phone` "033 123 45 67 (voorbeeldnummer)"
- **THEN** reading the record returns that phone number instead of dropping the property

#### Scenario: A record without the new fields
- **WHEN** an example set writes a company with only kvkNumber, tradeName and legalForm
- **THEN** it saves without a validation error
