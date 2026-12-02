---
kind: code
depends_on: []
---

# Proposal: a-resident-starts-a-joint-case

## Why

Portaliq's `capability-rows-said-and-planned` T05 (row
`dem-tnd-joint-case-partner`) asks that a co-applicant reaches the case they
file together with the applicant. Every piece but the start is built:

- dossiq `co-applicant-shared-cases` (dossiq#7581, archived 2026-11-30):
  "Gedeelde zaken" (`sharedCases`) reads role rows whose `portalSubject` is
  the resident and whose `genericRole` is `co_initiator`.
- dossiq REQ-PORTAL-032 (dossiq#7597): a received case carrying
  `coApplicantSubject` seats that subject as a `co_initiator` role row.
- portaliq REQ-RSP-017 (portaliq#3196): a create action that declares
  `namedResident` swaps the citizen service number the applicant typed for the
  co-applicant's own pending portal subject, which their first DigiD sign-in
  claims. Dossiq never receives the number (decision 2026-11-30T13:05Z,
  option a).

What is missing: no dossiq portal action starts a joint case, so no create
declares `namedResident`, and "Gedeelde zaken" lists nothing on a live
instance. Handed over by portaliq T05 on 2 Dec 2026.

## What changes

Configuration first, named by what it does (decision 182):

- A case type MAY declare `portalJointFiling`: `label` and `summary` of the
  start point, and the name field's label. Only a case type whose role types
  include one with `genericRole: co_initiator` may declare it; the register
  import refuses it otherwise, because the seat would write nothing.
- `CitizenManifest` offers one create action per case type that declares it,
  built like the resident's other filings (`residentCaseFiling()`,
  `scopeField: portalSubject`, `minTrust: substantial`), with
  `namedResident: {bsnField: coApplicantBsn, subjectField: coApplicantSubject, nameField: coApplicantName}`.
  `coApplicantBsn` is a form field only: portaliq takes it out of the body
  before anything is written, and the case schema has no such property.
- The example sets declare it on one case type that already has a
  "Mede-aanvrager" role type.

## Not in this change

- Merging "Mijn zaken" and "Gedeelde zaken" into one list.
- A co-applicant who signs with eHerkenning: residents only (DigiD).

## Size

S, plus the live check.
