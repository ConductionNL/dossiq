# Proposal: case-overview-register-lookup

## Why

In the KVK movie (step 3b) a clerk handling a first registration checks the visiting address: does it exist as an
address object in the BAG, and which other businesses are registered there. Both are lookups of the case's own data in
another register. The case page can already show case type cards (`overviewSections`) whose rows read the case or its
newest record, but no card can read another register.

## What changes

- An overview section may carry a `lookup`: `{ register, schema, match, label, value, found, notFoundPill, notFound,
  unknown, limit }`. `match` maps a filter key of the other register (`postcode`, or `_element[adressen][postcode]` for
  an element of an array) to a case property or field. The card reads OpenRegister's objects endpoint with those
  filters and draws a row per found object, filling `{path}` placeholders in `label` and `value` from the object.
- The pill says `found` when something matched and `notFoundPill` when nothing did; the note says `notFound`, or
  `unknown` while the case lacks the matched data or the read failed.
- The handelsregister-inschrijving package gives the sole proprietorship registration the visiting address fields
  (`bezoekadresStraat`, `bezoekadresHuisnummer`, `bezoekadresPostcode`, `bezoekadresPlaats`) and two cards: "Adres in de
  BAG" (bag/nummeraanduiding by postcode and huisnummer) and "Andere inschrijvingen op dit adres" (kvk/vestiging by an
  element of `adressen`). The KVK example set fills the address on HR-2026-0412.

Nothing in code is named after KVK or the BAG: the registers, filters and texts are case type configuration.

## Out of scope

- Writing anything back (the lookup reads only).
- A picker to choose the matched address; the clerk edits the case fields.
