# Design: registry-backed fields take over the fixed slots

## Decisions

1. **Keep the stored slots (conservative, lane decision).** The issue says the
   slots "can become ordinary declared fields". Doing that moves the requester
   and the location out of fixed properties that ZGW roles, the portal, the
   list, the card, the map and area routing read. That is a data migration
   with a product side, so this change only moves the lookups. A later change
   may move the data once every reader reads declared fields.
2. **The requester switch is backend, OpenRegister first.** The picker posts
   to dossiq's lookup routes, which keep the rate limit, the BSN guard and the
   audit record. The lookup asks OpenRegister's live lookup first (unchanged)
   and integriq's property source second, in-process through
   `RegistryPropertySource` (integriq's `PropertySourceResolverInterface`,
   looked up by name so dossiq loads without integriq). integriq's `kvk`
   resolve answers the same KvK Zoeken row OpenRegister's lookup answers, so
   `CompanyNumberLookup::companyOf()` reads both. integriq always lists its
   providers, configured or not, so "listed" is not enough to prefer it; a
   failed or unreachable resolve answers null and the old notice stands.
3. **The location already rides integriq.** `CnAddressSearch` asks integriq's
   PDOK proxy first and the BAG check reads through integriq. What follows was
   the plan before that was read, kept for the record: dossiq does not depend on integriq. The switch is
   made per provider: `GET /apps/integriq/api/property-sources` answers the
   ids it serves (`bag`, `brp`, `kvk`). A missing app, a 404 or an empty list
   means dossiq's own lookup. The answer is held for the page's lifetime.
4. **Same result shape.** integriq's `suggest` answers identifier and label;
   `resolve` answers the record with provenance. A thin mapper turns that into
   what the picker and the dialog already emit (`requester`,
   `initiatorType`, `initiatorSourceId`, `initiatorDisplayName`; the
   `case-location` fields), so nothing downstream changes.
5. **The BSN guard stays in dossiq.** A person lookup through integriq still
   goes through dossiq's guard first (dossiq-sensitive group, audit record),
   because the guard is dossiq's rule, not the adapter's.
6. **No new UI.** The picker and the dialog look the same. Only a small
   source line ("from BRP via integriq") tells the reader where a value came
   from, as the declared fields do since part 2.

## Order

Pin the three lookups with tests first (tasks 1), then add the provider
check (2), then switch each slot (3 to 5), then docs (6). Each slot is its
own PR, so one can be reverted alone.

## Open

- Whether `CaseAreaResolver` (district and neighbourhood from an address)
  should ask integriq too. It reads PDOK for area boundaries, not for the
  address, so it stays out of this change.
