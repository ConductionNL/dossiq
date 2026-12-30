# Proposal: the subsidie procedure runs from its package

## Why

The `subsidie` case definition package ships (procedures-are-configuration-dossiq, T02), but the procedure is still code: 13 classes in `lib/Service/Grant/` and three controllers, about 3,860 lines measured on main on 28 Dec 2026. Every new grant scheme then needs a developer. A municipality should be able to set up a grant scheme as configuration, on the generic capabilities dossiq already has for other procedures.

## What changes

- Each grant class is mapped to the generic capability that does its work (`design.md`). Where the capability exists, the class is deleted and the package's case type and flow call the capability. Where a part is missing, it is added as generic code, named by what it does, never "grant" or "subsidie".
- Decision and evidence steps move into the package's case type and flow, over the decision-document core and the frozen record.
- Settlement (vaststelling) and recovery (terugvordering) move onto the money calculation and decision tables.
- The public grant register is published through the generic publication of an outcome.
- `SubsidieController`, `SubsidieRegisterController`, `GrantRecoveryController` and `lib/Service/Grant/` are removed. Their routes stay as aliases onto the generic endpoints until 1.0 (dossiq#10453).
- The procedure-name baseline `.procedure-code-baseline.json` shrinks by the number of files removed.

## Out of scope

- Other procedures in the same programme (bezwaar, VTH, besluitvorming, DSO): their own stories under procedures-are-configuration-dossiq.
- New grant behaviour. The scenarios in `openspec/specs/subsidieverlening-keten/` keep their meaning; only where they run changes.

## Impact

- Code: `lib/Service/Grant/`, the three controllers, `lib/Service/ContractBindings.php`, `lib/Repair/MoveDecisionStatusOntoCurrentStatus.php`, `appinfo/routes.php`, `lib/Settings/packages/subsidie/`.
- Specs: `subsidieverlening-keten` gains the requirement that the procedure runs from its package.
- Story: ConductionNL/dossiq#10457 (split from dossiq#10368, task T07).
