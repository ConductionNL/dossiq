# Design: subsidie-onto-configuration

## Context

Measured on main on 28 Dec 2026: 13 classes in `lib/Service/Grant/` and three controllers, 3,861 lines, carry the subsidie procedure as code. The `subsidie` package (`lib/Settings/packages/subsidie/`: case type, flow `subsidie.json`, examples) already ships. The capability numbers are those of `openspec/changes/procedures-are-configuration-dossiq/inventory.md`, which mapped eight of these classes; the other eight are mapped here.

Outside the grant tree, two files use these classes and change with them: `lib/Service/ContractBindings.php` (container bindings) and `lib/Repair/MoveDecisionStatusOntoCurrentStatus.php` (uses `DecisionStatusMoves::withLegacyStatus`).

## Decision 1: where each class goes

| Class | Lines | Capability | Generic target in dossiq | Step |
|---|---:|---|---|---|
| `Controller/SubsidieController.php` | 523 | C26 case type and flow | the package's flow over the generic case and decision-document endpoints; alias routes until 1.0 | 5 |
| `Service/Grant/GrantService.php` | 424 | C26 case type and flow | the package's case type and flow `subsidie.json` | 2 |
| `Service/Grant/GrantSchemaLookup.php` | 75 | C26 case type and flow | schema slugs declared in the package, resolved by `ObjectSchemaSlugResolver` | 2 |
| `Service/Grant/GrantDecisionService.php` | 411 | C03 decision document | `DecisionDocument/` (lifecycle, signature request, template engine) | 2 |
| `Service/Grant/DecisionStatusMoves.php` | 159 | C03 decision document | `DecisionDocument/AssessedDecisionStatusMoves` with the package's status list; the repair step keeps reading the legacy status until 1.0 | 2 |
| `Service/Grant/BewijsstukService.php` | 275 | C04 frozen record | `FrozenRecord/` (`RecordSeal`, `FreezeDefinition`, `FrozenRecordGuard`); retention through `DecisionDocument/OpenRegisterArchivalAdapter` | 2 |
| `Service/Grant/TussenrapportageService.php` | 339 | C20 periodic obligation | `Obligations/ObligationService`, cadence declared in the package | 2 |
| `Service/Grant/InterimReportSteps.php` | 95 | C20 periodic obligation | `Obligations/ObligationService` (record and settle an obligation) | 2 |
| `Service/Grant/InterimReportHistory.php` | 218 | C20 periodic obligation | `Timeline/` entries written by the obligation steps | 2 |
| `Service/Grant/StaatssteunClassifier.php` | 152 | C15 decision table | a decision table in the package, evaluated by `Dmn/StoredDecisionTables` | 3 |
| `Service/Grant/CofinancieringValidator.php` | 138 | C15 decision table and C16 money | the reconciliation rule as a decision table; the sums from `Money/GrantedAmounts` | 3 |
| `Service/Grant/VaststellingService.php` | 274 | C16 money calculation | `Money/SettlementOverview` and `Money/GrantedAmounts`; the settlement letter is a decision document | 3 |
| `Service/Grant/TerugvorderingService.php` | 294 | C16 money calculation | a decided amount raised as a claim; see the missing capabilities below | 3 |
| `Controller/GrantRecoveryController.php` | 90 | C16 money calculation | the same claim, imposed as a decision document; alias route until 1.0 | 3 and 5 |
| `Service/Grant/GrantRegisterExporter.php` | 158 | C09 publication of an outcome | `Publication/OutcomePublisher` with the package's publication fields | 4 |
| `Controller/SubsidieRegisterController.php` | 236 | C09 publication of an outcome | the generic publication feed; alias route until 1.0 | 4 and 5 |

## Decision 2: capabilities that are missing

Two parts have no generic home yet. Each is added as generic code, named by what it does:

1. **Statutory interest on an outstanding amount.** `TerugvorderingService` computes interest on an unpaid amount (Awb 4:97, the legal interest rate per year, pro rata per day). `Money/AccruingAmountSettler` stops a daily accruing amount but computes no interest. The new class takes an amount, a due date, a rate table and a date, and returns the interest; the rate table is configuration.
2. **A claim from a decided amount.** Imposing a recovery turns a decided amount into a claim that finance collects. `Money/ForfeitInvoiceRaiser` does this for one kind of act only. It is generalised to raise an invoice for any decided amount a case type declares, so recovery and forfeiture share it.

Everything else maps onto code that already exists.

## Decision 3: order

The steps change the same package files, so they run in sequence, one PR each, every one leaving main green (as the story says). The controllers go last, in step 5, together with their alias routes.

## Risks

- The repair step `MoveDecisionStatusOntoCurrentStatus` reads `DecisionStatusMoves::withLegacyStatus`. That method moves to the generic status moves before step 5 deletes the class.
- The public register is read by outside parties. Step 4 compares the generic feed with today's feed for the same granted subsidies before the exporter is removed.
