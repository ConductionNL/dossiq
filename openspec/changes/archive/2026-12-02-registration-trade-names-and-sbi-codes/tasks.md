# Tasks: registration-trade-names-and-sbi-codes

- [x] `kvklib.py`: copy `items`; add `HANDELSNAMEN`, `SBI_CODES`, `SBI_ACTIVITEITEN`
- [x] `inschrijving.py`: add both fields to `common_properties()`
- [x] Regenerate `lib/Settings/packages/handelsregister-inschrijving/case-type.json` (other packages unchanged)
- [x] vitest handelsregister specs, package PHPUnit tests
- [x] Live: on the KVK demo, add De Gouden Korst Banket and SBI 47241 on HR-2026-0412 (NEEDS-LOCAL, lane KMA)
  - Live 2 Dec 2026 (helper-dossiq-3; same stack as case-overview-register-lookup): Edit on HR-2026-0412, Handelsnamen "De Gouden Korst Banket", Sbi activiteiten "47241 Winkels in brood en banketbakkerswerk", Save: PATCH 200, the case holds handelsnamen ["De Gouden Korst Banket"] and sbiActiviteiten ["47241 Winkels in brood en banketbakkerswerk"], requester unchanged (Bakkerij De Gouden Korst, company). Found on the way: opening the case tried to save it with its requester as a nameless person (the requester back-fill read the company under brpPerson); fixed in the same PR.
