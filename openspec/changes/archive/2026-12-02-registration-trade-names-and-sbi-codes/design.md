# Design: registration-trade-names-and-sbi-codes

## Decisions

- **Configuration only.** The fields are package data generated from `kvklib.py`
  (`HANDELSNAMEN`, `SBI_ACTIVITEITEN`, `SBI_CODES`) and listed in `common_properties()`, so all five
  registration case types get them.
- **Code list inline.** The SBI codes are an `items.enum` on the list field. The list holds the codes of the businesses in the demo cast plus a few
  related ones (bakery shop, market stall, restaurants); a deployment edits the list on the case
  type's Properties tab or replaces it with a concept scheme later.
- **Field order.** `handelsnamen` follows `handelsnaam`, `sbiActiviteiten` follows `rechtsvorm`,
  as on board DqCaseSoleProprietorship (Handelsnaam, Rechtsvorm, ..., Activiteit (SBI)).
- **Generic generator.** `build_case_type` copies `items` like it copies `enumValues`; other
  packages are unaffected (regenerating `mutaties.py` and `kwaliteit.py` changes nothing).
