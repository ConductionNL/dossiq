# Design: move-case-writes-the-new-address

```json
{"type": "writeObject", "register": "dossiq", "schema": "kvkCompany", "operation": "update",
 "match": {"kvkNumber": "{{answers.kvkNummer}}"},
 "fields": {"address": {"streetName": "{{answers.nieuweStraatnaam}}", "houseNumber": "{{answers.nieuwHuisnummer}}",
                        "postcode": "{{answers.nieuwePostcode}}", "place": "{{answers.nieuwePlaats}}"}}}
```

- `update`, not `upsert`: a move of a business that is not in the register is an error the clerk must see (a failed
  action row), not a new half-empty organisation.
- `update` patches: only `address` changes, the rest of the organisation stays (ObjectWriteNode rule 2).
- `nieuwHuisnummer` is an integer answer because `kvkCompany.address.houseNumber` is an integer; whole-value templates
  keep the type.
- The guard uses `datumIngang` (the move date the business gives), not `datumInschrijving`, so the clerk does not have
  to type a date the request already carries.
