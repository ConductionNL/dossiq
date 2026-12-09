# Registry-backed fields take over the fixed slots

## Why

dossiq#3188 asks for registry-backed fields on a case type instead of fixed
BAG, BRP and KvK slots. Decision D2 splits the work: OpenRegister owns the
`x-openregister-property-source` key, integriq owns the adapters, dossiq owns
only the declaration.

Parts 1 and 2 are built:

- part 1 (dossiq#9238): a field definition names its source register
  (`propertyDefinition.propertySource`), picked from integriq's
  `GET /apps/integriq/api/property-sources`;
- part 2 (nextcloud-vue#3396, dossiq#9242): the case form receives that
  source as `x-openregister-property-source` and `CnPropertySourceField`
  offers a type-ahead over integriq's `suggest` route.

So a case type can already declare a second address or a second person.
Part 3 is what is left: the three fixed slots still look values up with
dossiq's own code.

| Slot | Stored as | Looked up by |
|---|---|---|
| Case location | `case-location` rows (`formattedAddress`, `addressDesignationId`, `latitude`, `longitude`, `bagCheck`) | `PdokLocatieserverService` and `PdokService` (also `CaseAreaResolver`), `CaseLocationDialog.vue`, `/api/locations/bag-check` |
| Requester, person | `case.requester` (relation to `brpPerson`), `initiatorType`, `initiatorSourceId`, `initiatorDisplayName` | `InitiatorPickerModal.vue` source `person`, `POST /api/people/lookup` |
| Requester, company (KvK initiator) | the same fields, relation to `kvkCompany` | source `company`, `POST /api/companies/lookup` |

## What changes

The fixed slots keep what they store and change only where they look.

1. The requester lookups are backend (`PersonRegistryLookup`,
   `CompanyNumberLookup` behind `POST /api/people/lookup` and
   `POST /api/companies/lookup`): they search the register, then ask
   OpenRegister's live lookup and take the record over into `brpPerson` or
   `kvkCompany`. When OpenRegister's lookup is not connected, they now ask
   integriq's property source (`brp`, `kvk`) in-process. The location dialog
   asks integriq's `bag` routes when integriq lists `bag`. Without integriq
   everything stays as it is. Nothing about the stored shape changes.
2. dossiq's own lookups become the fallback. They are removed only when a
   later change makes integriq a dependency of dossiq. That is not this
   change.
3. Docs and the depth-study rows A6, A7, A8 and B1 say what a case type can
   now declare.

## What does not change

- `case.requester`, the `initiator*` projections and the `case-location`
  schema stay. ZGW roles (`x-zgw-equivalent`), the portal subject, the case
  list, the case card, the map and area routing all read them. Turning the
  slots into ordinary declared fields would move that data, so it is not
  done here (design.md, decision 1).
- The BSN lookup keeps its guard and its audit record (REQ-IS person
  lookup). A lookup through integriq is recorded the same way.

## Impact

- `lib/Service/People/CompanyNumberLookup.php`, `PersonRegistryLookup.php`:
  integriq as the second registry, through `RegistryPropertySource`.
- `src/dialogs/CaseLocationDialog.vue`, `src/services/caseLocationApi.js`: a
  source switch, with `src/services/propertySources.js` asking integriq which
  providers it has, once per page.
- No schema change, no migration, no new route in dossiq.
