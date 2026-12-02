# Proposal: organisation-portal-account

## Why

KVK movie step 4 (2 Dec 2026): Sanne opens the organisation she just registered and creates an
account for it, so the business can sign in to the portal. The organisation page has no such
button.

## What changes

- The organisation page (`OrganisationDetail`, template `cn:organisation-detail`) gets a header
  action "Create account". It opens `CnActionDialog` with the contact person's name and an e-mail
  address and posts to portaliq's `POST /apps/portaliq/api/accounts/for-object`
  (portaliq#3323, `account-for-a-register-object`) with the organisation as the object
  (`dossiq`/`kvkCompany`) and the claim `kvkNumber`; the audience is the portal's own business audience (portaliq `object-account-takes-the-portal-business-audience`). The dialog shows
  portaliq's answer (the login name and, for a new user, the initial password).
- The action shows only when portaliq is installed AND answers `available` on
  `GET /apps/portaliq/api/accounts/for-object`, which needs portaliq's setting
  `object_account_portal`. That setting is empty by default, so Zuiddrecht and every other
  instance that names no portal draw nothing new.

No PHP, no new widget: configuration over the existing action dialog.

## How KVK configures it

`occ config:app:set portaliq object_account_portal --value=<the KVK business portal's slug>`.

## Decisions to confirm

- The e-mail address is typed by the clerk: `kvkCompany` holds no contact address.
