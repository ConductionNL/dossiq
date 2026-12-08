# Proposal: party-ownership-from-integriq

## Why

Integriq now says who owns a record a synchronisation maintains, and refuses a plain delete of a
source-owned record on OpenRegister's `ObjectDeletingEvent` (integriq change
`records-owned-by-an-external-source`, `GET /apps/integriq/api/ownership/{id}`). Dossiq's contact
page still offers "Delete contact" on a BRP person the BRP synchronisation maintains, and the delete
then fails with a generic message. Nothing on the page says where the person comes from.
Issue ConductionNL/dossiq#3187 (DOSSIQ-FIXES batch 20).

## What changes

- One dossiq read, `GET /api/parties/{id}/ownership?schema=brpPerson|kvkCompany`, answers who owns
  a party the caller may read: integriq's answer when integriq is installed, `local` when it is not.
  It exists because a manifest `visibleWhen` cannot say "integriq is absent", and a delete that
  vanished on every instance without integriq would be a regression.
- The contact page shows a "Source" card for a source-owned person (mode, source, synchronisation,
  last received, dropped by the source) and hides "Delete contact" for it. The organisation page
  shows the same card for a source-owned company (it offers no delete action).

## Not in this change

- The `sourceConfig.ownershipMode` / `disappearancePolicy` declarations: they live on integriq's
  synchronisation objects, which integriq's synchronisation editor sets. Dossiq ships no
  synchronisation for `brpPerson` or `kvkCompany` (`lib/Settings/register.d/25-brp-kvk.json`
  carries schemas and seed rows only), so there is nothing in dossiq to declare them on.
- Deleting a source-owned party anyway (integriq's `DELETE /api/ownership/{id}?reason=`) stays in
  integriq's own screens.
