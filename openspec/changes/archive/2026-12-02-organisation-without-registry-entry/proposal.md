# An organisation without a Dutch registry entry can be a party

## Why
A case's requester and a host app's master entity resolve only to a `brpPerson` or a `kvkCompany` row. Both require a
Dutch registry number (BSN, KVK number). An organisation that is not registered in the Netherlands (a foreign
municipality, a European agency) therefore cannot be a party, so its cases cannot be linked to it and a host app's
organisation page (Pipelinq's Zaken card, `GET /api/clients/{id}/cases`) lists none of them. Inventing a registry
number to get past the pattern would be dishonest data.

## What changes
- A generic schema `unregisteredOrganisation` (register fragment `25-unregistered-organisation.json`): name required,
  official name, country, address, description, masterEntityRef. It provides `ns#Requester` like the two registry sets.
- `PARTY_SCHEMAS` (case leaf, readable master entities) gains it, so a host app finds the cases such an organisation
  requested by master entity.
- The requester projection reads it, as initiator type `company` with no source number and its name as display name.
- La Frankendesk example set: Stadt Freiburg as such an organisation with a master entity ref, requester of cases
  2026-0412, 2026-0401 and 2026-0420. Pipelinq's frankendesk client carries the same ref (pipelinq PR).

## Not in this change
- (Built as the follow-up task: the requester picker searches the new set too.) Before it, a case got such a requester from a
  seed, an import or the ns#Case handoff. Persons without a BSN stay out of scope.
