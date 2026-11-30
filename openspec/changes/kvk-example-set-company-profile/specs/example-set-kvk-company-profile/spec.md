# example-set-kvk-company-profile Delta

## ADDED Requirements

### Requirement: A kvk example company carries its register profile from the cast

Each `kvkCompany` object in the kvk example set SHALL take its legal status, statutory seat, financial year end,
activity codes, establishments, officers, beneficial owners and related organisations from the OpenRegister kvk cast
entry it names, so the organisation page shows the same company data in every app that quotes the cast.

#### Scenario: Groenwerk Van Dijk B.V. lists its two directors

- **GIVEN** the kvk example set is installed
- **WHEN** the `kvkCompany` with KvK number 90733105 is read
- **THEN** its `officers` hold Gerrit van Dijk and Mila van Dijk as "Bestuurder", "Alleen/zelfstandig bevoegd"
- @e2e exclude {install of the example set against a live OpenRegister; checked by the unit test on the fragment}
