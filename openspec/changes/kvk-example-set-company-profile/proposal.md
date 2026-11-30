# Proposal: the KvK example companies carry their register profile

## Why

OrganisationDetail shows officers, beneficial owners, establishments and activity codes once a `kvkCompany` carries the
`registered-organisation` profile (change `organisation-register-profile-adoption`). The kvk example set wrote only
number, name, legal form and address, so every register card on the demo page stayed empty.

## What changes

- Each of the eight `kvkCompany` objects in `lib/Settings/example-sets/kvk.json` quotes its eight profile fields from the
  OpenRegister kvk cast: `legalStatus`, `statutorySeat`, `financialYearEnd`, `activityCodes`, `establishments`,
  `officers`, `beneficialOwners`, `relatedOrganisations`, each as a whole-value `{{cast:<key>.<field>}}` placeholder.
- No code changes. The cast (OpenRegister) holds the data once; dossiq and pipelinq both quote it.

## Impact

Data only. Needs OpenRegister with the cast profile data (openregister #11529) and whole-value cast placeholders that
fill a `{{date:n}}` inside a cast list.
