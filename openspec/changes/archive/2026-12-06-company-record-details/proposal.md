# Proposal: company-record-details

## Why
A portal draws the company record an account is linked to as "My details" (portaliq
details-from-linked-record). Board kvk/PtCompany shows facts the company schema did not declare: every trade
name, the contact details, the own description of the activities, a note per activity, how the first
registration went, a note on representation, a change reported but not yet recorded, and an establishment's
trade names, postal address and shielding. OpenRegister's magic tables drop an undeclared property on save
without an error (MagicDroppedProperties), so a seed or a form that writes them loses them silently.

## What changes
`kvkCompany` 1.9.0 declares, all optional:
- `tradeNames` (array of string), `registrationChannel`, `activityDescription`, `representationNote` (strings)
- `contactDetails` (object: phone, email, website, messageBox)
- `pendingChange` (object: title, reportedOn date, caseReference)
- on `activityCodes` items: `kind`, `note`
- on `establishments` items: `tradeNames` (array of string), `postalAddress`, `addressShielding`

## Impact
Additive and optional: existing rows, forms, the desk pages and the other example sets are unchanged.
