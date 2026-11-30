# dossiq adopts the registered-organisation profile

## Why

The KvK board kvk/DqOnderneming draws a company with its key facts, establishments, officers (with their authority and
start date) and beneficial owners. `kvkCompany` held none of these (feasibility gap 1). OpenRegister now names them
once, as the `registered-organisation` party profile (openregister `openspec/changes/organisation-register-profile`),
and nextcloud-vue ships the cards over those names in `cn:organisation-detail`
(nextcloud-vue `openspec/changes/organisation-page-template`).

## What changes

- `kvkCompany` (1.8.0) declares `x-openregister-party.profile: "registered-organisation"` and carries every profile
  property. All optional; no existing property changes. Additive.
- `OrganisationDetail` shows the register cards: key facts, establishments, officers, beneficial owners (only while the
  reader receives them) on the overview and as three tabs, and related organisations in the side column. The cards
  are the template's cards, with the same ids and config.

## Not in this change

Instantiating `cn:organisation-detail` for the whole page. dossiq's page is pinned by about 25 vitest files that read
the raw `src/manifest.json`; moving the page into `pageInstances` needs those tests to read the expanded manifest. That
is a follow-up once the nextcloud-vue release with the template is in dossiq's lock.
